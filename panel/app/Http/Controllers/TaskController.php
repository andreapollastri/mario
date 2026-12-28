<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $kind = array_key_exists((string) $request->query('kind'), Task::KINDS) ? (string) $request->query('kind') : null;

        return view('tasks.index', [
            'tasks' => Task::query()->with(['user', 'sync'])->visibleTo($request->user())->when($kind !== null, fn ($query) => $query->where('kind', $kind))->latest('id')->paginate(40)->withQueryString(),
            'kind' => $kind,
        ]);
    }

    /** What the pages with a running task ask every couple of seconds. */
    public function status(Request $request): JsonResponse
    {
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids')), ctype_digit(...)), 0, 50);

        return response()->json(['tasks' => Task::query()->visibleTo($request->user())->whereKey($ids)->get()->map(fn (Task $task): array => [
            'id' => $task->id, 'status' => $task->status, 'label' => $task->statusLabel(), 'step' => $task->step, 'message' => $task->message,
            'percent' => $task->percent(), 'active' => $task->isActive(), 'progress' => $task->progressLabel(), 'log' => $request->boolean('log') ? ($task->log ?? []) : null,
        ])->values()]);
    }

    public function show(Request $request, int $task): View
    {
        $task = Task::query()->with(['user', 'database', 'sync'])->visibleTo($request->user())->findOrFail($task);

        return view('tasks.show', ['task' => $task, 'ahead' => $task->status === Task::PENDING ? Task::query()->active()->where('id', '<', $task->id)->count() : 0]);
    }

    public function cancel(Request $request, int $task, Tasks $tasks): RedirectResponse
    {
        $tasks->cancel(Task::query()->visibleTo($request->user())->findOrFail($task));

        return back()->with('status', 'Asked to stop: what was half done is thrown away.');
    }
}
