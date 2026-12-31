<?php

namespace App\Http\Controllers\Api;

use App\Copies\Mirrors;
use App\Http\Controllers\Controller;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\Task;
use App\Support\RuleSchedule;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MirrorApiController extends Controller
{
    public function __construct(private Mirrors $mirrors, private Tasks $tasks) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => Mirror::query()->with(['database', 'source', 'remote'])->get()->map(fn (Mirror $mirror): array => Mirrors::present($mirror))]);
    }

    /** Of a mirror, its state; of a database, its mirrors. */
    public function show(Database $database): JsonResponse
    {
        return response()->json(['data' => $database->isMirror() && $database->mirror !== null
            ? Mirrors::present($database->mirror)
            : ['mirrors' => $database->mirrors()->with('database')->get()->map(fn (Mirror $mirror): array => Mirrors::present($mirror))]]);
    }

    public function store(Request $request, Database $database): JsonResponse
    {
        return $this->created($this->mirrors->create($request, $database, $request->user()));
    }

    public function storeRemote(Request $request): JsonResponse
    {
        return $this->created($this->mirrors->create($request, null, $request->user()));
    }

    public function update(Request $request, Database $database): JsonResponse
    {
        return response()->json(['data' => Mirrors::present($this->mirrors->update($request, $database))]);
    }

    public function run(Request $request, Database $database): JsonResponse
    {
        return $this->refresh($request, $database, false);
    }

    public function accept(Request $request, Database $database): JsonResponse
    {
        abort_unless($database->mirror?->frozen() ?? false, 422, 'This mirror is not frozen.');

        return $this->refresh($request, $database, true);
    }

    private function refresh(Request $request, Database $database, bool $accept): JsonResponse
    {
        $mirror = $database->mirror ?? abort(404);

        return response()->json(['task' => $this->tasks->refresh($database, RuleSchedule::keepHours($mirror->rules[0] ?? []), $request->user(), $accept)->toApi()], 202);
    }

    private function created(Database $mirror): JsonResponse
    {
        return response()->json(['data' => Mirrors::present($mirror->refresh()->mirror), 'task' => Task::query()->where('database_id', $mirror->id)->latest('id')->first()?->toApi()], 201);
    }
}
