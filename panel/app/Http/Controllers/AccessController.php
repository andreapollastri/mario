<?php

namespace App\Http\Controllers;

use App\Access\DbUserAccess;
use App\Access\DbUsers;
use App\MariaDb\Databases;
use App\MariaDb\Scope;
use App\Models\Database;
use App\Models\DbUser;
use App\Support\DatabaseInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Who reaches a database, from where, and to do what.
 */
class AccessController extends Controller
{
    public function __construct(private DbUsers $users) {}

    public function show(Request $request, Database $database, DbUserAccess $access): View
    {
        $grants = $database->grants()->with(['dbUser' => fn ($query) => $query->withCount('grants')])->get()->sortBy('dbUser.name');

        return view('databases.access', [
            'database' => $database->load(['networks' => fn ($query) => $query->orderBy('network'), 'members']),
            'role' => $request->user()->roleIn($database),
            'grants' => $grants,
            'everywhere' => DbUser::query()->whereNotNull('all_scope')->orderBy('name')->get(),
            'others' => $access->visible($request->user())->whereNotIn('id', $grants->pluck('db_user_id'))->whereNull('all_scope')->orderBy('name')->pluck('name'),
            'ip' => $request->ip(),
        ]);
    }

    public function update(Request $request, Database $database, Databases $databases): RedirectResponse
    {
        ['access' => $access, 'networks' => $networks] = DatabaseInput::access($request);
        $databases->setAccess($database, $access, $networks);

        return back()->with('status', match ($access) {
            Database::ACCESS_ANY => "{$database->name} can be reached from anywhere.",
            Database::ACCESS_LIST => "{$database->name} can be reached from ".count($networks).(count($networks) === 1 ? ' address or network.' : ' addresses and networks.'),
            default => "{$database->name} can be reached from this server only.",
        });
    }

    /** A user that exists gets in, or a new one is made. */
    public function storeUser(Request $request, Database $database): RedirectResponse
    {
        $data = $request->validate([
            'existing' => ['nullable', 'string', Rule::exists('db_users', 'name')],
            'scope' => ['required', Rule::enum(Scope::class)],
        ]);

        if (filled($data['existing'] ?? null)) {
            $user = app(DbUserAccess::class)->visible($request->user())->where('name', $data['existing'])->firstOrFail();
            $this->users->setGrant($user, $database, $data['scope'], $request->user());

            return back()->with('status', "{$user->name} can use {$database->name}.");
        }

        $input = DbUsers::validate($request->merge(['databases' => [$database->name => $data['scope']], 'all_scope' => null]));
        [$user, $password] = $this->users->create($input, $request->user());

        return redirect()->route('databases.connect', $database)->with('new_db_user', ['name' => $user->name, 'password' => $password]);
    }

    public function updateUser(Request $request, Database $database, DbUser $dbUser): RedirectResponse
    {
        $scope = $request->validate(['scope' => ['required', Rule::enum(Scope::class)]])['scope'];
        abort_unless($database->grants()->where('db_user_id', $dbUser->id)->exists(), 404);
        $this->users->setGrant($dbUser, $database, $scope, $request->user());

        return back()->with('status', "{$dbUser->name}: ".strtolower(Scope::from($scope)->label()).'.');
    }

    public function destroyUser(Request $request, Database $database, DbUser $dbUser): RedirectResponse
    {
        abort_unless($database->grants()->where('db_user_id', $dbUser->id)->exists(), 404);
        $this->users->setGrant($dbUser, $database, null, $request->user());

        return back()->with('status', "{$dbUser->name} cannot use {$database->name} any more.");
    }
}
