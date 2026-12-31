<?php

namespace App\Http\Controllers;

use App\Copies\Mirrors;
use App\Copies\RemoteServers;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\Task;
use App\Support\RuleSchedule;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mirrors: a copy of a database kept up to date on a schedule, read-only, with its history.
 */
class MirrorController extends Controller
{
    public function __construct(private Mirrors $mirrors, private Tasks $tasks) {}

    /** Every mirror, for admins. */
    public function index(): View
    {
        return view('mirrors.index', [
            'mirrors' => Mirror::query()->with(['database', 'source', 'remote'])->get()->filter(fn (Mirror $mirror): bool => $mirror->database !== null)->sortBy('database.name')->values(),
            'history' => Backup::query()->where('kind', 'mirror')->groupBy('database_id')->selectRaw('database_id, COUNT(*) AS total')->pluck('total', 'database_id'),
            'running' => Task::query()->with('database')->active()->where('kind', 'mirror')->orderBy('id')->get(),
        ]);
    }

    public function show(Request $request, Database $database): View
    {
        return view('databases.mirror', [
            'database' => $database->load(['mirror.source', 'mirror.remote']),
            'role' => $request->user()->roleIn($database),
            'mirror' => $database->mirror,
            'mirrors' => $database->mirrors()->with('database')->get(),
            'history' => $database->isMirror() ? $database->backups()->with('remote')->latest()->latest('id')->paginate(25) : null,
            'running' => $database->tasks()->active()->latest('id')->get(),
        ]);
    }

    public function create(Request $request, RemoteServers $servers): View
    {
        $connection = is_numeric($request->query('connection')) ? Connection::query()->servers()->find((int) $request->query('connection')) : null;
        $databases = $error = null;
        try {
            $databases = $connection === null ? null : $servers->databases($connection);
        } catch (EngineException $e) {
            $error = $e->getMessage();
        }

        return view('mirrors.create', [
            'servers' => Mirrors::servers(), 'connection' => $connection, 'remote' => $databases, 'error' => $error, 'rules' => Mirror::DEFAULT_RULES,
            'local' => $request->query('connection') === 'here',
            'databases' => Database::query()->where('kind', Database::KIND_DATABASE)->orderBy('name')->get(['name', 'size']),
        ]);
    }

    public function store(Request $request, Database $database): RedirectResponse
    {
        $mirror = $this->mirrors->create($request, $database, $request->user());

        return redirect()->route('databases.mirror', $mirror)->with('status', "{$mirror->name} is being filled.");
    }

    /** From the page of the mirrors: of a database of this server, or of another one. */
    public function storeRemote(Request $request): RedirectResponse
    {
        $request->validate(['source' => ['nullable', 'string', Rule::exists('databases', 'name')->where('kind', Database::KIND_DATABASE)]], ['source.*' => 'Pick the database to mirror.']);
        $source = filled($request->input('source')) ? Database::query()->where('name', $request->input('source'))->firstOrFail() : null;
        $mirror = $this->mirrors->create($request, $source, $request->user());

        return redirect()->route('databases.mirror', $mirror)->with('status', "{$mirror->name} is being filled.");
    }

    public function update(Request $request, Database $database): RedirectResponse
    {
        $request->merge(['enabled' => $request->boolean('enabled'), 'anonymize' => $request->boolean('anonymize')]);
        $this->mirrors->update($request, $database);

        $next = $database->refresh()->mirror?->next();

        return back()->with('status', $next === null ? 'Saved: it is refreshed only by hand.' : 'Saved. The next refresh is '.$next->diffForHumans().'.');
    }

    public function run(Request $request, Database $database): RedirectResponse
    {
        $mirror = $database->mirror ?? abort(404);
        $this->tasks->refresh($database, RuleSchedule::keepHours($mirror->rules[0] ?? []), $request->user());

        return back()->with('status', 'The mirror is being refreshed.');
    }

    /** The source really lost that much: take what it holds now. */
    public function accept(Request $request, Database $database): RedirectResponse
    {
        $mirror = $database->mirror ?? abort(404);
        abort_unless($mirror->frozen(), 422, 'This mirror is not frozen.');
        $this->tasks->refresh($database, RuleSchedule::keepHours($mirror->rules[0] ?? []), $request->user(), accept: true);

        return back()->with('status', 'The mirror takes what the source holds now.');
    }
}
