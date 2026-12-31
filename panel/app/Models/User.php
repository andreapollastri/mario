<?php

namespace App\Models;

use App\Access\DatabaseRole;
use App\Access\Role;
use App\Audit\Audit;
use App\Audit\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An admin administers everything; a user works in the databases they are a member of
 * (`database_members`), with the role they have in each one. The second factor is an
 * authenticator app, a passkey or security key, or a code by email.
 *
 * @property string $role
 */
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements PasskeyUser
{
    use Audited;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'email_two_factor_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // What the account did stays in the audit log; who it was does not (GDPR, art. 17).
        static::deleted(fn (User $user) => Audit::forget($user));
    }

    /** One or two letters for the icon of the account: of the first word of the name and of the last. */
    public function initials(): string
    {
        // A name that is an email address counts up to the @.
        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::before((string) $this->name, '@'), -1, PREG_SPLIT_NO_EMPTY) ?: [(string) $this->email];
        $ends = count($words) > 1 ? [$words[0], end($words)] : [$words[0]];

        return Str::upper(implode('', array_map(fn (string $word): string => Str::substr($word, 0, 1), $ends)));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::ADMIN;
    }

    /**
     * What this account may do in a database; null when it has nothing to do with it.
     */
    public function roleIn(Database $database): ?DatabaseRole
    {
        if ($this->isAdmin()) {
            return DatabaseRole::Manager;
        }

        return $this->memberships()[$database->id] ?? null;
    }

    public function canIn(Database $database, DatabaseRole $role): bool
    {
        return $this->roleIn($database)?->atLeast($role) ?? false;
    }

    /**
     * @return array<int, DatabaseRole> by database id
     */
    public function memberships(): array
    {
        return $this->membershipCache ??= DB::table('database_members')->where('user_id', $this->getKey())
            ->pluck('role', 'database_id')->map(fn (string $role): ?DatabaseRole => DatabaseRole::tryFrom($role))->filter()->all();
    }

    /** @var array<int, DatabaseRole>|null */
    private ?array $membershipCache = null;

    /**
     * The databases this account can open.
     *
     * @return Builder<Database>
     */
    public function visibleDatabases(): Builder
    {
        return Database::query()->when(! $this->isAdmin(), fn (Builder $query) => $query->whereKey(array_keys($this->memberships())));
    }

    /**
     * Give exactly these databases, each with its role.
     *
     * @param  array<int, string>  $roles  database id => role
     */
    public function setMemberships(array $roles): void
    {
        DB::table('database_members')->where('user_id', $this->getKey())->whereNotIn('database_id', array_keys($roles))->delete();
        foreach ($roles as $id => $role) {
            DB::table('database_members')->updateOrInsert(['user_id' => $this->getKey(), 'database_id' => $id], ['role' => DatabaseRole::from($role)->value, 'updated_at' => now()]);
        }
        $this->membershipCache = null;
    }

    /**
     * The MariaDB users this account created.
     *
     * @return HasMany<DbUser, $this>
     */
    public function dbUsers(): HasMany
    {
        return $this->hasMany(DbUser::class, 'owner_id');
    }

    /**
     * Codes by email as the second factor.
     */
    public function usesEmailCodes(): bool
    {
        return $this->email_two_factor_at !== null;
    }

    /**
     * The people a provider of single sign-on knows as this account.
     *
     * @return HasMany<SsoIdentity, $this>
     */
    public function ssoIdentities(): HasMany
    {
        return $this->hasMany(SsoIdentity::class);
    }

    /**
     * @return list<string>
     */
    public function auditExcept(): array
    {
        return ['two_factor_confirmed_at', 'email_two_factor_at'];
    }
}
