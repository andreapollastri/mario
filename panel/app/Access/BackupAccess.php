<?php

namespace App\Access;

use App\Models\Backup;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Copies hold the real data: they are for the managers of their database, and the ones of databases
 * that are gone for admins.
 */
final class BackupAccess
{
    public static function authorize(User $user, Backup $backup): Backup
    {
        abort_unless($user->isAdmin() || ($backup->database !== null && $user->canIn($backup->database, DatabaseRole::Manager)), 404);

        $token = $user->currentAccessToken();
        abort_if($token instanceof PersonalAccessToken && ! $token->reaches($backup->database_name), 404);

        return $backup;
    }

    /** The databases a person can restore a copy into. @return Builder<\App\Models\Database> */
    public static function targets(User $user): Builder
    {
        return $user->visibleDatabases()->where('kind', 'database')
            ->when(! $user->isAdmin(), fn (Builder $query) => $query->whereKey(app(DbUserAccess::class)->managed($user)));
    }
}
