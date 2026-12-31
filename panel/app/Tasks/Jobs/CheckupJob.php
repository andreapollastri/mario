<?php

namespace App\Tasks\Jobs;

use App\Models\Database;
use App\Models\Task;
use App\Monitor\Checkup;
use App\Monitor\ServerCheckup;
use App\Support\Format;
use App\Tasks\Cancelled;
use App\Tasks\Job;
use App\Tasks\Progress;
use Throwable;

/**
 * Structure, copies and access of a database; without one, of all of them, and of the server.
 */
class CheckupJob implements Job
{
    public function __construct(private Checkup $checkup, private ServerCheckup $server) {}

    public function run(Task $task, Progress $progress): string
    {
        if ($task->database !== null) {
            $progress->step('Looking at the structure, the copies and the access');

            return self::found($this->checkup->run($task->database)).'.';
        }

        $databases = Database::query()->orderBy('name')->get();
        $count = 0;
        $skipped = [];

        foreach ($databases as $database) {
            $progress->step("Looking at {$database->name}");
            try {
                $count += $this->checkup->run($database);
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                $progress->log("{$database->name}: {$e->getMessage()}");
                $skipped[] = $database->name;
            }
        }
        $progress->step('Looking at the server');
        $this->server->rememberUse();
        $count += $this->server->run();

        return self::found($count).' in '.Format::many($databases->count(), 'database').' and the server.'.($skipped === [] ? '' : ' Not looked at: '.implode(', ', $skipped).'.');
    }

    private static function found(int $count): string
    {
        return $count === 0 ? 'Nothing to report' : Format::many($count, 'thing').' to look at';
    }
}
