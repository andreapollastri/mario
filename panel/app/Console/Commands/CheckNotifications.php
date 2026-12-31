<?php

namespace App\Console\Commands;

use App\MariaDb\Databases;
use App\MariaDb\Server;
use App\Models\Database;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\MarioUpdates;
use App\Support\Format;
use App\Tasks\Workers;
use Illuminate\Console\Command;
use Throwable;

/**
 * What no request of the panel sees happen: the disk filling up, databases near their size
 * limit, MariaDB not answering, a new version, an update that failed. Every ten minutes (routes/console.php).
 * Each condition is said once, and again only after it was over.
 */
class CheckNotifications extends Command
{
    protected $signature = 'mario:notifications:check';

    protected $description = 'Notify about MariaDB, the disk, size limits and updates.';

    /** The share of the disk, or of a database's limit, that is worth a word. */
    public const float THRESHOLD = 90.0;

    public function handle(MarioUpdates $updates, Server $server, Databases $databases, Workers $workers): int
    {
        foreach (['engine' => fn () => $this->engine($server), 'workers' => fn () => $this->workers($workers), 'disk' => fn () => $this->disk(), 'limits' => fn () => $this->limits($databases), 'updates' => fn () => $this->updates($updates)] as $check => $run) {
            try {
                $run();
            } catch (Throwable $e) {
                $this->warn("{$check}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function disk(): void
    {
        $path = (string) config('mario.engine.data_dir', '/var/lib/mysql');
        $path = @is_dir($path) ? $path : '/';
        $total = (int) (@disk_total_space($path) ?: 0);
        $free = (int) (@disk_free_space($path) ?: 0);
        if ($total <= 0) {
            return;
        }

        $percent = ($total - $free) / $total * 100;
        if ($percent < self::THRESHOLD) {
            Notifier::clear('disk.low');

            return;
        }

        Notifier::once('disk.low', 7 * 86400, new Alert(
            'disk.low',
            sprintf('The disk is %.0f%% full', $percent),
            Format::bytes($free).' free of '.Format::bytes($total).' on '.$path.'. MariaDB stops when it is full.',
            route('dashboard'),
            ['percent' => round($percent, 1), 'free' => $free, 'total' => $total],
        ));
    }

    private function limits(Databases $databases): void
    {
        $databases->measure();

        foreach (Database::query()->whereNotNull('size_limit')->get() as $database) {
            $percent = $database->limitPercent();
            $key = 'database.limit:'.$database->id;
            if ($percent === null || $percent < self::THRESHOLD) {
                Notifier::clear($key);
                Notifier::clear($key.':over');

                continue;
            }

            Notifier::once($database->over_limit ? $key.':over' : $key, 7 * 86400, new Alert(
                'database.limit',
                $database->over_limit ? "{$database->name} is over its size limit" : sprintf('%s is at %.0f%% of its size limit', $database->name, $percent),
                Format::bytes((int) $database->size).' of '.Format::bytes((int) $database->size_limit).($database->over_limit ? '. Its users can read and delete rows, not add any, until it is smaller or the limit is raised.' : '. Over the limit its users can only read and delete rows.'),
                route('databases.settings', $database),
                ['percent' => round($percent, 1), 'size' => $database->size, 'size_limit' => $database->size_limit],
                $database->name,
            ));
        }
    }

    private function engine(Server $server): void
    {
        if ($server->reachable()) {
            Notifier::clear('engine.down');

            return;
        }

        Notifier::once('engine.down', 3600, new Alert('engine.down', 'MariaDB does not answer', 'Applications cannot reach their databases. On the server: systemctl status mariadb.', route('dashboard')));
    }

    /** The scheduler runs without them: it is the one that notices. */
    private function workers(Workers $workers): void
    {
        if (! $workers->missing()) {
            Notifier::clear('worker.down');

            return;
        }

        Notifier::once('worker.down', 86400, new Alert('worker.down', 'Backups and transfers are waiting: no worker is there', 'Nothing in the queue starts until a worker is back. On the server: sudo mario workers restart.', route('workers.show')));
    }

    private function updates(MarioUpdates $updates): void
    {
        if (($version = $updates->available()) !== null) {
            Notifier::once('update.available:'.$version, 90 * 86400, new Alert(
                'update.available',
                "Mario {$version} is available",
                'This server runs '.$updates->version().'.',
                route('updates.show'),
                ['version' => $version, 'current' => $updates->version()],
            ));
        }

        foreach (['mario' => $updates->state(), 'server' => $updates->systemState()] as $what => $state) {
            $finished = (string) ($state['finished_at'] ?? '');
            if ($finished === '' || ! in_array($state['status'] ?? null, ['failed', 'ok'], true)) {
                continue;
            }

            if ($state['status'] === 'failed') {
                Notifier::once("update.failed:{$what}:{$finished}", 90 * 86400, new Alert(
                    'update.failed',
                    $what === 'mario' ? 'The update of Mario failed' : 'The update of the server packages failed',
                    (string) ($state['message'] ?? ''),
                    route('updates.show'),
                    ['finished_at' => $finished],
                ));
            } elseif ($what === 'mario' && filled($state['current'] ?? null) && ($state['previous'] ?? null) !== ($state['current'] ?? null)) {
                Notifier::once("update.installed:{$state['current']}", 90 * 86400, new Alert(
                    'update.installed',
                    'Mario was updated to '.$state['current'],
                    (string) ($state['message'] ?? ''),
                    route('updates.show'),
                    ['version' => (string) $state['current'], 'previous' => (string) ($state['previous'] ?? '')],
                ));
            }
        }
    }
}
