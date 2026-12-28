<?php

namespace App\Access;

use App\MariaDb\AccountSync;
use App\MariaDb\Scope;
use App\MariaDb\Sql;
use App\Models\Database;
use App\Models\DbGrant;
use App\Models\DbUser;
use App\Models\User;
use App\Monitor\Passwords;
use App\Notify\Alert;
use App\Notify\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The users of MariaDB: making them, their passwords, their rights. The panel, the API and the command
 * line all go through here, and here is where who may do what is decided (see DbUserAccess).
 */
class DbUsers
{
    public function __construct(private AccountSync $accounts, private DbUserAccess $access) {}

    /** @return array<string, list<mixed>> */
    public static function rules(?DbUser $user = null): array
    {
        return [
            'name' => [$user === null ? 'required' : 'prohibited', 'string', 'regex:'.DbUser::NAME_PATTERN, Rule::unique('db_users', 'name')],
            'password' => ['nullable', 'string', 'min:12', 'max:200'],
            'note' => ['nullable', 'string', 'max:255'],
            'require_tls' => ['nullable', 'boolean'],
            'max_connections' => ['nullable', 'integer', 'min:1', 'max:100000'],
            // MariaDB answers with an error to whoever goes over these.
            'max_statement_seconds' => ['nullable', 'numeric', 'min:0.1', 'max:86400'],
            'max_queries_per_hour' => ['nullable', 'integer', 'min:1', 'max:4000000000'],
            'max_updates_per_hour' => ['nullable', 'integer', 'min:1', 'max:4000000000'],
            'max_connections_per_hour' => ['nullable', 'integer', 'min:1', 'max:4000000000'],
            'locked' => ['nullable', 'boolean'],
            'all_scope' => ['nullable', Rule::enum(Scope::class)],
            // {"shop": "full", "blog": "read"}
            'databases' => ['nullable', 'array'],
            'databases.*' => ['nullable', Rule::enum(Scope::class)],
        ];
    }

    /** @return array<string, mixed> */
    public static function validate(Request $request, ?DbUser $user = null): array
    {
        return $request->validate(self::rules($user), [
            'name.regex' => 'Use up to 32 letters, digits, dots, dashes and underscores, starting with a letter or a digit.',
            'name.unique' => 'There is already a database user with this name.',
            'password.min' => 'Use at least 12 characters, or leave it empty to get one.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $input  as rules() describe it
     * @return array{0: DbUser, 1: string} the user and their password, which is not kept anywhere
     */
    public function create(array $input, ?User $actor): array
    {
        $name = (string) $input['name'];

        if (DbUser::reserved($name)) {
            throw ValidationException::withMessages(['name' => "{$name} is a name of the server or of Mario itself: pick another one."]);
        }
        if ($this->accounts->accountExists($name)) {
            throw ValidationException::withMessages(['name' => "There is already an account called {$name} on MariaDB, made outside Mario. Pick another name, or drop that account first."]);
        }

        $this->refuseWeak($name, $input);

        $grants = $this->grantsFrom($input['databases'] ?? [], $actor);
        if (($input['all_scope'] ?? null) !== null) {
            $this->onlyAdmins($actor);
        }

        $password = filled($input['password'] ?? null) ? (string) $input['password'] : self::password();

        $user = DB::transaction(function () use ($input, $name, $password, $grants, $actor): DbUser {
            $user = DbUser::query()->create([
                'name' => $name,
                'note' => $input['note'] ?? null,
                'password_hash' => Sql::passwordHash($password),
                'require_tls' => $input['require_tls'] ?? true,
                'max_connections' => $input['max_connections'] ?? null,
                'max_statement_seconds' => $input['max_statement_seconds'] ?? null,
                'max_queries_per_hour' => $input['max_queries_per_hour'] ?? null,
                'max_updates_per_hour' => $input['max_updates_per_hour'] ?? null,
                'max_connections_per_hour' => $input['max_connections_per_hour'] ?? null,
                'locked' => $input['locked'] ?? false,
                'all_scope' => $input['all_scope'] ?? null,
                'owner_id' => $actor?->id,
                'password_changed_at' => now(),
            ]);
            foreach ($grants as $id => $scope) {
                $user->grants()->create(['database_id' => $id, 'scope' => $scope]);
            }

            return $user;
        });

        $this->accounts->syncUser($user);
        Notifier::send(new Alert('db-user.created', "The database user {$user->name} was created", $actor === null ? 'From the command line.' : 'By '.$actor->email.'.', route('db-users.show', $user), ['user' => $user->name]));

        return [$user, $password];
    }

    /** @param  array<string, mixed>  $input  only what changes */
    public function update(DbUser $user, array $input, ?User $actor): void
    {
        $this->refuseUnless($user, $actor);
        if (array_key_exists('all_scope', $input) && $input['all_scope'] !== $user->all_scope) {
            $this->onlyAdmins($actor);
        }

        $this->refuseWeak($user->name, $input);

        $changes = array_intersect_key($input, array_flip(['note', 'require_tls', 'max_connections', 'max_statement_seconds', 'max_queries_per_hour', 'max_updates_per_hour', 'max_connections_per_hour', 'locked', 'all_scope']));
        foreach (['require_tls', 'locked'] as $flag) {
            if (array_key_exists($flag, $changes)) {
                $changes[$flag] = (bool) $changes[$flag];
            }
        }
        if (filled($input['password'] ?? null)) {
            $changes += ['password_hash' => Sql::passwordHash((string) $input['password']), 'password_changed_at' => now()];
        }
        $user->update($changes);

        if (isset($input['databases'])) {
            $this->setGrants($user, $input['databases'], $actor);
        } else {
            $this->accounts->syncUser($user);
        }
    }

    /**
     * Give exactly these scopes. A manager only touches the databases they manage: the others stay.
     *
     * @param  array<string, ?string>  $databases  name => scope, null to take it away
     */
    public function setGrants(DbUser $user, array $databases, ?User $actor): void
    {
        $this->refuseHidden($user, $actor);
        $grants = $this->grantsFrom($databases, $actor);
        $reach = $actor === null || $actor->isAdmin() ? null : $this->access->managed($actor);

        DB::transaction(function () use ($user, $grants, $reach): void {
            $user->grants()->when($reach !== null, fn ($query) => $query->whereIn('database_id', $reach))->whereNotIn('database_id', array_keys($grants))->get()->each->delete();
            foreach ($grants as $id => $scope) {
                $user->grants()->updateOrCreate(['database_id' => $id], ['scope' => $scope]);
            }
        });

        $this->accounts->syncUser($user->unsetRelations());
    }

    /** The scope on one database, for its page; null takes it away. */
    public function setGrant(DbUser $user, Database $database, ?string $scope, ?User $actor): void
    {
        if ($actor !== null && ! $actor->canIn($database, DatabaseRole::Manager)) {
            abort(403);
        }

        $scope === null
            ? $user->grants()->where('database_id', $database->id)->get()->each->delete()
            : $user->grants()->updateOrCreate(['database_id' => $database->id], ['scope' => Scope::from($scope)->value]);
        $this->accounts->syncUser($user->unsetRelations());
    }

    /** A new password; the old one stops working at once. */
    public function rotate(DbUser $user, ?User $actor, ?string $password = null): string
    {
        $this->refuseUnless($user, $actor);
        $this->refuseWeak($user->name, ['password' => $password]);
        $password = filled($password) ? $password : self::password();
        $user->update(['password_hash' => Sql::passwordHash($password), 'password_changed_at' => now()]);
        $this->accounts->syncUser($user);

        return $password;
    }

    public function delete(DbUser $user, ?User $actor): void
    {
        $this->refuseUnless($user, $actor);
        $this->accounts->dropUser($user->name);
        $user->delete();
    }

    public static function password(): string
    {
        return Str::password(28, symbols: false);
    }

    /** @return array<string, mixed> as the API returns it */
    public function present(DbUser $user, ?User $viewer): array
    {
        $visible = $viewer === null || $viewer->isAdmin() ? null : $this->access->managed($viewer);
        $grants = $user->grants()->with('database.networks')->get()->filter(fn (DbGrant $grant): bool => $visible === null || in_array($grant->database_id, $visible, true));

        return [
            'name' => $user->name,
            'note' => $user->note,
            'require_tls' => $user->require_tls,
            'max_connections' => $user->max_connections,
            'max_statement_seconds' => $user->max_statement_seconds,
            'max_queries_per_hour' => $user->max_queries_per_hour,
            'max_updates_per_hour' => $user->max_updates_per_hour,
            'max_connections_per_hour' => $user->max_connections_per_hour,
            'locked' => $user->locked,
            'all_databases' => $user->all_scope,
            'databases' => (object) $grants->mapWithKeys(fn (DbGrant $grant): array => [$grant->database->name => $grant->scope])->sortKeys()->all(),
            'password_changed_at' => $user->password_changed_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /**
     * How to connect with a user, for the page and the API right after it is made.
     *
     * @return array{host: string, port: int, username: string, password: string, tls: bool}
     */
    public static function connection(DbUser $user, string $password): array
    {
        return [
            'host' => self::host(),
            'port' => (int) config('mario.engine.public_port', 3306),
            'username' => $user->name,
            'password' => $password,
            'tls' => $user->require_tls,
        ];
    }

    /** What an application checks the certificate with: the authorities of its system, or the file of this server. */
    public static function authority(): string
    {
        return is_file((string) config('mario.engine.ca_file')) ? '/path/to/mario-ca.pem' : '/etc/ssl/certs/ca-certificates.crt';
    }

    public static function host(): string
    {
        return (string) (config('mario.engine.public_host') ?: parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /**
     * @param  array<string, ?string>  $databases
     * @return array<int, string> database id => scope
     */
    private function grantsFrom(array $databases, ?User $actor): array
    {
        $databases = array_filter($databases, fn (?string $scope): bool => $scope !== null && $scope !== '');
        $found = Database::query()->whereIn('name', array_keys($databases))->get()->keyBy('name');
        $managed = $actor === null || $actor->isAdmin() ? null : $this->access->managed($actor);
        $grants = [];

        foreach ($databases as $name => $scope) {
            $database = $found->get($name);
            if ($database === null || ($managed !== null && ! in_array($database->id, $managed, true))) {
                throw ValidationException::withMessages(['databases' => "No database called {$name} that you manage."]);
            }
            $grants[$database->id] = (string) $scope;
        }

        return $grants;
    }

    /** @param  array<string, mixed>  $input */
    private function refuseWeak(string $name, array $input): void
    {
        if (filled($input['password'] ?? null) && Passwords::weak((string) $input['password'], [$name, ...array_keys($input['databases'] ?? [])])) {
            throw ValidationException::withMessages(['password' => 'This is one of the first passwords anybody would try. Leave it empty to get a strong one.']);
        }
    }

    private function onlyAdmins(?User $actor): void
    {
        if ($actor !== null && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['all_scope' => 'Only admins give access to every database.']);
        }
    }

    private function refuseHidden(DbUser $user, ?User $actor): void
    {
        abort_if($actor !== null && $this->access->visible($actor)->whereKey($user->id)->doesntExist(), 404);
    }

    private function refuseUnless(DbUser $user, ?User $actor): void
    {
        $this->refuseHidden($user, $actor);
        abort_if($actor !== null && ! $this->access->manages($actor, $user), 403, 'This user also reaches databases you do not manage: ask an admin.');
    }
}
