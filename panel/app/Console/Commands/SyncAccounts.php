<?php

namespace App\Console\Commands;

use App\MariaDb\AccountSync;
use App\MariaDb\Sessions;
use App\Models\Database;
use Illuminate\Console\Command;

class SyncAccounts extends Command
{
    protected $signature = 'mario:sync';

    protected $description = 'Make the accounts and the rights on MariaDB what the panel says (after restoring the panel, or changes made by hand).';

    public function handle(AccountSync $accounts, Sessions $sessions): int
    {
        Database::query()->each(fn (Database $database) => $sessions->ensure($database));
        $accounts->syncAll();
        $this->info('Accounts and rights are in step.');

        return self::SUCCESS;
    }
}
