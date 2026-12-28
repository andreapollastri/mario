<?php

namespace App\Http\Controllers;

use App\Access\DbUsers;
use App\MariaDb\Databases;
use App\MariaDb\Scope;
use App\MariaDb\Server;
use App\Models\BackupPlan;
use App\Models\Database;
use App\Support\DatabaseInput;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The databases: making, adopting, duplicating, limiting and deleting them.
 */
class DatabaseController extends Controller
{
    public function __construct(private Databases $databases) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('databases.index', [
            'databases' => $user->visibleDatabases()->withCount(['networks', 'grants'])->with(['plan', 'mirror.source', 'mirror.remote'])->orderBy('name')->get(),
            'roles' => $user->isAdmin() ? null : $user->memberships(),
            'unmanaged' => $user->isAdmin() ? $this->databases->unmanaged() : [],
        ]);
    }

    public function create(): View
    {
        return view('databases.create');
    }

    public function store(Request $request, DbUsers $users): RedirectResponse
    {
        $input = DatabaseInput::create($request);
        $more = $request->validate([
            'user' => ['required', 'in:new,none'],
            'user_name' => ['nullable', 'required_if:user,new', 'string'],
            'user_scope' => ['nullable', Rule::enum(Scope::class)],
            'backups' => ['nullable', 'boolean'],
        ], ['user_name.required_if' => 'Type a name for the user, or create the database without one.']);

        $userInput = null;
        if ($more['user'] === 'new') {
            // Before making anything: a name that does not work would leave half of it behind.
            $userInput = ['name' => $more['user_name'], 'databases' => [$input['name'] => $more['user_scope'] ?? Scope::Full->value]];
            $rules = array_diff_key(DbUsers::rules(), ['databases' => 1, 'databases.*' => 1]);
            validator($userInput, $rules, ['name.regex' => 'Use up to 32 letters, digits, dots, dashes and underscores.', 'name.unique' => 'There is already a database user with this name: create the database without a user, then add it from its Access tab.'], ['name' => 'user name'])
                ->after(fn ($validator) => $validator->errors()->isNotEmpty() && $validator->errors()->merge(['user_name' => $validator->errors()->first()]))->validate();
        }

        $database = $this->databases->create($input, $request->user());
        if ($request->boolean('backups')) {
            $database->plan()->create(['rules' => BackupPlan::DEFAULT_RULES, 'enabled' => true, 'keep_local' => true]);
        }

        if ($userInput !== null) {
            try {
                [$user, $password] = $users->create($userInput, $request->user());
            } catch (ValidationException $e) {
                return redirect()->route('databases.access', $database)->withErrors($e->errors())->with('status', "{$database->name} is ready, without a user.");
            }

            return redirect()->route('databases.connect', $database)->with('new_db_user', ['name' => $user->name, 'password' => $password])->with('status', "{$database->name} is ready.");
        }

        return redirect()->route('databases.access', $database)->with('status', "{$database->name} is ready.");
    }

    public function adopt(Request $request): RedirectResponse
    {
        $name = (string) $request->validate(['name' => ['required', 'string', Rule::in($this->databases->unmanaged())]])['name'];
        if (preg_match(Database::NAME_PATTERN, $name) !== 1) {
            throw ValidationException::withMessages(['name' => "{$name} cannot be managed here: Mario works with lowercase letters, digits, dashes and underscores. Rename it, or copy it into a new database."]);
        }
        $database = $this->databases->register(['name' => $name], $request->user());

        return redirect()->route('databases.access', $database)->with('status', "Mario now looks after {$name}. The accounts it had still work: add its users here to manage them.");
    }

    public function connect(Request $request, Database $database): View
    {
        return view('databases.connect', [
            'database' => $database->load('networks'),
            'role' => $request->user()->roleIn($database),
            'users' => $database->grants()->with('dbUser')->get()->pluck('dbUser')->sortBy('name'),
            'host' => DbUsers::host(),
            'port' => (int) config('mario.engine.public_port'),
            'tls' => app(Server::class)->status()['tls'],
            'privateCa' => is_file((string) config('mario.engine.ca_file')),
            'ip' => $request->ip(),
        ]);
    }

    /** While the certificate is one this server signed itself: what applications check it with. */
    public function authority(Database $database): BinaryFileResponse
    {
        $file = (string) config('mario.engine.ca_file');
        abort_unless(is_file($file), 404);

        return response()->download($file, 'mario-ca.pem', ['Content-Type' => 'application/x-pem-file']);
    }

    public function settings(Request $request, Database $database): View
    {
        return view('databases.settings', [
            'database' => $database->load('members'),
            'role' => $request->user()->roleIn($database),
            'collation' => app(Server::class)->value('SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$database->name]),
            'mirrors' => $database->mirrors()->with('database')->get(),
        ]);
    }

    public function update(Request $request, Database $database): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255'], ...DatabaseInput::limitRules()]);
        $database->update(['note' => $data['note'] ?? null] + ($request->user()->isAdmin() ? ['size_limit' => DatabaseInput::limit($data)] : []));
        $this->databases->measure($database);

        return back()->with('status', 'Saved.');
    }

    public function duplicate(Request $request, Database $database, Tasks $tasks): RedirectResponse
    {
        $data = $request->validate(['to' => DatabaseInput::name(), 'anonymize' => ['nullable', 'boolean'], 'same_access' => ['nullable', 'boolean']], DatabaseInput::messages('to'));
        $task = $tasks->copy($database, [
            'to' => $data['to'],
            'anonymize' => $request->boolean('anonymize'),
        ] + ($request->boolean('same_access') ? ['access' => $database->access, 'networks' => $database->networks()->pluck('note', 'network')->all()] : []), $request->user());

        return redirect()->route('tasks.show', $task);
    }

    public function destroy(Request $request, Database $database, Tasks $tasks): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:'.$database->name]], ['confirm.*' => 'Type the name of the database to delete it.']);

        if ($request->boolean('backup')) {
            return redirect()->route('tasks.show', $tasks->drop($database, $request->user()));
        }
        $this->databases->drop($database);

        return redirect()->route('databases.index')->with('status', "{$database->name} is deleted.");
    }
}
