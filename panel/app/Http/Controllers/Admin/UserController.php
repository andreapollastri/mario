<?php

namespace App\Http\Controllers\Admin;

use App\Access\Accounts;
use App\Access\DatabaseRole;
use App\Access\Role;
use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\Database;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings → Users: who can sign in, as an admin or as a user of some databases.
 */
class UserController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private Accounts $accounts) {}

    public function index(Request $request): View
    {
        $users = User::query()->orderByRaw("role = 'admin' desc")->orderBy('name')->get();
        $databases = DB::table('database_members')->join('databases', 'databases.id', '=', 'database_members.database_id')
            ->orderBy('databases.name')->get(['user_id', 'databases.name', 'database_members.role'])->groupBy('user_id');

        return view('admin.users.index', [
            'users' => $users,
            'databases' => $databases,
            'me' => $request->user(),
            'roles' => Role::labels(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => null,
            'roles' => Role::labels(),
            'allDatabases' => $this->databases(),
            'databaseRoles' => DatabaseRole::cases(),
            'assigned' => [],
            'isSelf' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in(Role::all())],
            'password' => [Rule::requiredIf(! $request->boolean('send_link')), 'nullable', ...array_slice($this->passwordRules(), 1)],
            'send_link' => ['nullable', 'boolean'],
            // name => role; an empty role takes the database away.
            'databases' => ['nullable', 'array'],
            'databases.*' => ['nullable', Rule::in(DatabaseRole::values())],
        ]);

        $user = $this->accounts->create(['databases' => array_filter($input['databases'] ?? [])] + $input, $request->user());

        $status = "{$user->email} can sign in now.";
        if ($request->boolean('send_link')) {
            $status = $this->sendLink($user)
                ? "{$user->email} was sent a link to set their password."
                : "{$user->email} was created, but the link could not be sent: check Settings → Email, or set a password here.";
        }

        return redirect()->route('users.edit', $user)->with('status', $status);
    }

    public function edit(Request $request, User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'roles' => Role::labels(),
            'allDatabases' => $this->databases(),
            'databaseRoles' => DatabaseRole::cases(),
            'assigned' => Accounts::databasesOf($user),
            'isSelf' => $user->is($request->user()),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
            'role' => ['required', Rule::in(Role::all())],
            'password' => ['nullable', ...array_slice($this->passwordRules(), 1)],
            // name => role; an empty role takes the database away.
            'databases' => ['nullable', 'array'],
            'databases.*' => ['nullable', Rule::in(DatabaseRole::values())],
        ]);

        $this->accounts->update($user, ['databases' => array_filter($input['databases'] ?? [])] + $input, $request->user());

        return redirect()->route('users.edit', $user)->with('status', 'Saved.');
    }

    public function sendResetLink(User $user): RedirectResponse
    {
        return redirect()->route('users.edit', $user)->with('status', $this->sendLink($user)
            ? "A link to set a new password was sent to {$user->email}."
            : 'The link could not be sent: check Settings → Email.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $email = $user->email;
        $this->accounts->delete($user, $request->user());

        return redirect()->route('users.index')->with('status', "{$email} can no longer sign in. Database passwords they know still work: change them on the page of each database user.");
    }

    /** @return array<string, ?string> name => note */
    private function databases(): array
    {
        return Database::query()->orderBy('name')->pluck('note', 'name')->all();
    }

    private function sendLink(User $user): bool
    {
        return $this->accounts->sendLink($user);
    }
}
