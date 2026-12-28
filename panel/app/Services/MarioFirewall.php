<?php

namespace App\Services;

use App\MariaDb\Networks;
use App\Models\Database;
use App\Models\DatabaseNetwork;
use App\Monitor\MonitorSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The port of MariaDB, open only to the addresses in the lists of the databases (scripts/mario-firewall).
 * Root asks the panel for the lists (`mario:networks`) and writes the rules; the panel only says that
 * something changed.
 */
class MarioFirewall
{
    /** @return array<string, mixed> */
    public function state(): array
    {
        return RootCommand::state((string) config('mario.firewall.state'));
    }

    public function managed(): bool
    {
        return $this->state() !== [];
    }

    public function enabled(): bool
    {
        return ($this->state()['enabled'] ?? false) === true;
    }

    /**
     * Who may reach the port: everybody when one database is open to any address, otherwise the lists of
     * all of them. Addresses that keep trying passwords are banned, unless a list has them.
     *
     * @return array{port: int, open: bool, networks: list<string>, banned: list<string>}
     */
    public function lists(): array
    {
        $listed = Networks::reduce(DatabaseNetwork::query()->whereHas('database', fn ($query) => $query->where('access', Database::ACCESS_LIST))->orderBy('network')->pluck('network')->all());

        return [
            'port' => (int) config('mario.engine.public_port'),
            'open' => Database::query()->where('access', Database::ACCESS_ANY)->exists(),
            'networks' => $listed,
            'banned' => array_values(array_filter($this->offenders(), fn (string $address): bool => array_all($listed, fn (string $network): bool => ! Networks::holds($network, $address)))),
        ];
    }

    /** After a change of the lists. The rules follow within a minute even when this fails. */
    public function sync(): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            RootCommand::run(['firewall', 'sync'], $this->sudo(), null, 30);
        } catch (RuntimeException $e) {
            Log::warning('The firewall could not be synced: '.$e->getMessage());
        }
    }

    public function turn(bool $on): void
    {
        RootCommand::run(['firewall', $on ? 'on' : 'off'], $this->sudo());
    }

    /** @return list<string> addresses with more refused sign-ins since yesterday than what is allowed */
    private function offenders(): array
    {
        $most = MonitorSettings::server()['ban_after'];

        return $most === null ? [] : DB::table('refused_sign_ins')->where('day', '>=', now()->utc()->subDay()->toDateString())
            ->selectRaw('address, SUM(times) AS n')->groupBy('address')->havingRaw('SUM(times) >= ?', [(int) $most])->orderByDesc('n')->limit(500)
            ->pluck('address')->filter(fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP) !== false && ! str_starts_with($address, '127.') && $address !== '::1')->values()->all();
    }

    private function sudo(): bool
    {
        return (bool) config('mario.firewall.sudo', true);
    }
}
