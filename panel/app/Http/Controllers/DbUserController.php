<?php

namespace App\Http\Controllers;

use App\Access\DbUserAccess;
use App\Access\DbUsers;
use App\MariaDb\AccountSync;
use App\Models\DbUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The users of MariaDB, across databases.
 */
class DbUserController extends Controller
{
    public function __construct(private DbUsers $users, private DbUserAccess $access) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $this->access->managed($user) !== [], 403);

        return view('db-users.index', [
            'users' => $this->access->visible($user)->with(['grants.database', 'owner'])->orderBy('name')->get(),
            'managed' => $user->isAdmin() ? null : $this->access->managed($user),
            'databases' => $this->databases($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $this->access->managed($request->user()) !== [], 403);
        $request->merge(['require_tls' => $request->boolean('require_tls')]);
        [$user, $password] = $this->users->create(DbUsers::validate($request), $request->user());

        return redirect()->route('db-users.show', $user)->with('new_db_user', ['name' => $user->name, 'password' => $password]);
    }

    public function show(Request $request, DbUser $dbUser, AccountSync $accounts): View
    {
        $user = $request->user();
        abort_if($this->access->visible($user)->whereKey($dbUser->id)->doesntExist(), 404);
        $managed = $user->isAdmin() ? null : $this->access->managed($user);

        return view('db-users.show', [
            'dbUser' => $dbUser->load(['grants.database.networks', 'owner']),
            'grants' => $dbUser->grants->filter(fn ($grant): bool => $managed === null || in_array($grant->database_id, $managed, true)),
            'manages' => $this->access->manages($user, $dbUser),
            'databases' => $this->databases($user),
            'hosts' => $user->isAdmin() ? $accounts->hosts($dbUser) : [],
        ]);
    }

    public function update(Request $request, DbUser $dbUser): RedirectResponse
    {
        $request->merge(['require_tls' => $request->boolean('require_tls'), 'locked' => $request->boolean('locked')]);
        if (! $request->user()->isAdmin()) {
            $request->request->remove('all_scope');
        }
        $this->users->update($dbUser, DbUsers::validate($request, $dbUser), $request->user());

        return back()->with('status', 'Saved.');
    }

    public function grants(Request $request, DbUser $dbUser): RedirectResponse
    {
        $this->users->setGrants($dbUser, DbUsers::validate($request, $dbUser)['databases'] ?? [], $request->user());

        return back()->with('status', 'The databases of this user are saved.');
    }

    public function password(Request $request, DbUser $dbUser): RedirectResponse
    {
        $data = $request->validate(['password' => DbUsers::rules()['password']], ['password.min' => 'Use at least 12 characters, or leave it empty to get one.']);
        $password = $this->users->rotate($dbUser, $request->user(), $data['password'] ?? null);

        return redirect()->route('db-users.show', $dbUser)->with('new_db_user', ['name' => $dbUser->name, 'password' => $password]);
    }

    public function destroy(Request $request, DbUser $dbUser): RedirectResponse
    {
        $this->users->delete($dbUser, $request->user());

        return redirect()->route('db-users.index')->with('status', "{$dbUser->name} is deleted: its connections stop working.");
    }

    /** @return list<string> */
    private function databases(User $user): array
    {
        return $user->visibleDatabases()->when(! $user->isAdmin(), fn ($query) => $query->whereKey($this->access->managed($user)))->orderBy('name')->pluck('name')->all();
    }
}
