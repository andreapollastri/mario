<?php

namespace App\Console\Commands;

use App\Services\MarioFirewall;
use Illuminate\Console\Command;

class ListNetworks extends Command
{
    protected $signature = 'mario:networks {--json : For the firewall}';

    protected $description = 'The addresses that may reach the port of MariaDB, from the lists of the databases.';

    public function handle(MarioFirewall $firewall): int
    {
        $lists = $firewall->lists();
        if ($this->option('json')) {
            $this->line(json_encode($lists, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->line($lists['open'] ? 'A database is open to any address.' : ($lists['networks'] === [] ? 'No address: only this server.' : implode("\n", $lists['networks'])));
        $lists['banned'] === [] || $this->line("Blocked:\n".implode("\n", $lists['banned']));

        return self::SUCCESS;
    }
}
