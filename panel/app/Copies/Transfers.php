<?php

namespace App\Copies;

use App\MariaDb\Databases;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\Task;
use App\Support\DatabaseInput;
use App\Support\Intervals;
use App\Tasks\Tasks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bringing databases here from other servers and sending them there, once or on a schedule.
 */
class Transfers
{
    public function __construct(private Databases $databases, private Tasks $tasks) {}

    /**
     * Fields: direction, connection_id, remote_database, database (or new_database, to import into a
     * new one), anonymize, tables_only; interval, or interval_minutes, for one that repeats.
     *
     * @return array{task: Task, sync: ?Sync}
     */
    public function start(Request $request, bool $repeat): array
    {
        $data = $request->validate([
            'direction' => ['required', 'in:import,export'],
            'connection_id' => ['required', 'integer', Rule::exists('connections', 'id')->whereIn('provider', ['mariadb', 'mysql'])],
            'remote_database' => ['required', 'string', 'max:64', 'not_regex:/[\x00-\x1f\/\\\\]/'],
            'database' => ['required_without:new_database', 'nullable', 'string', Rule::exists('databases', 'name')],
            'new_database' => ['nullable', 'prohibited_if:direction,export', ...array_slice(DatabaseInput::name('string'), 1)],
            'anonymize' => ['nullable', 'boolean'],
            'tables_only' => ['nullable', 'boolean'],
        ], DatabaseInput::messages('new_database') + ['database.required_without' => 'Pick the database, or type the name of a new one.']);
        $minutes = $repeat ? self::interval($request) : null;

        if ($data['direction'] === 'import' && $request->boolean('anonymize')) {
            throw ValidationException::withMessages(['anonymize' => 'Personal data is replaced on the way out. For a clean copy of another server, make an anonymized mirror of it.']);
        }

        $connection = Connection::query()->findOrFail($data['connection_id']);
        $database = filled($data['new_database'] ?? null)
            ? $this->databases->create(['name' => $data['new_database'], 'note' => 'From '.$connection->name], $request->user())
            : Database::query()->where('name', $data['database'])->firstOrFail();
        if ($data['direction'] === 'import' && $database->isMirror()) {
            throw ValidationException::withMessages(['database' => "{$database->name} is a mirror: only its source changes it."]);
        }

        $input = ['remote_database' => $data['remote_database'], 'anonymize' => $request->boolean('anonymize'), 'tables_only' => $request->boolean('tables_only')];
        $sync = $minutes === null ? null : Sync::query()->create([
            'database_id' => $database->id,
            'connection_id' => $connection->id,
            'direction' => $data['direction'],
            'remote_database' => $data['remote_database'],
            'anonymize' => $input['anonymize'],
            'tables_only' => $input['tables_only'],
            'interval_minutes' => $minutes,
            'enabled' => true,
            'next_run_at' => now()->addMinutes($minutes),
            'created_by' => $request->user()?->id,
        ]);

        return ['task' => $this->tasks->transfer($data['direction'], $database, $connection, $input, $request->user(), $sync), 'sync' => $sync];
    }

    public function run(Sync $sync, Request $request): Task
    {
        return $this->tasks->sync($sync, $request->user());
    }

    public function update(Sync $sync, Request $request): Sync
    {
        $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'remote_database' => ['sometimes', 'required', 'string', 'max:64', 'not_regex:/[\x00-\x1f\/\\\\]/'],
            'anonymize' => ['nullable', 'boolean'],
            'tables_only' => ['nullable', 'boolean'],
        ]);
        if ($sync->direction === 'import' && $request->boolean('anonymize')) {
            throw ValidationException::withMessages(['anonymize' => 'Personal data is replaced on the way out. For a clean copy of another server, make an anonymized mirror of it.']);
        }

        $changes = $request->has('enabled') ? ['enabled' => $request->boolean('enabled')] : [];
        $changes += $request->has('remote_database') ? ['remote_database' => $request->string('remote_database')->value()] : [];
        // A box that is not ticked is not sent: the form says it has them.
        foreach (['anonymize', 'tables_only'] as $option) {
            $changes += $request->has($option) || $request->boolean('options') ? [$option => $request->boolean($option)] : [];
        }
        if ($request->hasAny(['interval', 'interval_minutes'])) {
            $changes['interval_minutes'] = self::interval($request);
        }
        $sync->fill($changes);
        if ($sync->isDirty()) {
            if ($sync->isDirty(['interval_minutes', 'enabled']) || $request->boolean('options')) {
                $sync->next_run_at = now()->addMinutes($sync->interval_minutes);
            }
            $sync->save();
        }

        return $sync;
    }

    /** @return array<string, mixed> */
    public static function present(Sync $sync): array
    {
        $last = $sync->tasks()->latest('id')->first();

        return [
            'id' => $sync->id,
            'direction' => $sync->direction,
            'database' => $sync->database?->name,
            'connection_id' => $sync->connection_id,
            'connection' => $sync->remote?->name,
            'remote_database' => $sync->remote_database,
            'anonymize' => $sync->anonymize,
            'tables_only' => $sync->tables_only,
            'interval_minutes' => $sync->interval_minutes,
            'enabled' => $sync->enabled,
            'next_run_at' => $sync->enabled ? $sync->next_run_at?->toIso8601String() : null,
            'last_task' => $last?->toApi(),
        ];
    }

    private static function interval(Request $request): int
    {
        $minutes = $request->has('interval_minutes')
            ? $request->validate(['interval_minutes' => ['integer', 'min:1', 'max:'.Intervals::MAX_MINUTES]])['interval_minutes']
            : Intervals::fromInput($request->input('interval'), $request->input('every'), $request->input('unit'));

        return $minutes === null ? throw ValidationException::withMessages(['interval' => 'Choose how often: from a minute to a year.']) : (int) $minutes;
    }
}
