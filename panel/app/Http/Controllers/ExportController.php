<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Browser\Browser;
use App\Browser\Export;
use App\Models\Database;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExportController extends Controller
{
    public function table(Request $request, Database $database, string $table): Response
    {
        return self::stream(Browser::for($request->user(), $database), $table, $request);
    }

    /** The whole database: a worker writes the file, and the page of the task gives it. */
    public function database(Request $request, Database $database, Tasks $tasks): RedirectResponse
    {
        $anonymize = $request->boolean('anonymize') || Browser::for($request->user(), $database)->masked();
        Audit::action('databases.exported', $database, ['anonymized' => $anonymize]);

        return redirect()->route('tasks.show', $tasks->download($database, $anonymize, $request->user()));
    }

    /** The rows of a table, with the filters of its page. */
    public static function stream(Browser $browser, string $table, Request $request): Response
    {
        $format = (string) $request->query('format', 'csv');
        abort_unless(isset(Export::FORMATS[$format]), 422, 'The format is csv, json or sql.');
        $browser->schema()->table($table);
        $anonymize = $request->boolean('anonymize') || $browser->masked();
        $query = TableController::query($request);
        Audit::action('tables.exported', $browser->database, ['table' => $table, 'format' => $format, 'anonymized' => $anonymize]);

        return response()->streamDownload(function () use ($browser, $table, $format, $query, $anonymize): void {
            set_time_limit(3600);
            (new Export($browser))->table($table, $format, $query, $anonymize, function (string $chunk): void {
                echo $chunk;
                flush();
            });
        }, preg_replace('/[^A-Za-z0-9._-]/', '_', $table).($anonymize ? '-anonymized' : '').'.'.$format, ['Content-Type' => Export::FORMATS[$format]]);
    }
}
