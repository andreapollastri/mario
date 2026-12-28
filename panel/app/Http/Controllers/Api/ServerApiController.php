<?php

namespace App\Http\Controllers\Api;

use App\Access\DbUsers;
use App\Http\Controllers\Controller;
use App\MariaDb\Server;
use App\Models\Backup;
use App\Models\Database;
use App\Models\DbUser;
use App\Services\MarioUpdates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServerApiController extends Controller
{
    /** Whose token this is, and what it can do. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        return response()->json(['data' => [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'databases' => $user->isAdmin() ? null : (object) $user->visibleDatabases()->orderBy('name')->get()->mapWithKeys(fn (Database $database): array => [$database->name => $user->roleIn($database)?->value])->all(),
            'token' => [
                'name' => $token->name ?? null,
                'abilities' => $token->abilities ?? [],
                'networks' => $token->networks ?? null,
                'databases' => $token->databases ?? null,
                'expires_at' => ($token->expires_at ?? null)?->toIso8601String(),
            ],
        ]]);
    }

    public function show(Server $server, MarioUpdates $updates): JsonResponse
    {
        $status = $server->status();

        return response()->json(['data' => [
            'host' => DbUsers::host(),
            'port' => (int) config('mario.engine.public_port'),
            'mario_version' => $updates->version(),
            'mariadb' => $status,
            'databases' => Database::query()->count(),
            'databases_size' => (int) Database::query()->sum('size'),
            'db_users' => DbUser::query()->count(),
            'backups' => Backup::query()->count(),
        ]]);
    }
}
