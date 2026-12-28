<?php

namespace App\Access;

use App\Audit\Audit;
use App\Models\Database;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creating, changing and removing accounts of the panel, the same way from Settings → Users and from
 * the API.
 */
class Accounts
{
    /**
     * @param  array{name: string, email: string, role: string, password?: ?string, databases?: ?array<string, string>}  $input
     */
    public function create(array $input, User $actor): User
    {
        $user = new User([
            'name' => $input['name'],
            'email' => Str::lower(trim($input['email'])),
            'role' => $input['role'],
        ]);
        // With a link by email, nobody knows this password until the person sets their own.
        $user->password = filled($input['password'] ?? null) ? $input['password'] : Str::password(40);
        $user->email_verified_at = now();
        $user->save();

        if (! $user->isAdmin() && filled($input['databases'] ?? null)) {
            $this->setDatabases($user, $input['databases']);
        }

        Notifier::send(new Alert('user.created', "{$user->email} was added as ".($user->isAdmin() ? 'an admin' : 'a user'), 'By '.$actor->email.'.', route('users.edit', $user), ['email' => $user->email, 'role' => $user->role]));

        return $user;
    }

    /**
     * Change an account. Fields left out stay as they are.
     *
     * @param  array{name?: string, email?: string, role?: string, password?: ?string, databases?: ?array<string, string>}  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input, User $actor): void
    {
        // Your own role stays: an admin never locks the panel out of its last admin.
        if (isset($input['role']) && $user->is($actor) && $input['role'] !== $user->role) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own role: ask another admin.']);
        }

        $user->fill(array_filter([
            'name' => $input['name'] ?? null,
            'email' => isset($input['email']) ? Str::lower(trim($input['email'])) : null,
            'role' => $input['role'] ?? null,
        ], fn ($value) => $value !== null));
        if (filled($input['password'] ?? null)) {
            $user->password = $input['password'];
        }
        $passwordChanged = $user->isDirty('password');
        $user->save();

        if ($passwordChanged) {
            Audit::action('users.password-set', $user);
        }

        if (array_key_exists('databases', $input)) {
            $this->setDatabases($user, $user->isAdmin() ? [] : ($input['databases'] ?? []));
        }
    }

    /**
     * Give exactly these databases, each with a role.
     *
     * @param  array<string, string>  $databases  name => role
     */
    public function setDatabases(User $user, array $databases): void
    {
        $before = self::databasesOf($user);
        $ids = Database::query()->whereIn('name', array_keys($databases))->pluck('id', 'name');
        $roles = [];
        foreach ($databases as $name => $role) {
            if (isset($ids[$name]) && in_array($role, DatabaseRole::values(), true)) {
                $roles[(int) $ids[$name]] = $role;
            }
        }

        $user->setMemberships($roles);
        $after = self::databasesOf($user);

        if ($before !== $after) {
            Audit::action('users.databases-changed', $user, ['old' => $before, 'attributes' => $after]);
        }
    }

    /**
     * Remove an account and its API tokens.
     *
     * @throws ValidationException
     */
    public function delete(User $user, User $actor): void
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['user' => 'You cannot delete your own account.']);
        }

        $user->tokens()->delete();
        $user->delete();
    }

    public function sendLink(User $user): bool
    {
        try {
            return Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, string> name => role */
    public static function databasesOf(User $user): array
    {
        return DB::table('database_members')->join('databases', 'databases.id', '=', 'database_members.database_id')
            ->where('user_id', $user->getKey())->orderBy('databases.name')->pluck('database_members.role', 'databases.name')->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            // An admin reaches every database.
            'databases' => $user->isAdmin() ? null : (object) self::databasesOf($user),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
