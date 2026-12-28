<?php

namespace App\Tasks\Jobs;

use App\Copies\Backups;
use App\Copies\Scratch;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Copy\Loader;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use App\Models\Backup;
use App\Models\Task;
use App\Support\Format;
use App\Tasks\Cancelled;
use App\Tasks\Job;
use App\Tasks\Progress;
use Throwable;

/**
 * Prove that a copy can be restored: load it in a database nobody sees, count the rows of every table
 * against what was copied, throw the database away. Input: backup_id.
 */
class VerifyJob implements Job
{
    public function __construct(private Backups $backups, private Scratch $scratch, private Loader $loader, private Server $server) {}

    public function run(Task $task, Progress $progress): string
    {
        $backup = Backup::query()->find($task->input['backup_id'] ?? 0) ?? throw new EngineException('The copy was deleted.');
        $problem = $this->check($backup, $progress);

        if ($problem !== null) {
            throw new EngineException($problem);
        }

        return $backup->manifest === null
            ? 'The copy restores without errors.'
            : 'The copy restores: '.Format::many(count($backup->manifest), 'table').' and '.Format::many((int) $backup->rows(), 'row').', all there.';
    }

    /** What is wrong with a copy, or null. */
    public function check(Backup $backup, Progress $progress): ?string
    {
        try {
            $problem = $this->backups->withFile($backup, $progress, fn (string $path): ?string => $this->scratch->use(function (string $name, Endpoint $endpoint) use ($backup, $path, $progress): ?string {
                $progress->step('Trying to restore the copy', (int) filesize($path));
                $this->loader->load($path, $endpoint, null, $progress->callback());
                $progress->step('Counting the rows');

                return $this->compare($name, $backup->manifest ?? []);
            }));
        } catch (Cancelled $e) {
            throw $e;
        } catch (Throwable $e) {
            $problem = 'It does not restore: '.$e->getMessage();
        }

        $backup->forceFill(['verified_at' => now(), 'verify_error' => $problem === null ? null : mb_strimwidth($problem, 0, 480, '…')])->save();

        return $problem;
    }

    /** @param  array<string, int>  $manifest */
    private function compare(string $database, array $manifest): ?string
    {
        $tables = $this->server->column("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE IN ('BASE TABLE', 'SYSTEM VERSIONED')", [$database]);

        if (($missing = array_diff(array_keys($manifest), $tables)) !== []) {
            return 'Tables missing after the restore: '.implode(', ', array_slice($missing, 0, 10)).'.';
        }

        foreach ($manifest as $table => $rows) {
            $found = (int) $this->server->value('SELECT COUNT(*) FROM '.Sql::table($database, (string) $table));
            if ($found !== $rows) {
                return "{$table} has ".Format::many($found, 'row').' after the restore, '.number_format($rows).' were copied.';
            }
        }

        return null;
    }
}
