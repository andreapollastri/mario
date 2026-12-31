<?php

namespace App\Tasks;

use App\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The processes that do what takes time: `php artisan queue:work`, kept alive by Supervisor. Each one
 * leaves a line in `workers` every few seconds, so a page can say in one query whether they are there.
 */
class Workers
{
    /** Heard of within this long, a worker is there. */
    private const int SEEN_SECONDS = 60;

    private const int EVERY_SECONDS = 10;

    private int $beatAt = 0;

    /** Without a queue (tests, and the seeds of the demo) tasks run on the spot. */
    public function inline(): bool
    {
        return config('queue.default') === 'sync';
    }

    /** A worker starts. */
    public function register(string $queue): void
    {
        $this->beatAt = time();
        DB::table('workers')->where('seen_at', '<', now()->subDay())->delete();
        DB::table('workers')->upsert([['pid' => getmypid(), 'queue' => $queue, 'started_at' => now(), 'seen_at' => now()]], ['pid'], ['queue', 'started_at', 'seen_at']);
    }

    /** On every turn of a worker's loop. True when it was time to say it. */
    public function beat(string $queue): bool
    {
        if (time() - $this->beatAt < self::EVERY_SECONDS) {
            return false;
        }
        $this->beatAt = time();
        DB::table('workers')->upsert([['pid' => getmypid(), 'queue' => $queue, 'started_at' => now(), 'seen_at' => now()]], ['pid'], ['queue', 'seen_at']);

        return true;
    }

    /** A worker ends by itself: after an update, or once an hour. */
    public function leave(): void
    {
        try {
            DB::table('workers')->where('pid', getmypid())->delete();
        } catch (Throwable) {
            // It is on its way out: the line goes stale by itself.
        }
    }

    /** They finish what they are doing, and start again with the settings and the code of now. */
    public function restart(): void
    {
        Artisan::call('queue:restart');
    }

    /** How many are there. A worker in the middle of a task does not loop: the task speaks for it. */
    public function count(string $queue = Task::COPIES): int
    {
        return DB::table('workers')->where('queue', $queue)
            ->where(fn ($query) => $query->where('seen_at', '>=', now()->subSeconds(self::SEEN_SECONDS))
                ->orWhereIn('pid', Task::query()->where('status', Task::RUNNING)->whereNotNull('pid')->select('pid')))
            ->count();
    }

    public function working(string $queue = Task::COPIES): bool
    {
        return $this->inline() || $this->count($queue) > 0;
    }

    public function lastSeen(): ?Carbon
    {
        $at = DB::table('workers')->max('seen_at');

        return $at === null ? null : Carbon::parse($at);
    }

    /** Away for long enough to tell somebody: an update takes them away for a moment. */
    public function missing(): bool
    {
        $since = $this->lastSeen() ?? Task::query()->active()->oldest('id')->first()?->created_at;

        return ! $this->working() && $since !== null && $since->lt(now()->subMinutes(5));
    }

    /**
     * What the pages and the command line show.
     *
     * @return array{working: bool, workers: int, running: int, waiting: int, seen_at: ?string}
     */
    public function state(): array
    {
        $tasks = Task::query()->active()->whereNotIn('kind', Task::LIGHT)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return [
            'working' => $this->working(),
            'workers' => $this->count(),
            'running' => (int) ($tasks[Task::RUNNING] ?? 0),
            'waiting' => (int) ($tasks[Task::PENDING] ?? 0),
            'seen_at' => $this->lastSeen()?->toIso8601String(),
        ];
    }
}
