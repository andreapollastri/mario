<?php

namespace App\Monitor;

use App\MariaDb\Server;
use App\Models\PanelSetting;
use Illuminate\Support\Arr;

/**
 * Limits of the whole server that MariaDB can change while it runs. The panel keeps the ones that were
 * chosen, and gives them back to MariaDB after a restart.
 */
class ServerLimits
{
    /** variable => [label, what it does, least, most, unit] */
    public const array VARIABLES = [
        'max_connections' => ['Connections at the same time', 'For all databases together. Each one needs memory: many are a sign of an application that does not close them.', 10, 10000, ''],
        'max_user_connections' => ['Connections of one user', 'For users without a limit of their own, so that one application cannot take them all. 0: no limit.', 0, 10000, ''],
        'wait_timeout' => ['Close idle connections after', 'Seconds without a word. Applications that keep connections open have to be able to open them again.', 30, 86400, 'seconds'],
        'innodb_lock_wait_timeout' => ['Wait for a locked row', 'Seconds, then the statement fails with "Lock wait timeout exceeded".', 1, 3600, 'seconds'],
        'max_allowed_packet' => ['Largest statement', 'Megabytes. It is also the largest file a column can receive in one go.', 1, 1024, 'MB'],
    ];

    public function __construct(private Server $server) {}

    /** @return array<string, array{label: string, help: string, min: int, max: int, unit: string, value: int, chosen: ?int}> */
    public function all(): array
    {
        $chosen = PanelSetting::read('limits');
        $now = $this->current();

        return Arr::map(self::VARIABLES, fn (array $about, string $name): array => ['label' => $about[0], 'help' => $about[1], 'min' => $about[2], 'max' => $about[3], 'unit' => $about[4], 'value' => $now[$name] ?? 0, 'chosen' => isset($chosen[$name]) ? (int) $chosen[$name] : null]);
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return Arr::map(self::VARIABLES, fn (array $about): array => ['nullable', 'integer', 'min:'.$about[2], 'max:'.$about[3]]);
    }

    /** @param  array<string, mixed>  $limits  empty: back to what the server was set up with */
    public function choose(array $limits): void
    {
        $before = PanelSetting::read('limits');
        $chosen = array_map(intval(...), array_filter(array_intersect_key($limits, self::VARIABLES), filled(...)));
        $missing = array_diff_key($before, $chosen, array_diff_key($before, $limits));
        // The ones that were not sent stay as they are.
        PanelSetting::write('limits', $chosen + array_diff_key($before, $limits));

        foreach (array_keys($missing) as $name) {
            $this->server->run("SET GLOBAL {$name} = DEFAULT");
        }
        $this->apply();
    }

    public function apply(): void
    {
        $now = $this->current();
        foreach (PanelSetting::read('limits') as $name => $value) {
            if (isset(self::VARIABLES[$name]) && $now[$name] !== (int) $value) {
                $this->server->run("SET GLOBAL {$name} = ".(int) $value * (self::VARIABLES[$name][4] === 'MB' ? 1024 * 1024 : 1));
            }
        }
    }

    /** @return array<string, int> */
    private function current(): array
    {
        $values = array_column($this->server->rows("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('".implode("','", array_keys(self::VARIABLES))."')"), 'Value', 'Variable_name');

        return Arr::map(self::VARIABLES, fn (array $about, string $name): int => intdiv((int) ($values[$name] ?? 0), $about[4] === 'MB' ? 1024 * 1024 : 1));
    }
}
