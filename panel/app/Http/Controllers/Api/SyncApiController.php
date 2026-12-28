<?php

namespace App\Http\Controllers\Api;

use App\Copies\Transfers;
use App\Http\Controllers\Controller;
use App\Models\Sync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SyncApiController extends Controller
{
    public function __construct(private Transfers $transfers) {}

    public function transfer(Request $request): JsonResponse
    {
        return response()->json(['task' => $this->transfers->start($request, false)['task']->toApi()], 202);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => Sync::query()->with(['database', 'remote'])->latest('id')->get()->map(fn (Sync $sync): array => Transfers::present($sync))]);
    }

    public function show(Sync $sync): JsonResponse
    {
        return response()->json(['data' => Transfers::present($sync)]);
    }

    public function store(Request $request): JsonResponse
    {
        ['task' => $task, 'sync' => $sync] = $this->transfers->start($request, true);

        return response()->json(['data' => Transfers::present($sync), 'task' => $task->toApi()], 201);
    }

    public function update(Request $request, Sync $sync): JsonResponse
    {
        return response()->json(['data' => Transfers::present($this->transfers->update($sync, $request))]);
    }

    public function run(Request $request, Sync $sync): JsonResponse
    {
        return response()->json(['task' => $this->transfers->run($sync, $request)->toApi()], 202);
    }

    public function destroy(Sync $sync): Response
    {
        $sync->delete();

        return response()->noContent();
    }
}
