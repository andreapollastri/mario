<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Format
{
    /**
     * 1536 → "1.50 KB" (binary units).
     */
    public static function bytes(int|float $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $i);

        return ($i === 0 ? (string) (int) $value : number_format($value, 2)).' '.$units[$i];
    }

    /** +1.50 KB, −20.00 MB: how much a size changed; null when there is nothing to compare. */
    public static function growth(?int $bytes): string
    {
        return match (true) {
            $bytes === null, $bytes === 0 => 'no change',
            default => ($bytes > 0 ? '+' : '−').self::bytes(abs($bytes)),
        };
    }

    /** 1 row, 2 rows, 4,200 tables. */
    public static function many(int $number, string $thing, ?string $things = null): string
    {
        return number_format($number).' '.($number === 1 ? $thing : $things ?? $thing.'s');
    }

    /** 0.3%, 42%; what is less than 0.1% but not nothing says so. */
    public static function percent(float $percent): string
    {
        return match (true) {
            $percent > 0 && $percent < 0.1 => 'less than 0.1%',
            $percent < 10 => rtrim(rtrim(number_format($percent, 1), '0'), '.').'%',
            default => number_format($percent).'%',
        };
    }

    /** 950, 12.3K, 4.1M: about how many. */
    public static function count(int $number): string
    {
        return match (true) {
            $number >= 1_000_000_000 => round($number / 1_000_000_000, 1).'B',
            $number >= 1_000_000 => round($number / 1_000_000, 1).'M',
            $number >= 10_000 => round($number / 1_000, 1).'K',
            default => number_format($number),
        };
    }

    /**
     * 3725 → "1h 2m"; 95 → "1m 35s"; 12 → "12s"; 200000 → "2d 7h".
     */
    public static function duration(int|float $seconds): string
    {
        $seconds = max(0, (int) round($seconds));

        if ($seconds >= 86400) {
            return intdiv($seconds, 86400).'d '.intdiv($seconds % 86400, 3600).'h';
        }

        if ($seconds >= 3600) {
            return intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m';
        }

        if ($seconds >= 60) {
            return intdiv($seconds, 60).'m '.($seconds % 60).'s';
        }

        return $seconds.'s';
    }

    /**
     * "10 GB" / "512MiB" / "1048576" → bytes, in binary units like bytes(); null when it is not a size.
     */
    public static function parseBytes(string $value): ?int
    {
        if (! preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*([KMGTP]?)(?:i?B)?\s*$/i', $value, $m)) {
            return null;
        }

        $power = (int) strpos(' KMGTP', strtoupper($m[2]) ?: ' ');

        return (int) round((float) str_replace(',', '.', $m[1]) * (1024 ** $power));
    }

    /**
     * ISO-8601 / "Y-m-d" → "Oct 7, 2026 14:05" in the app timezone; "—" when empty or unparsable.
     */
    public static function date(?string $value, bool $withTime = true): string
    {
        if (! $value) {
            return '—';
        }

        try {
            $date = Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return $value;
        }

        return $date->format($withTime ? 'M j, Y H:i' : 'M j, Y');
    }

    /** A time of a query: "0.4 ms", "12 ms", "3.2 s", "4 min 10 s". */
    public static function ms(int|float $ms): string
    {
        return match (true) {
            $ms >= 60_000 => intdiv((int) $ms, 60_000).' min '.round(fmod($ms, 60_000) / 1000).' s',
            $ms >= 1000 => round($ms / 1000, $ms >= 10_000 ? 0 : 1).' s',
            $ms >= 10 => round($ms).' ms',
            default => round($ms, 1).' ms',
        };
    }
}
