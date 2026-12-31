<?php

namespace App\Copies;

use App\Access\DbUserAccess;
use App\Models\BackupPlan;
use App\Models\Mirror;
use App\Models\Sync;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What Mario does next by itself: backups, mirrors and recurring transfers, in the order they come.
 */
class Upcoming
{
    /** @return Collection<int, array{at: Carbon, what: string, subject: string, url: string}> */
    public function for(User $user, int $most = 6): Collection
    {
        $mine = $user->isAdmin() ? null : app(DbUserAccess::class)->managed($user);
        $scope = fn ($query) => $query->where('enabled', true)->when($mine !== null, fn ($query) => $query->whereIn('database_id', $mine))->with('database')->get()->whereNotNull('database');

        return collect()
            ->concat($scope(BackupPlan::query())->map(fn (BackupPlan $plan): array => ['at' => $plan->next(), 'what' => 'Backup', 'subject' => $plan->database->name, 'url' => route('databases.backups', $plan->database)]))
            ->concat($scope(Mirror::query())->map(fn (Mirror $mirror): array => ['at' => $mirror->next(), 'what' => 'Mirror refresh', 'subject' => $mirror->sourceLabel().' → '.$mirror->database->name, 'url' => route('databases.mirror', $mirror->database)]))
            ->concat($user->isAdmin() ? $scope(Sync::query())->map(fn (Sync $sync): array => ['at' => $sync->next_run_at, 'what' => $sync->direction === 'import' ? 'Import' : 'Export', 'subject' => $sync->from().' → '.$sync->to(), 'url' => route('transfers.index').'#sync-'.$sync->id]) : [])
            ->filter(fn (array $run): bool => $run['at'] !== null)
            ->sortBy(fn (array $run): int => $run['at']->getTimestamp())->take($most)->values();
    }
}
