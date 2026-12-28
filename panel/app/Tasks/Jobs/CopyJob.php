<?php

namespace App\Tasks\Jobs;

use App\Anonymize\Anonymizer;
use App\Copies\BackupStore;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Copy\Loader;
use App\MariaDb\Databases;
use App\MariaDb\EngineException;
use App\Models\Database;
use App\Models\MaskRule;
use App\Models\Task;
use App\Tasks\Job;
use App\Tasks\Progress;
use Throwable;

/**
 * Duplicate a database into a new one, as it is or without personal data: a staging, a playground.
 * Input: to, anonymize, access, networks.
 */
class CopyJob implements Job
{
    public function __construct(private Databases $databases, private Dumper $dumper, private Loader $loader, private BackupStore $store) {}

    public function run(Task $task, Progress $progress): string
    {
        $source = $task->database ?? throw new EngineException('The database was deleted.');
        $anonymize = (bool) ($task->input['anonymize'] ?? false);
        $this->store->ensureRoom((int) $source->size);
        $file = $this->store->temporary();
        $copy = null;

        try {
            $progress->step($anonymize ? 'Copying the database, without personal data' : 'Copying the database');
            $this->dumper->dump(Endpoint::server($source->name), $file, $progress->callback(), $anonymize ? Anonymizer::for($source) : null);

            $copy = $this->databases->create([
                'name' => (string) $task->input['to'],
                'note' => 'Copy of '.$source->name.($anonymize ? ', anonymized' : ''),
                'access' => $task->input['access'] ?? Database::ACCESS_NONE,
                'networks' => $task->input['networks'] ?? [],
            ], $task->user);

            $progress->step('Loading the copy', (int) filesize($file));
            $this->loader->load($file, Endpoint::confined($copy), null, $progress->callback());
        } catch (Throwable $e) {
            if ($copy !== null) {
                $this->databases->drop($copy);
            }

            throw $e;
        } finally {
            @unlink($file);
        }

        // Copied again one day, it follows the same rules.
        $copy->forceFill(['mask_locale' => $source->mask_locale])->save();
        $copy->maskRules()->createMany($source->maskRules()->get()->map(fn (MaskRule $rule): array => $rule->only(['table_name', 'column_name', 'formatter']))->all());
        $this->databases->measure($copy);
        $task->forceFill(['output' => ['database' => $copy->name]])->save();

        return "{$copy->name} is ready: a copy of {$source->name}".($anonymize ? ' without its personal data.' : '.');
    }
}
