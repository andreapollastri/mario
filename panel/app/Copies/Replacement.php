<?php

namespace App\Copies;

use App\MariaDb\Copy\DumpFilter;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Copy\Loader;
use App\MariaDb\Databases;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\Models\Backup;
use App\Models\Database;
use App\Models\User;
use App\Tasks\Progress;
use Throwable;

/**
 * Puts the contents of a dump in the place of what a database holds: for restores and imports. A copy
 * of what was there comes first; if the dump does not load, that copy goes back in.
 */
class Replacement
{
    /** How long what was there is kept, and the file that took its place. */
    public const int SAFETY_DAYS = 7;

    public function __construct(
        private Server $server,
        private Databases $databases,
        private Sessions $sessions,
        private Loader $loader,
        private Backups $backups,
        private BackupStore $store,
    ) {}

    /**
     * @param  list<string>|null  $tables  only these; null: the whole database
     * @param  list<string>  $without  parts of the dump to leave out
     * @return ?Backup the copy of what was there; null when it was empty
     */
    public function run(Database $database, string $path, Progress $progress, ?array $tables = null, array $without = [], ?User $user = null): ?Backup
    {
        $this->sessions->ensure($database);
        $safety = null;

        if ($this->holdsSomething($database->name)) {
            $safety = $this->backups->make($database, Endpoint::server($database->name), [
                'kind' => 'safety', 'keep_days' => self::SAFETY_DAYS, 'note' => 'Made by Mario before replacing the contents', 'user' => $user,
            ], null, $progress);
        }

        try {
            $filter = new DumpFilter($tables, $without);
            $progress->step($tables === null ? 'Loading the copy' : 'Loading '.count($tables).' '.(count($tables) === 1 ? 'table' : 'tables'), (int) filesize($path));

            if ($tables === null) {
                $this->databases->clear($database->name);
            }
            $this->loader->load($path, Endpoint::confined($database), $filter, $progress->callback());

            if ($tables !== null && ($missing = array_diff($tables, array_keys($filter->seen))) !== []) {
                throw new EngineException('The copy does not have: '.implode(', ', $missing).'.');
            }
        } catch (Throwable $e) {
            $this->putBack($database, $safety, $progress);

            throw new ReplacementFailed(rtrim($e->getMessage(), '.').'.'.($safety === null ? ' The database is empty, as it was.' : ' The database is as it was before.'), $e);
        }

        $this->databases->measure($database);

        return $safety;
    }

    private function putBack(Database $database, ?Backup $safety, Progress $progress): void
    {
        // Whatever happens from here on, the old contents come first: nobody can cancel this.
        $progress->protect();
        $this->databases->clear($database->name);

        if ($safety?->path !== null) {
            $progress->step('That did not work: putting back what was there', $safety->size);
            $this->loader->load($this->store->absolute($safety->path), Endpoint::confined($database), null, $progress->callback());
        }
    }

    private function holdsSomething(string $name): bool
    {
        return (int) $this->server->value('SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?) + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?)', [$name, $name]) > 0;
    }
}
