<?php

namespace App\Console\Commands;

use App\Models\Database;
use App\Monitor\Checkup;
use App\Monitor\ServerCheckup;
use App\Support\Format;
use App\Tasks\Tasks;
use Illuminate\Console\Command;
use Throwable;

/**
 * Structure, copies and access of every database, and the accounts of the server. Every night.
 */
class RunCheckup extends Command
{
    protected $signature = 'mario:checkup {database? : Only this one} {--queue : Leave it to the workers}';

    protected $description = 'Look for problems of structure, copies and security.';

    public function handle(Checkup $checkup, ServerCheckup $server, Tasks $tasks): int
    {
        if ($this->option('queue')) {
            $tasks->checkup();

            return self::SUCCESS;
        }

        $failed = false;

        foreach (Database::query()->when($this->argument('database') !== null, fn ($query) => $query->where('name', $this->argument('database')))->orderBy('name')->get() as $database) {
            try {
                $this->line(sprintf('%-32s %s', $database->name, Format::many($checkup->run($database), 'problem')));
            } catch (Throwable $e) {
                $failed = true;
                $this->warn("{$database->name}: {$e->getMessage()}");
            }
        }

        if ($this->argument('database') === null) {
            $server->rememberUse();
            $this->line(sprintf('%-32s %s', 'Server', Format::many($server->run(), 'problem')));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
