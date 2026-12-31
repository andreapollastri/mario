<?php

namespace App\Http\Controllers;

use App\Copies\ConnectionInput;
use App\Copies\Connections;
use App\Models\Connection;
use App\Support\Providers;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The other places: MariaDB and MySQL servers, S3 buckets, SFTP folders.
 */
class ConnectionController extends Controller
{
    public function __construct(private Connections $connections) {}

    /** Servers are with the transfers, destinations with the backups: links people kept still work. */
    public function index(): RedirectResponse
    {
        return redirect()->route('transfers.servers');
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
    public function discover(Request $request, Connection $connection, Tasks $tasks): RedirectResponse
    {
        abort_if($connection->isServer(), 422);

        return redirect()->route('tasks.show', $tasks->discover($connection, $request->user()));
    }

    public function destroy(Connection $connection): RedirectResponse
    {
        $this->connections->delete($connection);

        return redirect()->route($connection->isServer() ? 'transfers.servers' : 'backups.destinations')->with('status', "{$connection->name} is deleted. What is there stays there.");
    }

    private function checked(Connection $connection): RedirectResponse
    {
        $error = $this->connections->check($connection);
        $back = redirect()->route('connections.show', $connection);

        return $error === null ? $back->with('status', "{$connection->name} works.") : $back->withErrors(['check' => "{$connection->name} does not work yet: {$error}"]);
    }
}
