<?php

namespace App\Console\Commands;

use App\MariaDb\Server;
use App\Models\Database;
use App\Monitor\Guard;
use App\Monitor\Problems;
use App\Monitor\Recorder;
use App\Monitor\ServerLimits;
use App\Monitor\SignIns;
use App\Monitor\SlowLog;
use App\Monitor\SlowQueries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Every minute: the slow queries, the sign-ins that were refused, the limits, what to notify, and the
 * recordings that are due. With rules on long queries it looks again every fifteen seconds.
 */
class Monitor extends Command
{
    protected $signature = 'mario:monitor {--once : Look once instead of for the whole minute}';

    protected $description = 'Read the slow queries, apply the limits, notify.';

    public function handle(Server $server, SlowLog $log, SlowQueries $slow, SignIns $signIns, Guard $guard, ServerLimits $limits, Recorder $recorder, Problems $problems): int
    {
        if (! $server->reachable()) {
            return self::SUCCESS;
        }

        // A recording reads the log itself.
        if (! $log->recording()) {
            $this->attempt('log', function () use ($log): void {
                try {
                    $log->ensure();
                } catch (Throwable $e) {
                    $log->repair();
                    throw $e;
                }
            });
            $this->attempt('slow queries', fn () => $slow->add($log->drain()));
        }
        $this->attempt('limits', fn () => $limits->apply());
        $this->attempt('sign-ins', fn () => $signIns->read());
        $this->attempt('server', fn () => $guard->lookAtServer());
        $this->attempt('slow query alerts', fn () => $guard->slowQueries());
        $this->attempt('recordings', fn () => $this->record($recorder));
        if (Cache::add('mario.monitor.forget', true, 6 * 3600)) {
            $this->attempt('old entries', function () use ($slow, $signIns, $problems): void {
                $slow->forget();
                $signIns->forget();
                $problems->forget();
            });
        }

        $this->attempt('activity', fn () => $guard->look());
        for ($i = 1; $i < 4 && ! $this->option('once') && $guard->isNeeded(); $i++) {
            Sleep::for(14)->seconds();
            $this->attempt('activity', fn () => $guard->look());
        }

        return self::SUCCESS;
    }

    /** One at a time: the one that has waited the longest. */
    private function record(Recorder $recorder): void
    {
        $due = Database::query()->whereNotNull('record_every_hours')->get()
            ->filter(fn (Database $database): bool => $database->recorded_at === null || $database->recorded_at->addHours((int) $database->record_every_hours)->isPast())
            ->sortBy(fn (Database $database): int => (int) $database->recorded_at?->timestamp)->first();
        if ($due !== null) {
            try {
                $recorder->start($due, Recorder::SCHEDULED_SECONDS, scheduled: true);
            } catch (ValidationException) {
                // Another one is running: the next minute.
            }
        }
    }

    private function attempt(string $what, callable $run): void
    {
        try {
            $run();
        } catch (Throwable $e) {
            $this->warn("{$what}: {$e->getMessage()}");
        }
    }
}
