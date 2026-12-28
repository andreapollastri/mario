<?php

namespace App\Tasks;

use App\Models\Task;
use Closure;

/**
 * How a running task tells the panel where it is, and hears that it has to stop.
 */
class Progress
{
    private const float EVERY = 2.0;

    private const int LOG_LINES = 100;

    private float $savedAt = 0.0;

    private bool $protected = false;

    public function __construct(private readonly Task $task) {}

    /** The next step, and the bytes it goes through when they are known. */
    public function step(string $step, ?int $total = null): void
    {
        $this->log($step);
        $this->task->forceFill(['step' => mb_substr($step, 0, 120), 'bytes_done' => 0, 'bytes_total' => $total > 0 ? $total : null]);
        $this->save();
    }

    /** What is going on right now, without a line in the log. */
    public function note(string $step): void
    {
        $this->task->forceFill(['step' => mb_substr($step, 0, 120)]);
        $this->save();
    }

    public function log(string $line): void
    {
        $log = $this->task->log ?? [];
        $log[] = now()->format('H:i:s').' '.mb_strimwidth($line, 0, 500, '…');
        $this->task->log = array_slice($log, -self::LOG_LINES);
    }

    /** Called often; written every couple of seconds. */
    public function bytes(int $done): void
    {
        if (microtime(true) - $this->savedAt < self::EVERY) {
            return;
        }

        $this->task->bytes_done = $done;
        // A copy can turn out bigger than the last one.
        if ($this->task->bytes_total !== null && $done > $this->task->bytes_total) {
            $this->task->bytes_total = null;
        }
        $this->save();
    }

    public function callback(): Closure
    {
        return $this->bytes(...);
    }

    /** From here on the task cannot be cancelled: stopping half-way would leave something broken. */
    public function protect(): void
    {
        $this->protected = true;
    }

    private function save(): void
    {
        $this->savedAt = microtime(true);
        $this->task->forceFill(['heartbeat_at' => now()])->save();

        if (! $this->protected && Task::query()->whereKey($this->task->getKey())->whereNotNull('cancel_requested_at')->exists()) {
            throw new Cancelled;
        }
    }
}
