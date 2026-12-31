<?php

namespace App\Console\Commands;

use App\Support\Format;
use App\Tasks\Workers;
use Illuminate\Console\Command;

/**
 * One line for `mario status`, or JSON for scripts.
 */
class ShowWorkers extends Command
{
    protected $signature = 'mario:workers {--json : The state, for scripts}';

    protected $description = 'Whether the workers of the queue are there, and what they are doing.';

    public function handle(Workers $workers): int
    {
        $state = $workers->state();

        $this->line(match (true) {
            (bool) $this->option('json') => (string) json_encode($state),
            ! $state['working'] => 'none is running, '.Format::many($state['waiting'], 'task').' waiting',
            default => Format::many($state['workers'], 'worker').', '.$state['running'].' busy, '.Format::many($state['waiting'], 'task').' waiting',
        });

        return $state['working'] ? self::SUCCESS : self::FAILURE;
    }
}
