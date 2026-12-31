<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DatabaseMonitorController;
use App\MariaDb\Server;
use App\Metrics\DatabaseMetrics;
use App\Metrics\ServerMetrics;
use App\Models\Database;
use App\Models\Problem;
use App\Models\Task;
use App\Monitor\Activity;
use App\Monitor\Finding;
use App\Monitor\MonitorSettings;
use App\Monitor\ServerCheckup;
use App\Monitor\ServerLimits;
use App\Monitor\SignIns;
use App\Monitor\SlowLog;
use App\Monitor\SlowQueries;
use App\Services\MarioFirewall;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Monitor of the whole server, for admins.
 */
class MonitorController extends Controller
{
    public function index(Request $request, Server $server, ServerMetrics $metrics, SlowQueries $slow): View
    {
        $range = DatabaseMetrics::range($request->query('range'));

        return view('monitor.index', [
            'range' => $range, 'status' => $server->status(), 'now' => $metrics->now(), 'metrics' => $metrics->series($range, now()),
            'problems' => Problem::query()->open()->with('database')->worstFirst()->limit(6)->get(),
            'counts' => $this->counts(), 'slow' => $slow->list(null, 7, 'time', 6),
        ]);
    }

    public function problems(Request $request): View
    {
        $group = array_key_exists((string) $request->query('group'), Finding::GROUPS) ? (string) $request->query('group') : null;
        $state = in_array($request->query('state'), ['ignored', 'solved'], true) ? $request->query('state') : 'open';
        $kinds = $group === null ? null : array_keys(array_filter(Finding::KINDS, fn (array $kind): bool => $kind[1] === $group));

        return view('monitor.problems', [
            'group' => $group, 'state' => $state, 'counts' => $this->counts(), 'checkedAt' => ServerCheckup::lastRun(),
            'running' => Task::query()->active()->where('kind', 'checkup')->whereNull('database_id')->get(),
            'problems' => Problem::query()->with('database')->when($kinds !== null, fn ($query) => $query->whereIn('kind', $kinds))->tap(fn ($query) => match ($state) {
                'ignored' => $query->whereNotNull('ignored_at')->whereNull('resolved_at'),
                'solved' => $query->whereNotNull('resolved_at'),
                default => $query->open(),
            })->worstFirst()->paginate(50)->withQueryString(),
        ]);
    }

    /** Every database and the server, as every night. */
    public function checkup(Request $request, Tasks $tasks): RedirectResponse
    {
        $task = $tasks->checkup(null, $request->user());

        return redirect()->route('monitor.problems')->with('status', $task->isActive() ? 'Looking at every database and at the server.' : (string) $task->message);
    }

    public function ignore(Request $request, Problem $problem): RedirectResponse
    {
        $ignored = $request->boolean('ignored', true);
        $problem->update(['ignored_at' => $ignored ? now() : null]);
        Audit::action($ignored ? 'problem.ignored' : 'problem.reopened', $problem->database, ['problem' => $problem->title]);

        return back()->with('status', $ignored ? 'Ignored: it is not told again, even if it is found again.' : 'Back in the list.');
    }

    public function slow(Request $request, SlowQueries $slow): View
    {
        $days = in_array((int) $request->query('days'), [1, 7, 30], true) ? (int) $request->query('days') : 7;
        $sort = array_key_exists((string) $request->query('sort'), SlowQueries::SORTS) ? (string) $request->query('sort') : 'time';

        return view('monitor.slow', ['days' => $days, 'sort' => $sort, 'threshold' => SlowLog::threshold(), 'queries' => $slow->list(null, $days, $sort), 'byDay' => $slow->byDay(null, max(7, $days)), 'database' => null]);
    }

    public function live(Activity $activity): View
    {
        return view('monitor.live', [
            'processes' => $activity->processes(), 'waits' => $activity->waits(), 'deadlock' => $activity->lastDeadlock(),
            'stop' => fn (int $id): string => route('monitor.stop', $id), 'database' => null, 'manages' => true,
            'known' => Database::query()->pluck('name')->flip()->all(),
        ]);
    }

    public function stop(Request $request, int $process, Activity $activity): RedirectResponse
    {
        $found = array_find($activity->processes(), fn (array $one): bool => $one['id'] === $process && ! $one['mario']);

        return back()->with('status', DatabaseMonitorController::end($request, $activity, $found, $process, null));
    }

    public function signIns(SignIns $signIns): View
    {
        return view('monitor.sign-ins', ['readable' => $signIns->readable(), 'addresses' => $signIns->byAddress(7), 'databases' => Database::query()->orderBy('name')->pluck('name')->all()]);
    }

    public function log(Request $request, SignIns $signIns): View
    {
        $search = trim((string) $request->query('q'));

        return view('monitor.log', ['readable' => $signIns->readable(), 'path' => SignIns::path(), 'entries' => $signIns->log(300, $search), 'search' => $search]);
    }

    public function settings(ServerLimits $limits, MarioFirewall $firewall): View
    {
        return view('monitor.settings', [
            'firewall' => ['managed' => $firewall->managed(), 'enabled' => $firewall->enabled(), ...$firewall->lists()],
            'thresholds' => MonitorSettings::server(), 'limits' => $limits->all()]);
    }

    public function update(Request $request, SlowLog $log): RedirectResponse
    {
        MonitorSettings::save($request->validate(MonitorSettings::serverRules()));
        if (! $log->recording()) {
            $log->ensure();
        }

        return redirect()->route('monitor.settings')->with('status', 'Thresholds saved.');
    }

    public function updateLimits(Request $request, ServerLimits $limits): RedirectResponse
    {
        $limits->choose($request->validate(ServerLimits::rules()));

        return redirect()->route('monitor.settings')->with('status', 'Limits applied, no restart needed.');
    }

    /** @return array<string, int> open problems by group */
    private function counts(): array
    {
        $counts = array_fill_keys(array_keys(Finding::GROUPS), 0);
        foreach (Problem::query()->open()->selectRaw('kind, COUNT(*) AS n')->groupBy('kind')->pluck('n', 'kind') as $kind => $n) {
            $counts[Finding::group((string) $kind)] += (int) $n;
        }

        return $counts;
    }
}
