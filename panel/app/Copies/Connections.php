<?php

namespace App\Copies;

use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Mirror;
use App\Models\Sync;
use Illuminate\Validation\ValidationException;

class Connections
{
    public function __construct(private RemoteServers $servers, private Destination $destination) {}

    /** Try it. Returns what is wrong, or null. */
    public function check(Connection $connection): ?string
    {
        return $connection->isServer() ? $this->servers->check($connection) : $this->destination->check($connection);
    }

    /** @return list<string> what would stop working without it */
    public function uses(Connection $connection): array
    {
        return array_values(array_filter([
            ...Mirror::query()->where('connection_id', $connection->id)->with('database')->get()->map(fn (Mirror $mirror): string => 'the mirror '.$mirror->database?->name),
            ...Sync::query()->where('connection_id', $connection->id)->with('database')->get()->map(fn (Sync $sync): string => "the repeated {$sync->direction} of ".$sync->database?->name),
            ...BackupPlan::query()->where('connection_id', $connection->id)->with('database')->get()->map(fn (BackupPlan $plan): string => 'the backups of '.$plan->database?->name),
            ($copies = Backup::query()->where('connection_id', $connection->id)->whereNotNull('remote_path')->whereNull('path')->count()) > 0 ? $copies.($copies === 1 ? ' copy' : ' copies').' that '.($copies === 1 ? 'is' : 'are').' only there' : null,
        ]));
    }

    public function delete(Connection $connection): void
    {
        $uses = $this->uses($connection);
        if ($uses !== []) {
            throw ValidationException::withMessages(['connection' => "{$connection->name} is still used by ".implode(', ', array_slice($uses, 0, 5)).(count($uses) > 5 ? '…' : '').'.']);
        }
        $connection->delete();
    }
}
