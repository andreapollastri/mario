<?php

namespace App\Http\Controllers;

use App\Access\DatabaseRole;
use App\Audit\Audit;
use App\MariaDb\AccountSync;
use App\Models\Database;
use App\Models\DbUser;
use App\Models\Problem;
use App\Models\Recording;
use App\Models\SlowQuery;
use App\Monitor\Activity;
use App\Monitor\Checkup;
use App\Monitor\Doctor;
use App\Monitor\MonitorSettings;
use App\Monitor\Recorder;
use App\Monitor\SlowLog;
use App\Monitor\SlowQueries;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Monitor tab of a database: what is wrong, what is slow, what is going on.
 */
class DatabaseMonitorController extends Controller
{
    public function problems(Request $request, Database $database): View
    {
        $state = in_array($request->query('state'), ['ignored', 'solved'], true) ? $request->query('state') : 'open';

        return $this->page($request, $database, 'problems', [
            'state' => $state,
            'problems' => Problem::query()->where('database_id', $database->id)->tap(fn ($query) => match ($state) {
                'ignored' => $query->whereNotNull('ignored_at')->whereNull('resolved_at'),
                'solved' => $query->whereNotNull('resolved_at'),
                default => $query->open(),
            })->worstFirst()->limit(200)->get(),
            'checkedAt' => Checkup::lastRun($database),
            'recordings' => $database->recordings()->latest('id')->limit(1)->get(),
            'running' => $database->tasks()->active()->where('kind', 'checkup')->get(),
        ]);
    }

    public function checkup(Request $request, Database $database, Tasks $tasks): RedirectResponse
    {
        $task = $tasks->checkup($database, $request->user());

        return redirect()->route('monitor.database', $database)->with('status', $task->isActive() ? 'Looking at the structure, the copies and the access of the database.' : (string) $task->message);
    }

    public function ignore(Request $request, Database $database, Problem $problem): RedirectResponse
    {
        $ignored = $request->boolean('ignored', true);
        $problem->update(['ignored_at' => $ignored ? now() : null]);
        Audit::action($ignored ? 'problem.ignored' : 'problem.reopened', $database, ['problem' => $problem->title]);

        return back()->with('status', $ignored ? 'Ignored: it is not told again, even if it is found again.' : 'Back in the list.');
    }

    public function slow(Request $request, Database $database, SlowQueries $slow): View
    {
        $days = in_array((int) $request->query('days'), [1, 7, 30], true) ? (int) $request->query('days') : 7;
        $sort = array_key_exists((string) $request->query('sort'), SlowQueries::SORTS) ? (string) $request->query('sort') : 'time';

        return $this->page($request, $database, 'slow', [
            'days' => $days, 'sort' => $sort, 'threshold' => SlowLog::threshold(),
            'queries' => $slow->list([$database->name], $days, $sort),
            'byDay' => $slow->byDay($database->name, max(7, $days)),
        ]);
    }

    public function slowQuery(Request $request, Database $database, string $digest, SlowQueries $slow): View
    {
        $worst = $slow->find($database->name, $digest) ?? abort(404);

        return $this->page($request, $database, 'slow', [
            'worst' => $worst,
            'totals' => SlowQuery::query()->where('database', $database->name)->where('digest', $digest)->selectRaw('SUM(calls) AS calls, SUM(total_ms) AS total_ms, SUM(rows_examined) AS rows_examined, SUM(rows_sent) AS rows_sent, SUM(rows_affected) AS rows_affected, MIN(first_at) AS first_at, MAX(last_at) AS last_at')->first(),
            'byDay' => $slow->byDay($database->name, 30, $digest),
            'problems' => Problem::query()->where('database_id', $database->id)->where('source', 'queries')->open()->get()->filter(fn (Problem $problem): bool => ($problem->data['shape'] ?? null) === $worst->shape),
        ], 'databases.monitor.slow-query');
    }

    public function forgetSlow(Database $database, SlowQueries $slow): RedirectResponse
    {
        $slow->forget($database->name);

        return redirect()->route('databases.slow', $database)->with('status', 'The slow queries start from zero.');
    }

    public function recordings(Request $request, Database $database): View
    {
        return $this->page($request, $database, 'recordings', [
            'recordings' => $database->recordings()->with(['user', 'task'])->latest('id')->get(),
        ]);
    }

    public function record(Request $request, Database $database, Recorder $recorder): RedirectResponse
    {
        $input = $request->validate(['seconds' => ['required', 'integer', 'in:'.implode(',', array_keys(Recorder::SECONDS))], 'reconnect' => ['nullable', 'boolean']]);
        $task = $recorder->start($database, (int) $input['seconds'], $request->user(), $request->boolean('reconnect'));
        $recording = Recording::query()->where('task_id', $task->id)->first();

        return $recording !== null && $recording->finished_at !== null
            ? redirect()->route('recordings.show', [$database, $recording])
            : redirect()->route('databases.recordings', $database)->with('status', 'Recording: use the application now, as its visitors would.');
    }

    public function recording(Request $request, Database $database, Recording $recording): View
    {
        return $this->page($request, $database, 'recordings', ['recording' => $recording->load('user')], 'databases.monitor.recording');
    }

    public function forgetRecording(Database $database, Recording $recording): RedirectResponse
    {
        $recording->delete();

        return redirect()->route('databases.recordings', $database)->with('status', 'Recording deleted.');
    }

    public function live(Request $request, Database $database, Activity $activity): View
    {
        $deadlock = $activity->lastDeadlock();

        return $this->page($request, $database, 'live', [
            'processes' => $activity->processes($database),
            'waits' => array_values(array_filter($activity->waits(), fn (array $wait): bool => str_starts_with($wait['table'], $database->name.'.'))),
            'deadlock' => $deadlock !== null && $deadlock['database'] === $database->name ? $deadlock : null,
            'stop' => fn (int $id): string => route('processes.kill', [$database, $id]),
        ]);
    }

    public function stop(Request $request, Database $database, int $process, Activity $activity): RedirectResponse
    {
        $found = array_find($activity->processes($database), fn (array $one): bool => $one['id'] === $process);

        return back()->with('status', self::end($request, $activity, $found, $process, $database));
    }

    /** @param  array<string, mixed>|null  $found */
    public static function end(Request $request, Activity $activity, ?array $found, int $process, ?Database $database): string
    {
        $query = $request->input('only') === 'query';
        if ($found === null || ! $activity->stop($process, ! $query)) {
            return 'That connection was closed already.';
        }
        Audit::action($query ? 'query.stopped' : 'connection.closed', $database, ['user' => $found['user'], 'host' => $found['host'], 'seconds' => $found['seconds']]);

        return $query ? "The query of connection {$process} was stopped." : "Connection {$process} closed.";
    }

    public function limits(Request $request, Database $database): View
    {
        return $this->page($request, $database, 'limits', ['alerts' => MonitorSettings::of($database)]);
    }

    public function updateLimits(Request $request, Database $database): RedirectResponse
    {
        $input = $request->validate(MonitorSettings::databaseRules());
        $database->update(self::limitChanges($database, $input));

        return redirect()->route('databases.limits', $database)->with('status', 'Limits and alerts saved.');
    }

    /**
     * @param  array<string, mixed>  $input  only what changes
     * @return array<string, mixed>
     */
    public static function limitChanges(Database $database, array $input): array
    {
        $number = fn (mixed $value): ?int => filled($value) ? (int) $value : null;
        $changes = array_map($number, array_intersect_key($input, array_flip(['max_query_seconds', 'max_idle_transaction_seconds', 'record_every_hours'])));
        if (is_array($input['alerts'] ?? null)) {
            $changes['alerts'] = array_map($number, $input['alerts']) + ($database->alerts ?? []);
        }

        return $changes;
    }

    /** Why can't it connect? */
    public function doctor(Request $request, Database $database, Doctor $doctor, AccountSync $accounts): View
    {
        $input = ['user' => trim((string) $request->input('user')), 'address' => trim((string) $request->input('address'))];
        $result = null;

        if ($request->isMethod('post')) {
            $request->validate(['user' => ['required', 'string', 'max:128'], 'address' => ['required', $this->address(...)], 'password' => ['nullable', 'string', 'max:255']]);
            $result = $doctor->examine($database, $input['user'], $input['address'], $request->string('password')->value() ?: null);
        }

        return $this->page($request, $database, 'doctor', [
            'input' => $input, 'result' => $result, 'users' => $accounts->usersOf($database)->map(fn (DbUser $user): string => $user->name)->all(), 'here' => $request->ip(),
        ]);
    }

    public static function address(string $field, mixed $value, callable $fail): void
    {
        if ($value !== 'localhost' && filter_var($value, FILTER_VALIDATE_IP) === false) {
            $fail('Write one IP address, like 203.0.113.7.');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function page(Request $request, Database $database, string $section, array $data, ?string $view = null): View
    {
        $role = $request->user()->roleIn($database);

        return view($view ?? "databases.monitor.{$section}", $data + [
            'database' => $database, 'role' => $role, 'section' => $section, 'manages' => $role?->atLeast(DatabaseRole::Manager) ?? false,
        ]);
    }
}
