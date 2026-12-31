<?php

namespace App\Tasks;

use App\Copies\Backups;
use App\Models\BackupPlan;
use App\Models\Mirror;
use App\Models\Sync;
use App\Models\Task;
use App\Support\RuleSchedule;
use Illuminate\Support\Facades\Cache;

/**
 * Asks for what is due: backups, mirrors, repeated transfers. Called every minute, it only puts tasks
 * in the queue; the workers do them.
 */
class Scheduler
{
    public function __construct(private Tasks $tasks, private Reaper $reaper, private Backups $backups) {}

    public function run(): void
    {
        $now = now();

        foreach (BackupPlan::query()->where('enabled', true)->with('database')->get() as $plan) {
            $rule = RuleSchedule::due($plan->rules, $plan->last_due_at ?? $plan->created_at, $now);
            if ($rule !== null && $plan->database !== null) {
                $plan->forceFill(['last_due_at' => $now])->saveQuietly();
                $this->tasks->scheduledBackup($plan, (int) ($rule['keep_days'] ?? 7));
            }
        }

        foreach (Mirror::query()->where('enabled', true)->whereNull('frozen_at')->with('database')->get() as $mirror) {
            $rule = RuleSchedule::due($mirror->rules, $mirror->last_due_at ?? $mirror->created_at, $now);
            if ($rule !== null && $mirror->database !== null) {
                $mirror->forceFill(['last_due_at' => $now])->saveQuietly();
                $this->tasks->refresh($mirror->database, (int) ($rule['keep_days'] ?? 14));
            }
        }

        foreach (Sync::query()->where('enabled', true)->where('next_run_at', '<=', $now)->with(['database', 'remote'])->get() as $sync) {
            $sync->forceFill(['next_run_at' => $now->copy()->addMinutes($sync->interval_minutes)])->saveQuietly();
            // The last run still going: this turn is skipped.
            if ($sync->database !== null && $sync->remote !== null && ! $sync->tasks()->active()->exists()) {
                $this->tasks->sync($sync);
            }
        }

        if (Cache::add('mario.expire', true, 3600)) {
            $this->backups->expired()->isEmpty() || $this->tasks->expire();
            $this->backups->sweep();
            Task::query()->whereNotNull('finished_at')->where('finished_at', '<', now()->subDays((int) config('mario.tasks.keep_days', 30)))->delete();
        }

        $this->reaper->reap();
        $this->reaper->requeue();
    }
}
