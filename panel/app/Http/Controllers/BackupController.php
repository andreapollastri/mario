<?php

namespace App\Http\Controllers;

use App\Access\BackupAccess;
use App\Audit\Audit;
use App\Copies\BackupDownload;
use App\Copies\Backups;
use App\Copies\BackupStore;
use App\Copies\PlanInput;
use App\Copies\Replacement;
use App\Copies\Uploads;
use App\MariaDb\Databases;
use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Support\DatabaseInput;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The copies: when they are made, where they go, checking them, putting them back.
 */
class BackupController extends Controller
{
    public function __construct(private Tasks $tasks) {}

    public function index(Request $request, Database $database): View
    {
        return view('databases.backups', [
            'database' => $database->load('plan.remote'),
            'role' => $request->user()->roleIn($database),
            'plan' => $database->plan,
            'rules' => $database->plan->rules ?? BackupPlan::DEFAULT_RULES,
            'backups' => $database->backups()->with('remote')->latest()->latest('id')->paginate(25),
            'running' => $database->tasks()->active()->latest('id')->get(),
            'destinations' => PlanInput::destinations(),
            'maxBytes' => (int) config('mario.backups.max_upload_bytes'),
        ]);
    }

    public function all(Request $request, BackupStore $store): View
    {
        $name = $request->query('database');

        return view('backups.index', [
            'backups' => Backup::query()->with(['remote', 'database'])->when(is_string($name) && $name !== '', fn ($query) => $query->where('database_name', $name))->latest()->latest('id')->paginate(50)->withQueryString(),
            'names' => Backup::query()->distinct()->orderBy('database_name')->pluck('database_name'),
            'name' => $name,
            'used' => (int) Cache::remember('mario.backups.used', 300, fn (): int => $store->used()),
            'databases' => Database::query()->where('kind', Database::KIND_DATABASE)->with('plan.remote:id,name,provider,checked_at,check_error')->orderBy('name')->get(['id', 'name']),
            'destinations' => Connection::query()->destinations()->orderBy('name')->get(['id', 'name', 'provider', 'checked_at', 'check_error']),
            'root' => $store->root(),
        ]);
    }

    public function store(Request $request, Database $database): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:200'],
            'keep_days' => ['nullable', 'integer', 'between:1,3650'],
            'anonymize' => ['nullable', 'boolean'],
            'verify' => ['nullable', 'boolean'],
            'connection_id' => ['nullable', 'integer'],
        ]);
        $this->tasks->backup($database, $request->user(), [
            'note' => $data['note'] ?? null, 'keep_days' => $data['keep_days'] ?? null,
            'anonymize' => $request->boolean('anonymize'), 'verify' => $request->boolean('verify'),
            'connection_id' => self::destination($request, $database),
        ]);

        return back()->with('status', 'The backup is on its way.');
    }

    public function plan(Request $request, Database $database): RedirectResponse
    {
        $plan = PlanInput::save($request, $database);

        return back()->with('status', $plan->enabled ? 'The schedule is saved. The next backup is '.$plan->next()?->diffForHumans().'.' : 'Scheduled backups are off.');
    }

    /** A dump that becomes a copy like the others: nothing changes in the database. */
    public function upload(Request $request, Database $database, Uploads $uploads): JsonResponse
    {
        return $this->receive($request, $database, $uploads, null, fn (Backup $backup): string => route('backups.show', $backup));
    }

    /** A dump that takes the place of what the database holds. Its name is asked with every piece: the first one is refused without it. */
    public function import(Request $request, Database $database, Uploads $uploads): JsonResponse
    {
        $request->validate(['confirm' => ['required', Rule::in([$database->name])]], ['confirm.*' => 'Type the name of the database to replace what it holds.']);

        return $this->receive($request, $database, $uploads, Replacement::SAFETY_DAYS, function (Backup $backup) use ($request, $database): string {
            Audit::action('databases.imported', $database, ['file' => $backup->note, 'size' => $backup->size]);

            return route('tasks.show', $this->tasks->restore($backup, $database, null, $request->user()));
        });
    }

    /**
     * A file in pieces: each one its offset, the last one closes it.
     *
     * @param  callable(Backup $backup): string  $then  where to go next
     */
    private function receive(Request $request, Database $database, Uploads $uploads, ?int $keepDays, callable $then): JsonResponse
    {
        $data = $request->validate([
            'upload' => ['required', 'uuid'], 'offset' => ['required', 'integer', 'min:0'], 'total' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:255'], 'piece' => ['required', 'file'],
        ]);
        $body = fopen($request->file('piece')->getRealPath(), 'rb');
        $received = $uploads->append($database, $request->user(), $data['upload'], (int) $data['offset'], (int) $data['total'], $body);

        if ($received < (int) $data['total']) {
            return response()->json(['received' => $received]);
        }
        $backup = $uploads->finish($database, $request->user(), $data['upload'], $data['name'], keepDays: $keepDays);

        return response()->json(['received' => $received, 'url' => $then($backup)]);
    }

    public function show(Request $request, Backup $backup): View
    {
        BackupAccess::authorize($request->user(), $backup);

        return view('backups.show', [
            'backup' => $backup->load(['remote', 'creator', 'database']),
            'database' => $backup->database,
            'targets' => BackupAccess::targets($request->user())->orderBy('name')->pluck('name'),
            'destinations' => PlanInput::destinations(),
        ]);
    }

    public function download(Request $request, Backup $backup, BackupDownload $download): Response
    {
        return $download->backup(BackupAccess::authorize($request->user(), $backup));
    }

    public function verify(Request $request, Backup $backup): RedirectResponse
    {
        return redirect()->route('tasks.show', $this->tasks->verify(BackupAccess::authorize($request->user(), $backup), $request->user()));
    }

    public function send(Request $request, Backup $backup): RedirectResponse
    {
        BackupAccess::authorize($request->user(), $backup);
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate(['connection_id' => ['required', 'integer'], 'keep_days' => ['nullable', 'integer', 'between:1,3650']]);
        $connection = Connection::query()->destinations()->findOrFail($data['connection_id']);

        return redirect()->route('tasks.show', $this->tasks->upload($backup, $connection, isset($data['keep_days']) ? (int) $data['keep_days'] : null, $request->user()));
    }

    public function pin(Request $request, Backup $backup): RedirectResponse
    {
        BackupAccess::authorize($request->user(), $backup)->update(['pinned' => ! $backup->pinned]);

        return back()->with('status', $backup->pinned ? 'Kept until you delete it.' : 'It goes when its time comes.');
    }

    /** Into a database that exists: this one, or another. */
    public function restore(Request $request, Database $database, int $backup): RedirectResponse
    {
        $backup = BackupAccess::authorize($request->user(), Backup::query()->findOrFail($backup));
        $request->validate(['confirm' => ['required', 'in:'.$database->name], 'tables' => ['nullable', 'array'], 'tables.*' => ['string', Rule::in(array_map(strval(...), array_keys($backup->manifest ?? [])))]], ['confirm.*' => 'Type the name of the database to replace what it holds.']);
        $tables = $request->input('what') === 'some' ? array_values((array) $request->input('tables', [])) : null;
        if ($tables === []) {
            return back()->withInput()->withErrors(['tables' => 'Pick the tables to restore.']);
        }

        return redirect()->route('tasks.show', $this->tasks->restore($backup, $database, $tables, $request->user()));
    }

    public function restoreNew(Request $request, Backup $backup, Databases $databases): RedirectResponse
    {
        BackupAccess::authorize($request->user(), $backup);
        $name = $request->validate(['name' => DatabaseInput::name()], DatabaseInput::messages())['name'];
        $database = $databases->create(['name' => $name, 'note' => 'From the copy of '.$backup->database_name.' of '.$backup->created_at?->format('M j, Y H:i')], $request->user());

        return redirect()->route('tasks.show', $this->tasks->restore($backup, $database, null, $request->user()));
    }

    public function destroy(Request $request, Backup $backup, Backups $backups): RedirectResponse
    {
        BackupAccess::authorize($request->user(), $backup);
        $backups->delete($backup);

        return ($backup->database !== null ? redirect()->route('databases.backups', $backup->database) : redirect()->route('backups.index'))->with('status', 'The copy is deleted.');
    }

    /** Admins send a copy anywhere; a manager where the plan of the database already sends them. */
    public static function destination(Request $request, Database $database): ?int
    {
        $id = $request->integer('connection_id') ?: null;
        if ($id === null) {
            return null;
        }
        abort_unless($request->user()->isAdmin() || $database->plan?->connection_id === $id, 403, 'Only admins choose where copies go.');

        return Connection::query()->destinations()->findOrFail($id)->id;
    }
}
