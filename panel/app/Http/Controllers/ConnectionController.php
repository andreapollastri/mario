<?php

namespace App\Http\Controllers;

use App\Copies\Backups;
use App\Copies\ConnectionInput;
use App\Copies\Connections;
use App\Models\Connection;
use App\Support\Providers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The other places: MariaDB and MySQL servers, S3 buckets, SFTP folders.
 */
class ConnectionController extends Controller
{
    public function __construct(private Connections $connections) {}

    public function index(): View
    {
        return view('connections.index', ['connections' => Connection::query()->orderBy('name')->get()->groupBy(fn (Connection $connection): string => $connection->isServer() ? 'servers' : 'destinations')]);
    }

    public function create(Request $request): View
    {
        $provider = (string) $request->query('provider', 'mariadb');

        return view('connections.form', ['connection' => null, 'provider' => in_array($provider, Providers::ids(), true) ? $provider : 'mariadb']);
    }

    public function store(Request $request): RedirectResponse
    {
        $connection = Connection::query()->create(ConnectionInput::validate($request));

        return $this->checked($connection);
    }

    public function show(Connection $connection): View
    {
        return view('connections.form', ['connection' => $connection, 'provider' => $connection->provider, 'uses' => $this->connections->uses($connection)]);
    }

    public function update(Request $request, Connection $connection): RedirectResponse
    {
        $request->merge(['path_style' => $request->boolean('path_style')]);
        $connection->update(ConnectionInput::validate($request, $connection));

        return $this->checked($connection);
    }

    public function check(Connection $connection): RedirectResponse
    {
        return $this->checked($connection);
    }

    /** Find the copies that are at a destination already: after moving to a new server. */
    public function discover(Connection $connection, Backups $backups): RedirectResponse
    {
        abort_if($connection->isServer(), 422);
        $found = $backups->discover($connection);

        return redirect()->route('backups.index')->with('status', $found === 0 ? "No new copies at {$connection->name}." : "Found {$found} ".($found === 1 ? 'copy' : 'copies')." at {$connection->name}.");
    }

    public function destroy(Connection $connection): RedirectResponse
    {
        $this->connections->delete($connection);

        return redirect()->route('connections.index')->with('status', "{$connection->name} is deleted. What is there stays there.");
    }

    private function checked(Connection $connection): RedirectResponse
    {
        $error = $this->connections->check($connection);
        $back = redirect()->route('connections.show', $connection);

        return $error === null ? $back->with('status', "{$connection->name} works.") : $back->withErrors(['check' => "{$connection->name} does not work yet: {$error}"]);
    }
}
