<?php

namespace App\Http\Controllers;

use App\Access\TaskAccess;
use App\Copies\BackupStore;
use App\Copies\Upcoming;
use App\Models\Task;
use App\Tasks\Tasks;
use App\Tasks\TaskStates;
use App\Tasks\Workers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Activity: what is running, what comes next, and how it went.
 */
class TaskController extends Controller
{
    public function index(Request $request, Workers $workers, Upcoming $upcoming): View
    {
        $user = $request->user();
        // The kinds had a page each: links people kept go to their group.
        $group = array_find_key(Task::GROUPS, fn (array $group, string $key): bool => $key === $request->query('group') || in_array($request->query('kind'), $group[1], true));
        $failed = $request->query('state') === 'failed';
        $mine = fn (): Builder => Task::query()->with(['user', 'sync', 'database'])->visibleTo($user);

        return view('tasks.index', [
            'active' => $mine()->active()->orderByRaw("status = 'running' desc")->orderBy('id')->limit(50)->get(),
            'upcoming' => $upcoming->for($user),
            'done' => $mine()->whereNotNull('finished_at')
                ->when($group !== null, fn (Builder $query) => $query->whereIn('kind', Task::GROUPS[$group][1]))
                ->when($failed, fn (Builder $query) => $query->where('status', Task::FAILED))
                ->latest('id')->paginate(40)->withQueryString()->fragment('done'),
            'failures' => Task::query()->visibleTo($user)->where('status', Task::FAILED)->where('finished_at', '>=', now()->subDay())->count(),
            'group' => $group, 'failed' => $failed, 'pool' => $workers->state(),
        ]);
    }

    /** What the pages with something running ask every couple of seconds. */
    public function status(Request $request, TaskStates $states, Workers $workers): JsonResponse
    {
        $user = $request->user();
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids')), ctype_digit(...)), 0, 50);

        return response()->json([
            'active' => Task::query()->active()->visibleTo($user)->count(),
            'working' => $workers->working(),
            'tasks' => $ids === [] ? [] : Task::query()->visibleTo($user)->whereKey($ids)->get()->map(fn (Task $task): array => $states->of($task) + ['log' => $request->boolean('log') ? ($task->log ?? []) : null])->values(),
        ]);
    }

    public function show(Request $request, int $task, Tasks $tasks): View
    {
        $task = $this->find($request, $task, ['user', 'database', 'sync']);

        return view('tasks.show', [
            'task' => $task,
            'retry' => $tasks->canRetry($task) && TaskAccess::canRetry($request->user(), $task),
            'download' => TaskAccess::canDownload($request->user(), $task),
            'again' => $task->status === Task::FAILED ? Task::query()->visibleTo($request->user())->where('retry_of', $task->retry_of ?? $task->id)->where('id', '>', $task->id)->oldest('id')->first() : null,
        ]);
    }

    public function cancel(Request $request, int $task, Tasks $tasks): RedirectResponse
    {
        $tasks->cancel($this->find($request, $task));

        return back()->with('status', 'Asked to stop: what was half done is thrown away.');
    }

    public function retry(Request $request, int $task, Tasks $tasks): RedirectResponse
    {
        $task = $this->find($request, $task, ['database', 'sync']);
        abort_unless(TaskAccess::canRetry($request->user(), $task), 403);

        return redirect()->route('tasks.show', $tasks->retry($task, $request->user()));
    }

    public function download(Request $request, int $task, BackupStore $store): BinaryFileResponse|RedirectResponse
    {
        $task = $this->find($request, $task, ['database']);
        abort_unless(TaskAccess::canDownload($request->user(), $task), 404);
        $file = $store->absolute((string) ($task->output['path'] ?? ''));

        return is_file($file)
            ? response()->download($file, (string) $task->output['name'], ['Content-Type' => 'application/octet-stream'])
            : redirect()->route('tasks.show', $task)->withErrors(['file' => 'The file stayed for a day, and is gone. Ask for a new one.']);
    }

    /** @param  list<string>  $with */
    private function find(Request $request, int $id, array $with = []): Task
    {
        return Task::query()->with($with)->visibleTo($request->user())->findOrFail($id);
    }
}
