<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DatabaseMonitorController;
use App\MariaDb\Server;
use App\Metrics\DatabaseMetrics;
use App\Metrics\ServerMetrics;
use App\Models\Database;
use App\Models\Problem;
use App\Models\Recording;
use App\Monitor\Activity;
use App\Monitor\Checkup;
use App\Monitor\Doctor;
use App\Monitor\MonitorSettings;
use App\Monitor\Recorder;
use App\Monitor\ServerLimits;
use App\Monitor\SignIns;
use App\Monitor\SlowLog;
use App\Monitor\SlowQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class MonitorApiController extends Controller
{
    public function problems(Request $request, ?Database $database = null): JsonResponse
    {
        $input = $request->validate(['state' => ['nullable', 'in:open,ignored,solved'], 'level' => ['nullable', 'in:error,warning,info']]);

        $problems = Problem::query()->with('database')->when($database?->exists, fn ($query) => $query->where('database_id', $database?->id))
            ->when($input['level'] ?? null, fn ($query, string $level) => $query->where('level', $level))
            ->tap(fn ($query) => match ($input['state'] ?? 'open') {
                'ignored' => $query->whereNotNull('ignored_at')->whereNull('resolved_at'),
                'solved' => $query->whereNotNull('resolved_at'),
                default => $query->open(),
            })->worstFirst()->limit(500)->get();

        return response()->json(['data' => $problems->map(fn (Problem $problem): array => $problem->toApi())->all()]);
    }

    public function checkup(Request $request, Database $database, Checkup $checkup): JsonResponse
    {
        $checkup->run($database);

        return $this->problems($request, $database);
    }

    public function updateProblem(Request $request, Database $database, Problem $problem): JsonResponse
    {
        abort_unless($problem->database_id === $database->id, 404);
        $problem->update(['ignored_at' => $request->validate(['ignored' => ['required', 'boolean']])['ignored'] ? now() : null]);

        return response()->json(['data' => $problem->toApi()]);
    }

    public function slow(Request $request, SlowQueries $slow, ?Database $database = null): JsonResponse
    {
        $input = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:'.SlowQueries::KEEP_DAYS], 'sort' => ['nullable', 'in:'.implode(',', array_keys(SlowQueries::SORTS))], 'limit' => ['nullable', 'integer', 'min:1', 'max:500']]);

        return response()->json(['data' => $slow->list($database?->exists ? [$database->name] : null, (int) ($input['days'] ?? 7), $input['sort'] ?? 'time', (int) ($input['limit'] ?? 100)), 'threshold_seconds' => SlowLog::threshold()]);
    }

    public function slowQuery(Database $database, string $digest, SlowQueries $slow): JsonResponse
    {
        $worst = $slow->find($database->name, $digest) ?? abort(404);

        return response()->json(['data' => ['digest' => $worst->digest, 'shape' => $worst->shape, 'slowest' => ['sql' => $worst->sample, 'ms' => round($worst->max_ms, 1), 'user' => $worst->getAttribute('db_user'), 'host' => $worst->getAttribute('host')], 'days' => $slow->byDay($database->name, SlowQueries::KEEP_DAYS, $digest)]]);
    }

    public function recordings(Database $database): JsonResponse
    {
        return response()->json(['data' => $database->recordings()->latest('id')->get()->map(fn (Recording $recording): array => $recording->toApi())->all()]);
    }

    public function record(Request $request, Database $database, Recorder $recorder): JsonResponse
    {
        $input = $request->validate(['seconds' => ['nullable', 'integer', 'min:5', 'max:900'], 'reconnect' => ['nullable', 'boolean']]);
        $task = $recorder->start($database, (int) ($input['seconds'] ?? 60), $request->user(), $request->boolean('reconnect'));

        return response()->json(['data' => $task->toApi()], 202);
    }

    public function recording(Database $database, Recording $recording): JsonResponse
    {
        abort_unless($recording->database_id === $database->id, 404);

        return response()->json(['data' => $recording->toApi(true)]);
    }

    public function connections(Activity $activity, ?Database $database = null): JsonResponse
    {
        $only = $database?->exists ? $database : null;
        $waits = $activity->waits();

        return response()->json(['data' => $activity->processes($only), 'waits' => $only === null ? $waits : array_values(array_filter($waits, fn (array $wait): bool => str_starts_with($wait['table'], $only->name.'.')))]);
    }

    public function stop(Request $request, Database $database, int $process, Activity $activity): Response
    {
        return $this->end($request, $activity, $activity->processes($database), $process, $database);
    }

    public function stopAny(Request $request, int $process, Activity $activity): Response
    {
        return $this->end($request, $activity, array_filter($activity->processes(), fn (array $one): bool => ! $one['mario']), $process, null);
    }

    public function limits(Database $database): JsonResponse
    {
        return response()->json(['data' => ['max_query_seconds' => $database->max_query_seconds, 'max_idle_transaction_seconds' => $database->max_idle_transaction_seconds, 'record_every_hours' => $database->record_every_hours, 'alerts' => MonitorSettings::of($database)]]);
    }

    public function setLimits(Request $request, Database $database): JsonResponse
    {
        $database->update(DatabaseMonitorController::limitChanges($database, $request->validate(MonitorSettings::databaseRules())));

        return $this->limits($database);
    }

    public function diagnose(Request $request, Database $database, Doctor $doctor): JsonResponse
    {
        $input = $request->validate(['user' => ['required', 'string', 'max:128'], 'address' => ['required', DatabaseMonitorController::address(...)], 'password' => ['nullable', 'string', 'max:255']]);

        return response()->json(['data' => $doctor->examine($database, $input['user'], $input['address'], $input['password'] ?? null)]);
    }

    public function metrics(Request $request, Server $server, ServerMetrics $metrics): JsonResponse
    {
        $range = (string) $request->query('range', '24h');
        abort_unless(array_key_exists($range, DatabaseMetrics::RANGES), 422, 'The range is one of '.implode(', ', array_keys(DatabaseMetrics::RANGES)).'.');
        $series = $metrics->series($range, now());

        return response()->json(['data' => [
            'now' => $metrics->now('api') + ['connections' => $server->status()['connections'], 'max_connections' => $server->status()['max_connections']],
            'range' => $range, 'totals' => $series['totals'],
            'points' => array_map(fn (array $point): array => ['at' => Carbon::createFromTimestampUTC((int) $point['t'])->toIso8601String()] + array_diff_key($point, ['t' => 1]), $series['points']),
        ]]);
    }

    public function signIns(SignIns $signIns): JsonResponse
    {
        return response()->json(['data' => $signIns->byAddress(7)]);
    }

    public function log(Request $request, SignIns $signIns): JsonResponse
    {
        return response()->json(['data' => $signIns->log(min(1000, max(1, (int) $request->query('limit', '200'))), (string) $request->query('q', ''))]);
    }

    public function settings(ServerLimits $limits): JsonResponse
    {
        return response()->json(['data' => ['thresholds' => MonitorSettings::server(), 'limits' => array_map(fn (array $limit): array => ['value' => $limit['value'], 'chosen' => $limit['chosen']], $limits->all())]]);
    }

    public function setSettings(Request $request, ServerLimits $limits, SlowLog $log): JsonResponse
    {
        $rules = [];
        foreach (['thresholds' => MonitorSettings::serverRules(), 'limits' => ServerLimits::rules()] as $group => $of) {
            $rules[$group] = ['nullable', 'array:'.implode(',', array_keys($of))];
            foreach ($of as $name => $rule) {
                $rules["{$group}.{$name}"] = $rule;
            }
        }
        $input = $request->validate($rules);
        MonitorSettings::save($input['thresholds'] ?? []);
        $limits->choose($input['limits'] ?? []);
        if (! $log->recording()) {
            $log->ensure();
        }

        return $this->settings($limits);
    }

    /** @param  array<int, array<string, mixed>>  $processes */
    private function end(Request $request, Activity $activity, array $processes, int $process, ?Database $database): Response
    {
        $found = array_find($processes, fn (array $one): bool => $one['id'] === $process) ?? abort(404);
        DatabaseMonitorController::end($request, $activity, $found, $process, $database);

        return response()->noContent();
    }
}
