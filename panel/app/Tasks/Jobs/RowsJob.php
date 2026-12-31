<?php

namespace App\Tasks\Jobs;

use App\Browser\Browser;
use App\Browser\CsvImport;
use App\Copies\BackupStore;
use App\MariaDb\EngineException;
use App\Models\Task;
use App\Support\Format;
use App\Tasks\Job;
use App\Tasks\Progress;
use Illuminate\Validation\ValidationException;

/**
 * Rows of a CSV file into a table, with the rights of who asked for it. Input: table, path, name,
 * mode, empty_is_null.
 */
class RowsJob implements Job
{
    public function __construct(private BackupStore $store) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $user = $task->user ?? throw new EngineException('Who asked for it is not a user of the panel any more.');
        $input = $task->input;
        $file = $this->store->absolute((string) $input['path']);

        try {
            $progress->step("Reading {$input['name']}", (int) @filesize($file));
            $rows = (new CsvImport(Browser::for($user, $database)))->run((string) $input['table'], $file, (string) $input['mode'], (bool) $input['empty_is_null'], $progress->callback());
        } catch (ValidationException $e) {
            throw new EngineException($e->getMessage(), 0, $e);
        } finally {
            @unlink($file);
        }

        return Format::many($rows, 'row').' read from the file.';
    }
}
