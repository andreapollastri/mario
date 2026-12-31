<?php

namespace App\Http\Controllers;

use App\Copies\Mirrors;
use App\Copies\RemoteServers;
use App\Copies\Transfers;
use App\MariaDb\EngineException;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Databases that come from other servers, or go there.
 */
class TransferController extends Controller
{
    public function index(): View
    {
        return view('transfers.index', [
            'syncs' => Sync::query()->with(['database', 'remote', 'tasks' => fn ($query) => $query->latest('id')->limit(1)])->latest('id')->get(),
            'tasks' => Task::query()->with('user')->whereIn('kind', ['import', 'export'])->whereNotNull('finished_at')->latest('id')->limit(15)->get(),
            'servers' => Mirrors::servers(),
            'running' => Task::query()->with('database')->active()->whereIn('kind', ['import', 'export'])->orderBy('id')->get(),
        ]);
    }

    /** The servers to copy from and to. */
    public function servers(): View
    {
        return view('transfers.servers', ['servers' => Connection::query()->servers()->withCount(['mirrors', 'syncs'])->orderBy('name')->get()]);
    }

    public function create(Request $request, RemoteServers $servers): View|RedirectResponse
    {
        if (Mirrors::servers() === []) {
            return redirect()->route('connections.create', ['provider' => 'mariadb'])->with('status', 'First, the server to transfer from or to.');
        }

        $connection = is_numeric($request->query('connection')) ? Connection::query()->servers()->find((int) $request->query('connection')) : null;
        $databases = $error = null;
        try {
            $databases = $connection === null ? null : $servers->databases($connection);
        } catch (EngineException $e) {
            $error = $e->getMessage();
        }

        return view('transfers.create', [
            'servers' => Mirrors::servers(), 'connection' => $connection, 'remote' => $databases, 'error' => $error,
            'direction' => $request->query('direction') === 'export' ? 'export' : 'import',
            'databases' => Database::query()->orderBy('name')->get(['name', 'kind']),
        ]);
    }

    public function store(Request $request, Transfers $transfers): RedirectResponse
    {
        ['task' => $task, 'sync' => $sync] = $transfers->start($request, $request->boolean('repeat'));

        return $sync === null ? redirect()->route('tasks.show', $task) : redirect()->route('transfers.index')->with('status', 'The first run has started. The next ones follow: '.strtolower($sync->intervalLabel()).'.');
    }
}
