<?php

namespace App\Tasks\Jobs;

use App\Anonymize\Anonymizer;
use App\Copies\Backups;
use App\Copies\Scratch;
use App\MariaDb\Copy\DumpFilter;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Copy\Loader;
use App\MariaDb\Databases;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\MariaDb\Sql;
use App\Models\Backup;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\Task;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Support\Format;
use App\Support\RuleSchedule;
use App\Tasks\Job;
use App\Tasks\Progress;
use Throwable;

/**
 * Refresh a mirror from its source. The new version is prepared beside it and swapped in with one
 * RENAME TABLE, so whoever reads the mirror never finds it half-loaded; the copy stays, as history.
 *
 * If the source lost a good part of its tables or rows since the last run, the mirror freezes: it keeps
 * the old contents, and its copies stop expiring, until somebody has looked. Input: keep_hours, accept.
 */
class MirrorJob implements Job
{
    public function __construct(
        private Backups $backups,
        private Scratch $scratch,
        private Loader $loader,
        private Server $server,
        private Sessions $sessions,
        private Databases $databases,
    ) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The mirror was deleted.');
        $mirror = $database->mirror ?? throw new EngineException("{$database->name} is not a mirror.");
        $mirror->forceFill(['status' => 'running', 'message' => null])->save();

        try {
            $message = $this->refresh($database, $mirror, $task, $progress);
            $mirror->forceFill(['status' => $mirror->frozen() ? 'frozen' : 'ok', 'message' => $message])->save();

            return $message;
        } catch (Throwable $e) {
            $mirror->forceFill(['status' => 'failed', 'message' => mb_strimwidth($e->getMessage(), 0, 900, '…')])->save();

            throw $e;
        }
    }

    private function refresh(Database $database, Mirror $mirror, Task $task, Progress $progress): string
    {
        $source = match (true) {
            $mirror->connection_id !== null && $mirror->remote !== null => Endpoint::remote($mirror->remote, (string) $mirror->remote_database),
            $mirror->source !== null => Endpoint::server($mirror->source->name),
            default => throw new EngineException('The source of this mirror is gone: '.$mirror->sourceLabel().'.'),
        };
        // The rules are the ones of the source; a remote one has them on the mirror.
        $anonymizer = $mirror->anonymize ? Anonymizer::for($mirror->source ?? $database) : null;

        $previous = $database->backups()->where('kind', 'mirror')->latest('id')->first();
        $backup = $this->backups->make($database, $source, [
            'kind' => 'mirror', 'keep_hours' => RuleSchedule::keepHours($task->input ?? []), 'note' => 'From '.$mirror->sourceLabel(), 'user' => $task->user,
        ], $anonymizer, $progress);
        $task->forceFill(['output' => ['backup_id' => $backup->id]])->save();

        if (! ($task->input['accept'] ?? false) && ($loss = $this->loss($previous, $backup)) !== null) {
            $backup->forceFill(['note' => $backup->note.' · not loaded: '.$loss])->save();
            $mirror->forceFill(['frozen_at' => now(), 'frozen_reason' => $loss])->save();
            Notifier::send(new Alert('mirror.frozen', "The mirror {$database->name} froze", "{$loss} It keeps what it had, and its history does not expire, until you accept the new contents or restore the source.", route('databases.mirror', $database), ['source' => $mirror->sourceLabel()], $database->name));

            return 'Frozen: '.$loss;
        }

        $this->load($database, $backup, $progress);
        $mirror->forceFill(['refreshed_at' => now(), 'frozen_at' => null, 'frozen_reason' => null])->save();
        $this->databases->measure($database);

        return 'Refreshed: '.Format::many(count($backup->manifest ?? []), 'table').', '.Format::many((int) $backup->rows(), 'row').', '.Format::bytes($backup->size).' kept as history.';
    }

    /** What a source lost since the last run, in words, when it is too much to go on. */
    private function loss(?Backup $previous, Backup $now): ?string
    {
        if ($previous === null || $previous->manifest === null) {
            return null;
        }

        $limit = max(1, (int) config('mario.mirrors.freeze_percent', 25));
        $tables = count($previous->manifest);
        $left = count(array_intersect_key($now->manifest ?? [], $previous->manifest));
        $rowsBefore = (int) $previous->rows();
        $rowsNow = (int) $now->rows();

        return match (true) {
            $tables > 0 && ($tables - $left) / $tables * 100 >= $limit => 'the source lost '.($tables - $left)." of its {$tables} tables since the last run.",
            $rowsBefore >= (int) config('mario.mirrors.freeze_min_rows', 100) && ($rowsBefore - $rowsNow) / $rowsBefore * 100 >= $limit => 'the source went from '.number_format($rowsBefore).' to '.number_format($rowsNow).' rows since the last run.',
            default => null,
        };
    }

    private function load(Database $database, Backup $backup, Progress $progress): void
    {
        $this->sessions->ensure($database);

        $this->backups->withFile($backup, $progress, fn (string $path) => $this->scratch->use(function (string $next, Endpoint $endpoint) use ($database, $path, $progress): void {
            $progress->step('Preparing the new version', (int) filesize($path));
            // A mirror runs nothing by itself: no triggers, no events.
            $this->loader->load($path, $endpoint, new DumpFilter(null, ['triggers', 'events', 'routines', 'views']), $progress->callback());

            $progress->step('Switching to it');
            $progress->protect();
            $this->scratch->use(fn (string $old) => $this->swap($database->name, $next, $old));
            $this->loader->load($path, Endpoint::confined($database), new DumpFilter(null, ['tables', 'triggers', 'events']), $progress->callback());
        }));
    }

    /** Every table of the mirror out, every new one in: one statement, or nothing. */
    private function swap(string $live, string $next, string $old): void
    {
        foreach ($this->server->column('SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?', [$live]) as $view) {
            $this->server->run('DROP VIEW IF EXISTS '.Sql::table($live, (string) $view));
        }

        $tables = fn (string $schema): array => $this->server->column("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE <> 'VIEW'", [$schema]);
        $renames = [
            ...array_map(fn (?string $table): string => Sql::table($live, (string) $table).' TO '.Sql::table($old, (string) $table), $tables($live)),
            ...array_map(fn (?string $table): string => Sql::table($next, (string) $table).' TO '.Sql::table($live, (string) $table), $tables($next)),
        ];

        if ($renames !== []) {
            $this->server->run('RENAME TABLE '.implode(', ', $renames));
        }
    }
}
