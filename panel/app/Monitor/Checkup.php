<?php

namespace App\Monitor;

use App\Browser\Schema;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\Models\Backup;
use App\Models\Database;
use App\Models\DbUser;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PDO;
use Throwable;

/**
 * A look at a database that does not need its applications to run: its structure, its copies, who
 * can get in. Every night, and when somebody asks.
 */
class Checkup
{
    private const int BIG = 50 * 1024 * 1024;

    /** Statistics of a server that just started say nothing about what is used. */
    private const int OBSERVED_DAYS = 7;

    private const int OLD_PASSWORD_DAYS = 365;

    /** @var list<Finding> */
    private array $findings = [];

    public function __construct(private Server $server, private Sessions $sessions, private Problems $problems) {}

    /** @return int how many problems there are */
    public function run(Database $database): int
    {
        $this->findings = [];
        $schema = new Schema($this->sessions->connect($database, Sessions::READ), $database->name);

        $this->structure($database, $schema);
        $this->indexes($database, $schema);
        $this->secrets($database, $schema);
        $this->copies($database);
        $this->access($database);

        $this->problems->record($database, Problems::CHECKUP, $this->findings, true);
        Cache::forever('mario.checkup.'.$database->id, now()->toIso8601String());

        return count($this->findings);
    }

    public static function lastRun(Database $database): ?string
    {
        return Cache::get('mario.checkup.'.$database->id);
    }

    private function structure(Database $database, Schema $schema): void
    {
        $free = array_column($this->server->rows('SELECT TABLE_NAME, DATA_FREE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND ENGINE = \'InnoDB\'', [$database->name]), 'DATA_FREE', 'TABLE_NAME');
        $old = $keyless = $charsets = [];

        foreach ($schema->tables() as $name => $table) {
            if ($table['kind'] !== 'table') {
                continue;
            }
            if (! array_any($schema->indexes($name), fn (array $index): bool => $index['unique'])) {
                $keyless[] = $name;
            }
            if (in_array($table['engine'], ['MyISAM', 'Aria', 'MEMORY', 'CSV'], true)) {
                $old[$name] = $table['engine'];
            }
            if (preg_match('/^(utf8mb3|latin1|ascii)_/', (string) $table['collation'], $m) === 1) {
                $charsets[$name] = $m[1];
            }
            $waste = (int) ($free[$name] ?? 0);
            if ($waste > self::BIG && $waste > $table['size'] * 0.3) {
                $this->add('fragmented', 'info', $name, Format::bytes($waste).' to take back in '.$name, 'Deleted rows left holes in its file: '.Format::bytes($waste).' next to '.Format::bytes($table['size']).' of data.', 'Rebuild the table when the application is quiet: it can take minutes, and needs room for a second copy.', ['table' => $name, 'fix' => 'ALTER TABLE '.self::id($name).' ENGINE = InnoDB']);
            }
            $this->counter($database, $name, $schema);
        }

        if ($keyless !== []) {
            $this->add('no-primary-key', 'warning', 'all', count($keyless) === 1 ? "{$keyless[0]} has no primary key" : count($keyless).' tables have no primary key', 'Without a key nothing tells two rows apart: they cannot be edited one by one in the panel, and InnoDB looks after them worse. '.self::names($keyless).'.', 'Add a column id with AUTO_INCREMENT, or make the columns that are already unique the primary key.', ['tables' => $keyless, 'fix' => implode(";\n", array_map(fn (string $name): string => 'ALTER TABLE '.self::id($name).' ADD COLUMN `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST', array_slice($keyless, 0, 50)))]);
        }
        if ($old !== []) {
            $names = array_map(strval(...), array_keys($old));
            $this->add('old-engine', 'warning', 'all', count($old) === 1 ? "{$names[0]} uses {$old[$names[0]]}" : count($old).' tables do not use InnoDB', 'These tables have no transactions and lock whole at each write, and copies of a busy database are not consistent for them. '.self::names($names).'.', 'Convert them to InnoDB.', ['tables' => $names, 'fix' => implode(";\n", array_map(fn (string $name): string => 'ALTER TABLE '.self::id($name).' ENGINE = InnoDB', array_slice($names, 0, 50)))]);
        }
        if ($charsets !== []) {
            $names = array_map(strval(...), array_keys($charsets));
            $this->add('old-charset', 'info', 'all', count($names) === 1 ? "{$names[0]} cannot hold every character" : count($names).' tables cannot hold every character', implode(' and ', array_unique(array_values($charsets))).' has no room for emoji and some alphabets: saving them fails, or cuts the text. '.self::names($names).'.', 'Convert to utf8mb4. Tables that refer to each other by text columns have to be converted together.', ['tables' => $names, 'fix' => implode(";\n", array_map(fn (string $name): string => 'ALTER TABLE '.self::id($name).' CONVERT TO CHARACTER SET utf8mb4', array_slice($names, 0, 50)))]);
        }

        $this->looseKeys($schema);
    }

    /** customer_id next to customers.id, of another type: joins cannot use the index. */
    private function looseKeys(Schema $schema): void
    {
        $keys = [];
        foreach ($schema->tables() as $table => $about) {
            $id = $about['kind'] === 'table' ? $schema->columns($table)['id'] ?? null : null;
            if ($id !== null && $id['primary']) {
                $keys[$table] = self::plainType($id['type']);
            }
        }
        foreach ($keys as $table => $type) {
            $name = Str::singular($table).'_id';
            foreach (array_keys($keys) as $other) {
                $column = $schema->columns($other)[$name] ?? null;
                if ($column !== null && self::plainType($column['type']) !== $type && self::family($column['type']) !== self::family($type)) {
                    $this->add('many-types', 'warning', "{$other}.{$name}", "{$other}.{$name} and {$table}.id have different types", "One is {$column['type']}, the other {$type}: to join them MariaDB converts every value, and cannot use the index.", "Give {$other}.{$name} the type of the key it points to.", ['table' => $other, 'fix' => 'ALTER TABLE '.self::id($other).' MODIFY '.self::id($name).' '.$type.($column['nullable'] ? ' NULL' : ' NOT NULL')]);
                }
            }
        }
    }

    /** An AUTO_INCREMENT close to the largest number its type can hold: then every INSERT fails. */
    private function counter(Database $database, string $table, Schema $schema): void
    {
        $column = array_find($schema->columns($table), fn (array $column): bool => $column['auto']);
        if ($column === null) {
            return;
        }
        $bits = ['tinyint' => 8, 'smallint' => 16, 'mediumint' => 24, 'int' => 32][strtok(strtolower($column['type']), '( ')] ?? null;
        if ($bits === null) {
            return;
        }
        $largest = 2 ** (str_contains(strtolower($column['type']), 'unsigned') ? $bits : $bits - 1) - 1;
        $next = (int) $this->server->value('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$database->name, $table]);
        $percent = $next / $largest * 100;

        if ($percent >= 70) {
            $this->add('full-counter', $percent >= 90 ? 'error' : 'warning', $table, "{$table} is running out of numbers", "{$table}.{$column['name']} is at ".number_format($next).' of '.number_format($largest).' ('.round($percent).'%). At the end every INSERT fails.', 'Make the column a BIGINT, together with the columns of other tables that point to it.', ['table' => $table, 'fix' => 'ALTER TABLE '.self::id($table).' MODIFY '.self::id($column['name']).' BIGINT UNSIGNED NOT NULL AUTO_INCREMENT']);
        }
    }

    private function indexes(Database $database, Schema $schema): void
    {
        $observed = (int) ($this->server->rows("SHOW GLOBAL STATUS LIKE 'Uptime'")[0]['Value'] ?? 0) >= self::OBSERVED_DAYS * 86400;
        $used = [];
        foreach ($this->server->rows('SELECT TABLE_NAME, INDEX_NAME FROM information_schema.INDEX_STATISTICS WHERE TABLE_SCHEMA = ?', [$database->name]) as $row) {
            $used[$row['TABLE_NAME']][$row['INDEX_NAME']] = true;
        }
        $read = array_column($this->server->rows('SELECT TABLE_NAME, ROWS_READ FROM information_schema.TABLE_STATISTICS WHERE TABLE_SCHEMA = ?', [$database->name]), 'ROWS_READ', 'TABLE_NAME');
        $guards = [];
        foreach ($schema->foreignKeys() as $key) {
            $guards[$key['table']][] = $key['columns'];
        }

        foreach ($schema->tables() as $name => $table) {
            if ($table['kind'] !== 'table') {
                continue;
            }
            $indexes = $schema->indexes($name);
            foreach ($indexes as $index) {
                if ($index['name'] === 'PRIMARY' || $index['type'] !== 'BTREE') {
                    continue;
                }
                $longer = array_find($indexes, fn (array $other): bool => $other['name'] !== $index['name'] && $other['type'] === 'BTREE'
                    && array_slice($other['parts'], 0, count($index['parts'])) === $index['parts']
                    // Of two equal ones, one stays; and a unique one is a rule, not only an index.
                    && (count($other['parts']) > count($index['parts']) || $other['unique'] && ! $index['unique'] || $other['unique'] === $index['unique'] && $other['name'] < $index['name'])
                    && (! $index['unique'] || $other['unique'] && count($other['parts']) === count($index['parts'])));

                if ($longer !== null) {
                    $this->add('duplicate-index', 'info', "{$name}.{$index['name']}", "{$name}: {$index['name']} repeats {$longer['name']}", '('.implode(', ', $index['parts']).') is the beginning of ('.implode(', ', $longer['parts']).'), which serves the same queries. Each index costs time at every write, and memory.', 'Drop the shorter one.', ['table' => $name, 'fix' => 'ALTER TABLE '.self::id($name).' DROP INDEX '.self::id($index['name'])]);

                    continue;
                }

                $guard = array_any($guards[$name] ?? [], fn (array $columns): bool => array_slice($index['columns'], 0, count($columns)) === $columns);
                if ($observed && ! $index['unique'] && ! $guard && $table['size'] > self::BIG && (int) ($read[$name] ?? 0) > 0 && ! isset($used[$name][$index['name']])) {
                    $this->add('unused-index', 'info', "{$name}.{$index['name']}", "{$name}: nobody uses the index {$index['name']}", 'No query has used it since MariaDB started, more than '.self::OBSERVED_DAYS.' days ago.', 'Hide it from the optimizer first, and drop it when nothing gets slower. Reports that run once a month may still need it.', ['table' => $name, 'fix' => 'ALTER TABLE '.self::id($name).' ALTER INDEX '.self::id($index['name']).' IGNORED']);
                }
            }
        }
    }

    /** Columns called password whose content is not a hash. Only a few rows are looked at, and none is kept. */
    private function secrets(Database $database, Schema $schema): void
    {
        foreach ($schema->tables() as $name => $table) {
            if ($table['kind'] !== 'table' || ($table['rows'] ?? 0) === 0) {
                continue;
            }
            foreach ($schema->columns($name) as $column) {
                if (preg_match('/^(?:user_|admin_|customer_|encrypted_|hashed_)?(?:password|passwd|pwd|pass)(?:_hash)?$/i', $column['name']) !== 1 || $column['category'] !== 'text' && ! preg_match('/char|text/i', $column['type'])) {
                    continue;
                }
                try {
                    $values = $this->sessions->open($database, Sessions::READ, true, ['max_statement_time' => '5'])->query('SELECT '.self::id($column['name']).' AS v FROM '.self::id($name).' WHERE '.self::id($column['name'])." <> '' LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
                } catch (Throwable) {
                    continue;
                }
                if (count($values) === 0) {
                    continue;
                }
                $clear = count(array_filter($values, fn (mixed $value): bool => ! Threats::hashed((string) $value)));
                $weak = count(array_filter($values, fn (mixed $value): bool => preg_match('/^(?:[0-9a-f]{32}|[0-9a-f]{40})$/i', (string) $value) === 1));

                if ($clear > count($values) / 2) {
                    $this->add('clear-secrets', 'error', "{$name}.{$column['name']}", "{$name}.{$column['name']} holds passwords in clear", "{$clear} of the ".count($values).' values looked at are not hashes. Whoever reads the table, or a copy of it, has them all.', 'Change the application to store password_hash() (Hash::make() in Laravel), replace what is there now, and tell the people concerned.', ['table' => $name]);
                } elseif ($weak > count($values) / 2) {
                    $this->add('weak-hash', 'warning', "{$name}.{$column['name']}", "{$name}.{$column['name']} holds MD5 or SHA-1 hashes", 'They are made to be quick: billions a second can be tried on one computer.', 'Move to password_hash(): at the next sign-in of each person, check the old hash and store the new one.', ['table' => $name]);
                }
            }
        }
    }

    private function copies(Database $database): void
    {
        if ($database->isMirror() || $database->tables_count === 0) {
            return;
        }
        $last = Backup::query()->where('database_id', $database->id)->where('kind', '!=', 'upload')->where('anonymized', false)->latest('id')->first();

        if ($last === null || $last->created_at?->lt(now()->subDays(8))) {
            $this->add('no-backup', 'error', 'copies', $last === null ? 'There is no copy of this database' : 'The last copy is from '.$last->created_at?->diffForHumans(), 'If the disk breaks, or somebody deletes the wrong table, there is nothing to go back to.', 'Turn on a schedule in the Backups tab.');

            return;
        }
        if (Backup::query()->where('database_id', $database->id)->whereNotNull('remote_path')->where('created_at', '>=', now()->subDays(8))->doesntExist()) {
            $this->add('only-here', 'warning', 'copies', 'Its copies are only on this server', 'A copy on the same disk helps with mistakes, not with a disk that breaks or a server that is lost.', 'Add an S3 or SFTP destination, and choose it in the schedule of the Backups tab.');
        }
        if (Backup::query()->where('database_id', $database->id)->whereNotNull('verified_at')->whereNull('verify_error')->where('created_at', '>=', now()->subDays(30))->doesntExist()) {
            $this->add('never-proven', 'info', 'copies', 'No copy was tried in the last month', 'A copy that was never restored is a hope. Mario can restore each one aside, count its rows and throw it away.', 'Turn on the restore test in the schedule of the Backups tab.');
        }
    }

    private function access(Database $database): void
    {
        if ($database->access === Database::ACCESS_ANY) {
            $this->add('open-to-all', 'warning', 'access', 'It accepts connections from any address', 'Only the passwords of its users stand between it and everybody else: robots try them all day long.', 'List the addresses of the applications in the Access tab.');
        }
        foreach ($database->access === Database::ACCESS_LIST ? $database->networks->pluck('network') : [] as $network) {
            [$address, $prefix] = explode('/', $network.'/') + [1 => ''];
            $wide = str_contains($address, ':') ? 32 : 16;
            if ($prefix !== '' && (int) $prefix < $wide && ! self::isPrivate($address)) {
                $this->add('wide-network', 'warning', $network, "{$network} is a very wide network", 'It covers '.(str_contains($address, ':') ? 'the customers of whole providers' : number_format(2 ** (32 - (int) $prefix)).' addresses').', not only the ones of your applications.', 'Replace it with the addresses that are needed.', ['network' => $network]);
            }
        }

        $outside = $database->access !== Database::ACCESS_NONE;
        foreach (DbUser::query()->where('locked', false)->where(fn ($query) => $query->whereNotNull('all_scope')->orWhereHas('grants', fn ($query) => $query->where('database_id', $database->id)))->get() as $user) {
            $guess = Passwords::guess($user->password_hash, [$user->name, $database->name]);
            if ($guess !== null) {
                $this->add('weak-password', 'error', $user->name, "The password of {$user->name} is easy to guess", 'It is among the first ones anybody would try.', 'Give it a new one from its page: Mario makes strong ones.', ['user' => $user->name]);
            }
            if ($outside && ! $user->require_tls) {
                $this->add('no-tls', 'warning', $user->name, "{$user->name} can connect without TLS", 'Without it, everything between the application and MariaDB travels in clear.', 'Turn on "TLS only" on its page, after the application is set to use it.', ['user' => $user->name]);
            }
            if ($user->password_changed_at?->lt(now()->subDays(self::OLD_PASSWORD_DAYS))) {
                $this->add('old-password', 'info', $user->name, "The password of {$user->name} is more than a year old", 'Changed '.$user->password_changed_at->diffForHumans().'. By now it is in old configurations, notes and copies.', 'Make a new one from its page, and put it in the application.', ['user' => $user->name]);
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    private function add(string $kind, string $level, string $subject, string $title, string $detail, string $advice, array $data = []): void
    {
        $this->findings[] = new Finding($kind, $level, $subject, $title, $detail, $advice, $data);
    }

    /** @param  list<string>  $names */
    private static function names(array $names): string
    {
        return implode(', ', array_slice($names, 0, 8)).(count($names) > 8 ? ' and '.(count($names) - 8).' more' : '');
    }

    private static function id(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    private static function isPrivate(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** "int(10) unsigned" and "int unsigned" are the same. */
    private static function plainType(string $type): string
    {
        return strtoupper((string) preg_replace('/^(\w*int)\(\d+\)/i', '$1', $type));
    }

    private static function family(string $type): string
    {
        return preg_match('/int/i', $type) === 1 ? 'int' : strtolower((string) preg_replace('/\W.*/', '', $type));
    }
}
