<?php

namespace App\Monitor;

use App\Access\DbUsers;
use App\MariaDb\AccountSync;
use App\MariaDb\EngineException;
use App\MariaDb\Networks;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use App\Models\Database;
use App\Models\DbUser;
use App\Support\Format;
use Illuminate\Support\Carbon;

/**
 * "Why can't it connect?": the same checks MariaDB makes, one after the other, with what to do about
 * the one that fails.
 */
class Doctor
{
    public function __construct(private Server $server, private AccountSync $accounts, private SignIns $signIns) {}

    /**
     * @return array{ok: bool, summary: string, checks: list<array{status: string, title: string, detail: string}>} status: ok, failed, warning
     */
    public function examine(Database $database, string $user, string $address, ?string $password = null): array
    {
        $checks = [];
        $add = function (string $status, string $title, string $detail = '') use (&$checks): void {
            $checks[] = ['status' => $status, 'title' => $title, 'detail' => $detail];
        };
        $local = in_array($address, ['localhost', '127.0.0.1', '::1'], true);

        try {
            $variables = array_column($this->server->rows("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('bind_address', 'port', 'skip_networking', 'max_connections', 'have_ssl')"), 'Value', 'Variable_name');
            $open = (int) $this->server->value('SELECT COUNT(*) FROM information_schema.PROCESSLIST');
        } catch (EngineException $e) {
            $add('failed', 'MariaDB does not answer', $e->getMessage().' On the server: systemctl status mariadb.');

            return self::result($checks);
        }
        $add('ok', 'MariaDB is running');

        if (! $local) {
            $listens = ($variables['skip_networking'] ?? 'OFF') !== 'ON' && ! in_array($variables['bind_address'] ?? '', ['127.0.0.1', 'localhost', '::1'], true);
            $listens
                ? $add('ok', 'It listens on the network', DbUsers::host().', port '.config('mario.engine.public_port', 3306).'. A firewall of the hosting provider can still be in the way: if the application says "timed out" and not "access denied", look there.')
                : $add('failed', 'It only listens on this server', 'Set bind_address = * in the configuration of MariaDB, then restart it.');
        }

        $open >= (int) $variables['max_connections']
            ? $add('failed', 'No connections left on the server', "{$open} of {$variables['max_connections']} are in use. Close some in the Live tab, or raise the limit.")
            : $add('ok', 'There is room for more connections', "{$open} of {$variables['max_connections']} are in use.");

        $account = DbUser::query()->where('name', $user)->first();
        if ($account === null) {
            $similar = DbUser::query()->pluck('name')->first(fn (string $name): bool => strcasecmp($name, $user) === 0 || levenshtein(strtolower($name), strtolower($user)) <= 2);
            $add('failed', "There is no database user called {$user}", $similar !== null ? "Did you mean {$similar}? Capital letters count." : 'Create it in the Access tab.');

            return self::result($checks);
        }
        $account->locked ? $add('failed', "{$user} is locked", 'Unlock it from its page.') : $add('ok', "{$user} exists and is not locked");

        $scope = $this->accounts->scopes($account)[$database->id] ?? null;
        $scope === null
            ? $add('failed', "{$user} has no rights on {$database->name}", 'Give it a scope in the Access tab.')
            : $add('ok', "It can use {$database->name}", $scope->label().($database->over_limit ? '. The database is over its size limit: nobody can add rows to it.' : ''));

        if (! $local) {
            $database->lets($address)
                ? $add('ok', "{$address} is allowed", 'The list of '.$database->name.' covers it.')
                : $add('failed', "{$address} is not in the list of {$database->name}", ($database->access === Database::ACCESS_NONE ? 'The database is open to this server only.' : 'It lists '.$database->networks->pluck('network')->implode(', ').'.').' Add the address in the Access tab.');
        }

        // What MariaDB has, not what it should have.
        $hosts = $this->server->column('SELECT Host FROM mysql.global_priv WHERE User = ?', [$user]);
        $match = $local ? (in_array($address, $hosts, true) ? $address : null) : Networks::match(array_map(strval(...), $hosts), $address);
        if ($match === null && $scope !== null && ($local || $database->lets($address))) {
            $add('failed', 'MariaDB has no account for it', 'It is out of step with the panel. On the server: mario sync.');
        }

        if ($account->require_tls && ! $local) {
            ($variables['have_ssl'] ?? '') === 'YES'
                ? $add('warning', "{$user} has to connect with TLS", 'An application that does not turn TLS on is told "access denied" even with the right password. The Connect tab has the lines to use.')
                : $add('failed', "{$user} has to connect with TLS, and MariaDB has no certificate", 'Set one up on the server with: mario domains set.');
        }

        if (filled($password)) {
            strcasecmp(Sql::passwordHash((string) $password), $account->password_hash) === 0
                ? $add('ok', 'The password is right')
                : $add('failed', 'The password is wrong', (string) $password !== trim((string) $password) ? 'There are spaces around it.' : 'Passwords are shown only once. If nobody has it, make a new one.');
        }

        $this->limits($account, $add);

        $refused = $this->signIns->of($user, $local ? null : $address);
        if ($refused['times'] > 0) {
            $add('warning', 'MariaDB refused it '.Format::many($refused['times'], 'time').' in the last week', 'The last one '.Carbon::parse($refused['last_at'], 'UTC')->diffForHumans().': the application does reach the server, and it is the user, the password, the address or TLS that is wrong.');
        } elseif (! $local) {
            $others = array_filter($this->signIns->byAddress(2, [$user]), fn (array $entry): bool => $entry['address'] !== $address);
            if ($others !== []) {
                $add('warning', "{$user} was refused from another address", implode(', ', array_slice(array_column($others, 'address'), 0, 5)).'. The application may go out with an address that is not the one you think.');
            }
        }

        return self::result($checks);
    }

    /** @param  callable(string, string, string=): void  $add */
    private function limits(DbUser $account, callable $add): void
    {
        $usage = $this->server->rows('SELECT CONCURRENT_CONNECTIONS AS open, TOTAL_CONNECTIONS AS total, DENIED_CONNECTIONS AS denied FROM information_schema.USER_STATISTICS WHERE USER = ?', [$account->name])[0] ?? null;
        $open = (int) $this->server->value('SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER = ?', [$account->name]);

        if ($account->max_connections !== null) {
            $open >= $account->max_connections
                ? $add('failed', "{$account->name} is at its limit of connections", "{$open} of {$account->max_connections} are open. Close the ones that are not needed, or raise the limit on its page.")
                : $add('ok', "{$account->name} is within its limit of connections", "{$open} of {$account->max_connections} are open.");
        }
        if ($account->max_connections_per_hour !== null || $account->max_queries_per_hour !== null) {
            $add('warning', "{$account->name} has limits by the hour", trim(($account->max_connections_per_hour !== null ? Format::many($account->max_connections_per_hour, 'connection').'. ' : '').($account->max_queries_per_hour !== null ? Format::many($account->max_queries_per_hour, 'query', 'queries').'. ' : '')).' Once it reaches them MariaDB answers "has exceeded the … resource" until the hour is over.');
        }
        if ($usage !== null && (int) $usage['total'] > 0) {
            $add('ok', "{$account->name} did connect since MariaDB started", Format::many((int) $usage['total'], 'connection').'.');
        }
    }

    /**
     * @param  list<array{status: string, title: string, detail: string}>  $checks
     * @return array{ok: bool, summary: string, checks: list<array{status: string, title: string, detail: string}>}
     */
    private static function result(array $checks): array
    {
        $failed = array_values(array_filter($checks, fn (array $check): bool => $check['status'] === 'failed'));

        return ['ok' => $failed === [], 'summary' => $failed === [] ? 'MariaDB would let it in.' : $failed[0]['title'].'.', 'checks' => $checks];
    }
}
