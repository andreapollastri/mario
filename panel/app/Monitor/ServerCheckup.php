<?php

namespace App\Monitor;

use App\Access\DbUsers;
use App\MariaDb\Server;
use App\Models\DbUser;
use App\Models\RetiredAccount;
use App\Services\MarioTuning;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;

/**
 * What concerns the server and not one of its databases: accounts, encryption, the way in.
 */
class ServerCheckup
{
    private const int UNUSED_DAYS = 90;

    /** @var list<Finding> */
    private array $findings = [];

    public function __construct(private Server $server, private Problems $problems, private MarioTuning $tuning) {}

    public function run(): int
    {
        $this->findings = [];
        $this->strangers();
        $this->users();
        $this->encryption();
        $this->ssh();

        $this->problems->record(null, Problems::SECURITY, $this->findings, true);
        Cache::forever('mario.checkup.server', now()->toIso8601String());

        return count($this->findings);
    }

    public static function lastRun(): ?string
    {
        return Cache::get('mario.checkup.server');
    }

    /** Remember who signed in, before a restart of MariaDB forgets it. */
    public function rememberUse(): void
    {
        foreach ($this->server->rows('SELECT USER FROM information_schema.USER_STATISTICS WHERE TOTAL_CONNECTIONS > 0') as $row) {
            Cache::put('mario.used.'.sha1((string) $row['USER']), true, now()->addDays(self::UNUSED_DAYS));
        }
        // Until this is as old as what is asked, nobody can be said not to use the server.
        Cache::add('mario.used-since', now()->toIso8601String(), now()->addYears(5));
    }

    /** Accounts that Mario did not make and that can come in from outside, or can do anything. */
    private function strangers(): void
    {
        $known = DbUser::query()->pluck('name')->flip();
        $retired = RetiredAccount::query()->get()->map(fn (RetiredAccount $account): string => $account->user.'@'.$account->host)->flip();

        foreach ($this->server->rows('SELECT User, Host, Priv FROM mysql.global_priv') as $row) {
            [$user, $host] = [(string) $row['User'], (string) $row['Host']];
            $priv = (array) json_decode((string) $row['Priv'], true);
            $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            if (isset($known[$user]) || isset($retired["{$user}@{$host}"]) || Activity::isMario($user) || $user === 'mariadb.sys' || ($priv['is_role'] ?? false) || ($priv['account_locked'] ?? false)) {
                continue;
            }

            if ($user === '' || $user === 'PUBLIC') {
                if ($user === '') {
                    $this->add('foreign-account', 'error', "@{$host}", 'MariaDB lets anybody in without a name', "There is an anonymous account for {$host}.", 'Drop it.', ['fix' => "DROP USER ''@'{$host}'"]);
                }

                continue;
            }

            $global = ($priv['access'] ?? 0) > 0;
            if (! $local) {
                $this->add('foreign-account', $global ? 'error' : 'warning', "{$user}@{$host}", "{$user} was not made by Mario, and comes in from outside", "The account '{$user}'@'{$host}' exists only in MariaDB: the lists of addresses of the panel do not apply to it.".($global ? ' It has rights on the whole server.' : ''), 'If nothing uses it, drop it. If something does, make a user in the panel and move the application to it.', ['fix' => "DROP USER '{$user}'@'{$host}'"]);
            } elseif ($user !== 'root' && $user !== 'mysql' && $global && ($priv['plugin'] ?? '') !== 'unix_socket' && ($priv['authentication_string'] ?? '') === '') {
                $this->add('foreign-account', 'error', "{$user}@{$host}", "{$user} has no password", "Anybody on this server can sign in as '{$user}'@'{$host}', with rights on every database.", 'Drop it, or give it a password.', ['fix' => "DROP USER '{$user}'@'{$host}'"]);
            }
        }
    }

    private function users(): void
    {
        $since = Cache::get('mario.used-since');
        $long = $since !== null && now()->parse($since)->lt(now()->subDays(self::UNUSED_DAYS));

        foreach (DbUser::query()->where('locked', false)->withCount('grants')->get() as $user) {
            if ($user->all_scope === 'full') {
                $this->add('too-many-rights', 'info', $user->name, "{$user->name} can do anything in every database", 'Also in the ones made after it. A flaw in the application that uses it opens all of them.', 'Give it only the databases it needs, on its page.', ['user' => $user->name]);
            }
            if ($long && $user->created_at?->lt(now()->subDays(self::UNUSED_DAYS)) && ! Cache::has('mario.used.'.sha1($user->name))) {
                $this->add('unused-user', 'info', $user->name, "Nobody has used {$user->name} for ".self::UNUSED_DAYS.' days', 'A user nobody uses is a door nobody watches.', 'Lock it, and delete it when nobody complains.', ['user' => $user->name]);
            }
        }
    }

    private function encryption(): void
    {
        $status = $this->server->rows("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('have_ssl', 'ssl_cert')");
        $variables = array_column($status, 'Value', 'Variable_name');
        if (($variables['have_ssl'] ?? '') !== 'YES') {
            $this->add('no-certificate', 'warning', 'tls', 'MariaDB has no TLS certificate', 'Applications on other servers talk to it in clear.', 'On the server: mario domains set --database db.example.com. It gets a certificate and renews it.');

            return;
        }

        $ends = (string) ($this->server->rows("SHOW SESSION STATUS LIKE 'Ssl_server_not_after'")[0]['Value'] ?? '');
        $file = (string) ($variables['ssl_cert'] ?? '');
        $certificate = $ends === '' && $file !== '' && is_readable($file) ? openssl_x509_parse((string) file_get_contents($file)) : false;
        $until = $ends !== '' ? strtotime($ends) : ($certificate !== false ? $certificate['validTo_time_t'] : false);
        if ($until !== false && $until < now()->addDays(10)->timestamp) {
            $days = (int) floor(($until - now()->timestamp) / 86400);
            $this->add('no-certificate', 'error', 'tls', $days < 0 ? 'The TLS certificate of MariaDB has ended' : 'The TLS certificate of MariaDB ends in '.Format::many($days, 'day'), 'Applications that check it stop connecting to '.DbUsers::host().'.', 'On the server: mario domains status says why it was not renewed.');
        }
    }

    /** Whoever comes in by SSH as root has every database. Mario says so, and does not touch it: a mistake there leaves everybody out. */
    private function ssh(): void
    {
        $ssh = $this->tuning->state()['ssh'] ?? null;
        if ($ssh['passwords'] ?? false) {
            $this->add('ssh-passwords', $ssh['root'] ? 'warning' : 'info', 'ssh', $ssh['root'] ? 'SSH lets root in with a password' : 'SSH accepts passwords', 'Programs try passwords on port 22 of every server, all day. Whoever guesses one here has the databases, the copies and the panel.', 'Check first that you come in with a key, from a second window. Then, on the server: echo "PasswordAuthentication no" | sudo tee /etc/ssh/sshd_config.d/00-keys-only.conf && sudo systemctl reload ssh');
        }
    }

    /** @param  array<string, mixed>  $data */
    private function add(string $kind, string $level, string $subject, string $title, string $detail, string $advice, array $data = []): void
    {
        $this->findings[] = new Finding($kind, $level, $subject, $title, $detail, $advice, $data);
    }
}
