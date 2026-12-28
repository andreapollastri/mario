<?php

namespace App\Copies;

use App\MariaDb\Databases;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\User;
use App\Support\DatabaseInput;
use App\Support\RuleSchedule;
use App\Tasks\Tasks;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Making mirrors, of a database here or on another server, and changing when they run.
 */
class Mirrors
{
    public function __construct(private Databases $databases, private Tasks $tasks) {}

    /** The new database, its mirror settings, and its first run. */
    public function create(Request $request, ?Database $source, ?User $actor): Database
    {
        $data = $request->validate([
            'name' => DatabaseInput::name(),
            'connection_id' => [$source === null ? 'required' : 'prohibited', 'integer', Rule::exists('connections', 'id')->whereIn('provider', ['mariadb', 'mysql'])],
            'remote_database' => [$source === null ? 'required' : 'prohibited', 'string', 'max:64', 'not_regex:/[\x00-\x1f\/\\\\]/'],
            'anonymize' => ['nullable', 'boolean'],
        ], DatabaseInput::messages());

        if ($source?->isMirror()) {
            throw ValidationException::withMessages(['name' => 'A mirror of a mirror would only be a day late: mirror its source.']);
        }

        $rules = RuleSchedule::fromRequest($request) ?: Mirror::DEFAULT_RULES;
        $database = $this->databases->create(['name' => $data['name'], 'kind' => Database::KIND_MIRROR, 'note' => null], $actor);
        Mirror::query()->create([
            'database_id' => $database->id,
            'source_id' => $source?->id,
            'connection_id' => $data['connection_id'] ?? null,
            'remote_database' => $data['remote_database'] ?? null,
            'anonymize' => $request->boolean('anonymize'),
            'rules' => $rules,
            'enabled' => true,
            'last_due_at' => now(),
        ]);
        $this->tasks->refresh($database->refresh(), (int) ($rules[0]['keep_days'] ?? 14), $actor);

        return $database;
    }

    public function update(Request $request, Database $database): Mirror
    {
        $mirror = $database->mirror ?? abort(404);
        $request->validate(['anonymize' => ['nullable', 'boolean'], 'enabled' => ['nullable', 'boolean']]);
        $rules = RuleSchedule::fromRequest($request);

        $mirror->fill(array_filter([
            'rules' => $rules === [] ? null : $rules,
            'enabled' => $request->has('enabled') ? $request->boolean('enabled') : null,
            'anonymize' => $request->has('anonymize') ? $request->boolean('anonymize') : null,
        ], fn (mixed $value): bool => $value !== null))->save();

        return $mirror;
    }

    /** @return array<string, mixed> */
    public static function present(Mirror $mirror): array
    {
        return [
            'database' => $mirror->database?->name,
            'source' => $mirror->sourceLabel(),
            'source_database' => $mirror->source?->name,
            'connection_id' => $mirror->connection_id,
            'remote_database' => $mirror->remote_database,
            'anonymize' => $mirror->anonymize,
            'enabled' => $mirror->enabled,
            'rules' => $mirror->rules,
            'status' => $mirror->status,
            'message' => $mirror->message,
            'refreshed_at' => $mirror->refreshed_at?->toIso8601String(),
            'next_run_at' => $mirror->next()?->toIso8601String(),
            'frozen' => $mirror->frozen(),
            'frozen_reason' => $mirror->frozen_reason,
        ];
    }

    /** @return array<int, string> id => name of the MariaDB and MySQL connections */
    public static function servers(): array
    {
        return Connection::query()->servers()->orderBy('name')->pluck('name', 'id')->all();
    }
}
