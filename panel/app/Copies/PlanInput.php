<?php

namespace App\Copies;

use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Support\Retention;
use App\Support\RuleSchedule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The schedule of the backups of a database, from the form or the API.
 */
final class PlanInput
{
    public static function save(Request $request, Database $database): BackupPlan
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'verify' => ['nullable', 'boolean'],
            'connection_id' => ['nullable', 'integer', Rule::exists('connections', 'id')->whereNotIn('provider', ['mariadb', 'mysql'])],
            'keep_local' => ['nullable', 'boolean'],
        ], ['connection_id.exists' => 'Pick an S3 or SFTP destination.']);

        $remoteKeep = Retention::days($request, 'remote_keep');
        $rules = RuleSchedule::fromRequest($request);
        $enabled = $request->boolean('enabled', true);
        if ($rules === [] && $enabled) {
            throw ValidationException::withMessages(['rules' => 'Choose when: at least one rule.']);
        }

        // The destinations belong to the server: only admins point a database at one. A manager keeps
        // the one that is there.
        $plan = $database->plan()->firstOrNew();
        $connection = $request->user()->isAdmin()
            ? (array_key_exists('connection_id', $data) ? $data['connection_id'] : $plan->connection_id)
            : $plan->connection_id;

        $plan->fill([
            'rules' => $rules === [] ? ($plan->rules ?? BackupPlan::DEFAULT_RULES) : $rules,
            'enabled' => $enabled,
            'verify' => $request->boolean('verify'),
            'connection_id' => $connection,
            'remote_keep_days' => $connection === null ? null : $remoteKeep,
            'keep_local' => $connection === null || $request->boolean('keep_local', true),
        ])->save();

        return $plan->refresh();
    }

    /** @return array<string, mixed> */
    public static function present(?BackupPlan $plan): array
    {
        return $plan === null ? ['enabled' => false, 'rules' => []] : [
            'enabled' => $plan->enabled,
            'rules' => $plan->rules,
            'verify' => $plan->verify,
            'connection_id' => $plan->connection_id,
            'remote_keep_days' => $plan->remote_keep_days,
            'keep_local' => $plan->keep_local,
            'next_run_at' => $plan->enabled ? RuleSchedule::nextOf($plan->rules)?->toIso8601String() : null,
        ];
    }

    /** @return list<array{id: int, name: string, location: string}> */
    public static function destinations(): array
    {
        return Connection::query()->destinations()->orderBy('name')->get()->map(fn (Connection $connection): array => ['id' => $connection->id, 'name' => $connection->name, 'location' => $connection->location()])->all();
    }
}
