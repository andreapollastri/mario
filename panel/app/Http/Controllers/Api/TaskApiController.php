<?php

namespace App\Http\Controllers\Api;

use App\Access\TaskAccess;
use App\Copies\BackupStore;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TaskApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $only = $request->user()->currentAccessToken()->databases ?? null;
        $tasks = Task::query()->visibleTo($request->user())
            ->when($only !== null, fn ($query) => $query->whereIn('database_name', $only))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', (string) $status))
            ->when($request->query('database'), fn ($query, $name) => $query->where('database_name', (string) $name))
            ->latest('id')->paginate(max(1, min(200, $request->integer('per', 50))));

        return response()->json(['data' => array_map(fn (Task $task): array => $task->toApi(), $tasks->items()), 'meta' => ['page' => $tasks->currentPage(), 'per' => $tasks->perPage(), 'total' => $tasks->total(), 'more' => $tasks->hasMorePages()]]);
    }

    public function show(Request $request, int $task): JsonResponse
    {
        $task = $this->find($request, $task);

        return response()->json(['data' => $task->toApi() + ['log' => $task->log ?? []]]);
    }

    public function cancel(Request $request, int $task, Tasks $tasks): JsonResponse
    {
        $task = $this->find($request, $task);
        $tasks->cancel($task);

        return response()->json(['data' => $task->refresh()->toApi()]);
    }

    public function retry(Request $request, int $task, Tasks $tasks): JsonResponse
    {
        $task = $this->find($request, $task);
        abort_unless(TaskAccess::canRetry($request->user(), $task), 403);

        return response()->json(['task' => $tasks->retry($task, $request->user())->toApi()], 202);
    }

    /** The file of a `download`, for a day. */
    public function download(Request $request, int $task, BackupStore $store): BinaryFileResponse
    {
        $task = $this->find($request, $task);
        abort_unless(TaskAccess::canDownload($request->user(), $task), 404);
        $file = $store->absolute((string) ($task->output['path'] ?? ''));
        abort_unless(is_file($file), 404, 'The file stayed for a day, and is gone. Ask for a new one.');

        return response()->download($file, (string) $task->output['name'], ['Content-Type' => 'application/octet-stream']);
    }

    private function find(Request $request, int $id): Task
    {
        $task = Task::query()->visibleTo($request->user())->findOrFail($id);
        $only = $request->user()->currentAccessToken()->databases ?? null;
        abort_if($only !== null && ! in_array($task->database_name, $only, true), 404);

        return $task;
    }
}
