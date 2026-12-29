<?php

namespace App\Http\Controllers;

use App\Access\DatabaseRole;
use App\Browser\Browser;
use App\Metrics\DatabaseMetrics;
use App\Models\Database;
use App\Models\Task;
use App\Monitor\Activity;
use App\Monitor\SlowQueries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The first page of a database: how big it is, how much it works, what needs a look. The parts with
 * queries, problems and copies are only for the roles that see them elsewhere too.
 */
class OverviewController extends Controller
{
    public function show(Request $request, Database $database, DatabaseMetrics $metrics, Activity $activity, SlowQueries $slow): View
    {
        $browser = Browser::for($request->user(), $database);
        $range = DatabaseMetrics::range($request->query('range'));
        $tables = array_filter($browser->schema()->tables(), fn (array $table): bool => $table['kind'] === 'table');
        uasort($tables, fn (array $a, array $b): int => $b['size'] <=> $a['size']);
        $isViewer = $browser->role->atLeast(DatabaseRole::Viewer);
        $isManager = $browser->role->atLeast(DatabaseRole::Manager);

        return view('databases.show', [
            'database' => $database,
            'browser' => $browser,
            'role' => $browser->role,
            'range' => $range,
            'metrics' => $metrics->series($database->name, $range, Carbon::now()),
            'connections' => $activity->connections()[$database->name] ?? 0,
            'largest' => array_slice($tables, 0, 5),
            'openProblems' => $isViewer ? $database->problems()->open()->count() : null,
            'problems' => $isViewer ? $database->problems()->open()->worstFirst()->limit(5)->get() : null,
            'slow' => $isViewer ? $slow->list([$database->name], 7, 'time', 5) : null,
            'lastBackup' => $isManager ? $database->backups()->whereIn('kind', ['manual', 'scheduled', 'mirror'])->max('created_at') : null,
            'running' => $database->tasks()->active()->visibleTo($request->user())->latest('id')->get(),
            'tasks' => Task::query()->with(['database', 'user'])->where('database_id', $database->id)->visibleTo($request->user())->latest('id')->limit(6)->get(),
            'maxBytes' => (int) config('mario.backups.max_upload_bytes'),
        ]);
    }

    /** Where the charts of a database were: links people kept still work. */
    public function usage(Request $request, Database $database): RedirectResponse
    {
        return redirect()->route('databases.show', [$database, 'range' => DatabaseMetrics::range($request->query('range'))]);
    }
}
