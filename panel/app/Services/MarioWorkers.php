<?php

namespace App\Services;

/**
 * The processes that do what takes time, as Supervisor runs them on this server: how many there are
 * and starting them again are up to `mario workers` (scripts/mario-workers), as root. What they are
 * doing is in the panel's own database: App\Tasks\Workers.
 */
class MarioWorkers
{
    public const int MOST = 8;

    /** How many tasks run at the same time. The new workers start at once, the ones too many finish theirs. */
    public function set(int $number): void
    {
        RootCommand::run(['workers', 'configure'], $this->sudo(), json_encode(['workers' => $number], JSON_THROW_ON_ERROR));
    }

    /** Each one finishes its task first; the ones that were not there start. */
    public function restart(): void
    {
        RootCommand::run(['workers', 'restart'], $this->sudo());
    }

    private function sudo(): bool
    {
        return (bool) config('services.mario.workers.sudo', true);
    }
}
