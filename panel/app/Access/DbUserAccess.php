<?php

namespace App\Access;

use App\Models\DbUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which MariaDB users a person of the panel can see and change. A database user belongs to the
 * databases it reaches, not to whoever created it: managers of one of them see it; its password, its
 * limits and the user itself are for those who manage every database it reaches.
 */
class DbUserAccess
{
    /** @return Builder<DbUser> */
    public function visible(User $user): Builder
    {
        return DbUser::query()->when(! $user->isAdmin(), fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('owner_id', $user->id)
            ->orWhereHas('grants', fn (Builder $grants) => $grants->whereIn('database_id', $this->managed($user)))));
    }

    public function manages(User $user, DbUser $dbUser): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($dbUser->all_scope !== null) {
            return false;
        }

        $databases = $dbUser->grants()->pluck('database_id')->all();

        return $databases === [] ? $dbUser->owner_id === $user->id : array_diff($databases, $this->managed($user)) === [];
    }

    /** @return list<int> ids of the databases this person manages (not for admins, who manage all) */
    public function managed(User $user): array
    {
        return array_keys(array_filter($user->memberships(), fn (DatabaseRole $role): bool => $role === DatabaseRole::Manager));
    }
}
