<?php

namespace App\Http\Controllers;

use App\Access\DatabaseRole;
use App\Copies\BackupStore;
use App\MariaDb\Server;
use App\Metrics\DatabaseMetrics;
use App\Metrics\ServerMetrics;
use App\Models\Backup;
use App\Models\Database;
use App\Models\DbUser;
use App\Models\Mirror;
use App\Models\Problem;
use App\Models\Task;
use App\Services\MarioUpdates;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Server $server, MarioUpdates $updates, BackupStore $store, DatabaseMetrics $metrics, ServerMetrics $serverMetrics): View
    {
        $user = $request->user();
        $databases = $user->visibleDatabases()->withCount('networks')->with(['plan', 'mirror'])->orderByDesc('size')->get();
        $ids = $databases->pluck('id');
        $names = $databases->pluck('name')->all();
        $range = DatabaseMetrics::range($request->query('range'));

        return view('dashboard', [
            'status' => $server->status(),
            'databases' => $databases,
            'range' => $range,
            'metrics' => $metrics->series($names, $range, now()),
            'busiest' => $metrics->busiest($names, $range, now(), 5),
            'serverMetrics' => $user->isAdmin() ? $serverMetrics->series($range, now()) : null,
            'totalSize' => (int) $databases->sum('size'),
            'lastBackups' => Backup::query()->whereIn('database_id', $ids)->whereIn('kind', ['manual', 'scheduled', 'mirror'])->selectRaw('database_id, MAX(created_at) AS at')->groupBy('database_id')->pluck('at', 'database_id'),
            'tasks' => Task::query()->with(['database', 'user'])->visibleTo($user)->latest('id')->limit(8)->get(),
            'frozen' => Mirror::query()->whereIn('database_id', $ids)->whereNotNull('frozen_at')->with('database')->get(),
            'problems' => $user->isAdmin() ? Problem::query()->open()->count() : Problem::query()->open()->whereIn('database_id', $databases->filter(fn (Database $database): bool => $user->canIn($database, DatabaseRole::Viewer))->pluck('id'))->count(),
            'disk' => $user->isAdmin() ? $this->disk($store) : null,
            'dbUsers' => $user->isAdmin() ? DbUser::query()->count() : null,
            'update' => $user->isAdmin() ? $updates->state() : null,
        ]);
    }

    /** @return array{total: float, free: float, used_percent: float, databases: int, backups: int} */
    private function disk(BackupStore $store): array
    {
        $path = (string) config('mario.engine.data_dir', '/var/lib/mysql');
        $path = is_dir($path) ? $path : '/';
        $total = (float) (@disk_total_space($path) ?: 0);
        $free = (float) (@disk_free_space($path) ?: 0);

        return [
            'total' => $total,
            'free' => $free,
            'used_percent' => $total > 0 ? ($total - $free) / $total * 100 : 0.0,
            'databases' => (int) Database::query()->sum('size'),
            'backups' => (int) Cache::remember('mario.backups.used', 300, fn (): int => $store->used()),
        ];
    }
}
