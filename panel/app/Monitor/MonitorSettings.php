<?php

namespace App\Monitor;

use App\Models\Database;
use App\Models\PanelSetting;
use Illuminate\Support\Arr;

/**
 * What is worth a word, for the server and for each database. An empty threshold is never told.
 */
final class MonitorSettings
{
    /** key => [label, unit, default, least, most] */
    public const array SERVER = [
        'slow_seconds' => ['A query is slow after', 'seconds', 1, 0.01, 60],
        'connections_percent' => ['Connections in use', '% of the limit', 80, 1, 100],
        'cpu_percent' => ['Processor busy for ten minutes', '%', 90, 1, 100],
        'memory_percent' => ['Memory in use', '%', 95, 1, 100],
        'swap_percent' => ['Swap in use', '%', 75, 1, 100],
        'refused_per_hour' => ['Sign-ins refused in an hour', '', 50, 1, 1000000],
        // Not a word but an act, and only with the firewall on (MarioFirewall).
        'ban_after' => ['Block an address after', 'refused sign-ins', 100, 5, 1000000],
    ];

    /** key => [label, unit, default] */
    public const array DATABASE = [
        'slow_per_hour' => ['Slow queries in an hour', '', 30],
        'query_seconds' => ['A query runs for more than', 'seconds', 300],
        'lock_seconds' => ['A query waits for a lock for more than', 'seconds', 30],
        'connections' => ['Connections to it at the same time', '', null],
    ];

    /** @return array<string, float|null> */
    public static function server(): array
    {
        $saved = PanelSetting::read('monitor');

        return Arr::map(self::SERVER, fn (array $about, string $key): ?float => array_key_exists($key, $saved) ? ($saved[$key] === null ? null : (float) $saved[$key]) : (float) $about[2]);
    }

    /** @return array<string, int|null> */
    public static function of(Database $database): array
    {
        return Arr::map(self::DATABASE, fn (array $about, string $key): ?int => array_key_exists($key, $database->alerts ?? []) ? ($database->alerts[$key] === null ? null : (int) $database->alerts[$key]) : $about[2]);
    }

    /** @return array<string, list<mixed>> */
    public static function serverRules(): array
    {
        return ['slow_seconds' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:60']] + Arr::map(self::SERVER, fn (array $about): array => ['nullable', 'numeric', 'min:'.$about[3], 'max:'.$about[4]]);
    }

    /** @param  array<string, mixed>  $input  the ones that were not sent stay as they are */
    public static function save(array $input): void
    {
        PanelSetting::write('monitor', array_map(fn (mixed $value): ?float => filled($value) ? (float) $value : null, array_intersect_key($input, self::SERVER)) + PanelSetting::read('monitor'));
    }

    /** @return array<string, list<mixed>> */
    public static function databaseRules(): array
    {
        return [
            'alerts' => ['nullable', 'array:'.implode(',', array_keys(self::DATABASE))],
            'alerts.*' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'max_query_seconds' => ['nullable', 'integer', 'min:5', 'max:86400'],
            'max_idle_transaction_seconds' => ['nullable', 'integer', 'min:5', 'max:86400'],
            'record_every_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ];
    }
}
