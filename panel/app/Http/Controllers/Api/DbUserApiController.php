<?php

namespace App\Http\Controllers\Api;

use App\Access\DbUserAccess;
use App\Access\DbUsers;
use App\Http\Controllers\Controller;
use App\Models\DbUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DbUserApiController extends Controller
{
    public function __construct(private DbUsers $users, private DbUserAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user();

        return response()->json(['data' => $this->access->visible($viewer)->orderBy('name')->get()->map(fn (DbUser $user): array => $this->users->present($user, $viewer))]);
    }

    public function show(Request $request, DbUser $dbUser): JsonResponse
    {
        abort_if($this->access->visible($request->user())->whereKey($dbUser->id)->doesntExist(), 404);

        return response()->json(['data' => $this->users->present($dbUser, $request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin() || $this->access->managed($request->user()) !== [], 403);
        [$user, $password] = $this->users->create(DbUsers::validate($request), $request->user());

        return response()->json(['data' => $this->users->present($user, $request->user()), 'connection' => DbUsers::connection($user, $password)], 201);
    }

    public function update(Request $request, DbUser $dbUser): JsonResponse
    {
        $this->users->update($dbUser, DbUsers::validate($request, $dbUser), $request->user());

        return $this->show($request, $dbUser->refresh());
    }

    public function grants(Request $request, DbUser $dbUser): JsonResponse
    {
        $request->validate(['databases' => ['present', 'array']]);
        $this->users->setGrants($dbUser, DbUsers::validate($request, $dbUser)['databases'] ?? [], $request->user());

        return $this->show($request, $dbUser->refresh());
    }

    public function password(Request $request, DbUser $dbUser): JsonResponse
    {
        $data = $request->validate(['password' => DbUsers::rules()['password']]);
        $password = $this->users->rotate($dbUser, $request->user(), $data['password'] ?? null);

        return response()->json(['data' => $this->users->present($dbUser->refresh(), $request->user()), 'connection' => DbUsers::connection($dbUser, $password)]);
    }

    public function destroy(Request $request, DbUser $dbUser): Response
    {
        $this->users->delete($dbUser, $request->user());

        return response()->noContent();
    }
}
