<?php

namespace App\Http\Controllers\Api;

use App\Copies\Backups;
use App\Copies\ConnectionInput;
use App\Copies\Connections;
use App\Copies\RemoteServers;
use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Support\Providers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ConnectionApiController extends Controller
{
    public function __construct(private Connections $connections) {}

    public function providers(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (string $id): array => ['id' => $id, 'kind' => Providers::kind($id), 'label' => Providers::label($id)], Providers::ids())]);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => Connection::query()->orderBy('name')->get()->map(fn (Connection $connection): array => $connection->toApi())]);
    }

    public function show(Connection $connection): JsonResponse
    {
        return response()->json(['data' => $connection->toApi()]);
    }

    public function store(Request $request): JsonResponse
    {
        $connection = Connection::query()->create(ConnectionInput::validate($request));
        $this->connections->check($connection);

        return response()->json(['data' => $connection->toApi()], 201);
    }

    /** Send every field, as when it was made; the secret can be left out to keep it. */
    public function update(Request $request, Connection $connection): JsonResponse
    {
        $connection->update(ConnectionInput::validate($request, $connection));
        $this->connections->check($connection);

        return $this->show($connection);
    }

    public function check(Connection $connection): JsonResponse
    {
        $this->connections->check($connection);

        return $this->show($connection);
    }

    public function databases(Connection $connection, RemoteServers $servers): JsonResponse
    {
        abort_unless($connection->isServer(), 422, 'This is not a database server.');

        return response()->json(['data' => $servers->databases($connection)]);
    }

    public function discover(Connection $connection, Backups $backups): JsonResponse
    {
        abort_if($connection->isServer(), 422, 'Copies are at S3 and SFTP destinations.');

        return response()->json(['found' => $backups->discover($connection)]);
    }

    public function destroy(Connection $connection): Response
    {
        $this->connections->delete($connection);

        return response()->noContent();
    }
}
