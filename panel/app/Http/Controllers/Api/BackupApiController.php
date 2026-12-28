<?php

namespace App\Http\Controllers\Api;

use App\Access\BackupAccess;
use App\Copies\BackupDownload;
use App\Copies\Backups;
use App\Copies\PlanInput;
use App\Copies\Uploads;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Connection;
use App\Models\Database;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BackupApiController extends Controller
{
    public function __construct(private Tasks $tasks) {}

    public function all(Request $request): JsonResponse
    {
        return $this->page(Backup::query()->when($request->query('database'), fn ($query, $name) => $query->where('database_name', (string) $name)), $request);
    }

    public function index(Request $request, Database $database): JsonResponse
    {
        return $this->page($database->backups(), $request);
    }

    public function show(Request $request, Backup $backup): JsonResponse
    {
        return response()->json(['data' => BackupAccess::authorize($request->user(), $backup)->toApi() + ['tables' => $backup->manifest === null ? null : (object) $backup->manifest]]);
    }

    public function store(Request $request, Database $database): JsonResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:200'], 'keep_days' => ['nullable', 'integer', 'between:1,3650'],
            'anonymize' => ['nullable', 'boolean'], 'verify' => ['nullable', 'boolean'], 'connection_id' => ['nullable', 'integer'],
        ]);
        $task = $this->tasks->backup($database, $request->user(), [
            'note' => $data['note'] ?? null, 'keep_days' => $data['keep_days'] ?? null,
            'anonymize' => $request->boolean('anonymize'), 'verify' => $request->boolean('verify'),
            'connection_id' => BackupController::destination($request, $database),
        ]);

        return response()->json(['task' => $task->toApi()], 202);
    }

    /** The body of the request is the file: `curl -T dump.sql.gz`. */
    public function upload(Request $request, Database $database, Uploads $uploads): JsonResponse
    {
        set_time_limit(0);
        $file = $request->file('file');
        $body = $file !== null ? fopen($file->getRealPath(), 'rb') : $request->getContent(true);
        $backup = $uploads->receive($database, $request->user(), $body, (string) $request->query('name', $file?->getClientOriginalName() ?? 'dump.sql'), is_string($request->query('note')) ? mb_substr($request->query('note'), 0, 200) : null);

        return response()->json(['data' => $backup->toApi()], 201);
    }

    public function update(Request $request, Backup $backup): JsonResponse
    {
        BackupAccess::authorize($request->user(), $backup);
        $backup->update($request->validate(['pinned' => ['sometimes', 'boolean'], 'note' => ['sometimes', 'nullable', 'string', 'max:200']]));

        return $this->show($request, $backup);
    }

    public function download(Request $request, Backup $backup, BackupDownload $download): Response
    {
        return $download->backup(BackupAccess::authorize($request->user(), $backup));
    }

    public function verify(Request $request, Backup $backup): JsonResponse
    {
        return response()->json(['task' => $this->tasks->verify(BackupAccess::authorize($request->user(), $backup), $request->user())->toApi()], 202);
    }

    public function send(Request $request, Backup $backup): JsonResponse
    {
        BackupAccess::authorize($request->user(), $backup);
        abort_unless($request->user()->isAdmin(), 403, 'Only admins choose where copies go.');
        $data = $request->validate(['connection_id' => ['required', 'integer'], 'keep_days' => ['nullable', 'integer', 'between:1,3650']]);
        $connection = Connection::query()->destinations()->findOrFail($data['connection_id']);

        return response()->json(['task' => $this->tasks->upload($backup, $connection, isset($data['keep_days']) ? (int) $data['keep_days'] : null, $request->user())->toApi()], 202);
    }

    public function restore(Request $request, Database $database): JsonResponse
    {
        $data = $request->validate(['backup_id' => ['required', 'integer'], 'tables' => ['nullable', 'array', 'min:1'], 'tables.*' => ['string']]);
        $backup = BackupAccess::authorize($request->user(), Backup::query()->findOrFail($data['backup_id']));

        return response()->json(['task' => $this->tasks->restore($backup, $database, isset($data['tables']) ? array_values($data['tables']) : null, $request->user())->toApi()], 202);
    }

    public function plan(Database $database): JsonResponse
    {
        return response()->json(['data' => PlanInput::present($database->plan)]);
    }

    public function setPlan(Request $request, Database $database): JsonResponse
    {
        return response()->json(['data' => PlanInput::present(PlanInput::save($request, $database))]);
    }

    public function destroy(Request $request, Backup $backup, Backups $backups): Response
    {
        $backups->delete(BackupAccess::authorize($request->user(), $backup));

        return response()->noContent();
    }

    private function page($query, Request $request): JsonResponse
    {
        $page = $query->with('remote')->latest()->latest('id')->paginate(max(1, min(200, $request->integer('per', 50))));

        return response()->json(['data' => array_map(fn (Backup $backup): array => $backup->toApi(), $page->items()), 'meta' => ['page' => $page->currentPage(), 'per' => $page->perPage(), 'total' => $page->total(), 'more' => $page->hasMorePages()]]);
    }
}
