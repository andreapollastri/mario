<?php

namespace App\Tasks\Jobs;

use App\Browser\Structure;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use App\Models\Task;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Check a table, count its values again for the optimizer, or rebuild it. Input: table, action.
 */
class MaintainJob implements Job
{
    private const array STEPS = ['check' => 'Reading every row and index', 'analyze' => 'Counting the values of the indexes', 'optimize' => 'Writing the table again, without holes'];

    public function __construct(private Server $server) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $action = (string) $task->input['action'];
        $progress->step(self::STEPS[$action] ?? throw new EngineException('That cannot be done to a table.'));
        // One statement that nobody can stop half-way.
        $progress->protect();

        return ucfirst($action).' of '.$task->input['table'].': '.Structure::said($this->server->rows(strtoupper($action).' TABLE '.Sql::table($database->name, (string) $task->input['table']))).'.';
    }
}
