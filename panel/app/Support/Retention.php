<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * How long a copy stays: hours inside, a number and a unit for people. A copy an hour is kept for
 * some hours, one a week for some months: days alone would make them do the sums.
 */
final class Retention
{
    /** A month is 30 days: a copy is kept for a time, not until a date. */
    public const array UNITS = ['hours' => 1, 'days' => 24, 'weeks' => 168, 'months' => 720];

    public const int MAX_DAYS = 3650;

    public const int MAX_HOURS = self::MAX_DAYS * 24;

    /**
     * As a person would say it: a day of hourly copies is 24 hours, 28 days of weekly ones are 4 weeks.
     *
     * @return array{0: int, 1: string}
     */
    public static function split(int $hours, string $every = 'daily'): array
    {
        if ($hours % 24 !== 0 || ($every === 'hourly' && $hours <= 48)) {
            return [$hours, 'hours'];
        }
        $days = intdiv($hours, 24);

        return match (true) {
            $days >= 60 && $days % 30 === 0 => [intdiv($days, 30), 'months'],
            $every === 'weekly' && $days % 7 === 0 => [intdiv($days, 7), 'weeks'],
            default => [$days, 'days'],
        };
    }

    /** "24 hours", "1 day", "2 months". */
    public static function words(int $hours, string $every = 'daily'): string
    {
        [$number, $unit] = self::split($hours, $every);

        return Format::many($number, rtrim($unit, 's'), $unit);
    }

    /** Null when they do not make a time. */
    public static function hours(mixed $number, mixed $unit): ?int
    {
        $size = self::UNITS[is_string($unit) ? $unit : 'days'] ?? null;
        $hours = $size === null || ! is_numeric($number) ? 0 : (int) $number * $size;

        return $hours >= 1 && $hours <= self::MAX_HOURS ? $hours : null;
    }

    public static function until(int $hours): Carbon
    {
        return $hours % 24 === 0 ? Carbon::now()->addDays(intdiv($hours, 24)) : Carbon::now()->addHours($hours);
    }

    /**
     * The days of a form, which sends a number ($name) and its unit ($name_unit), or of the API,
     * which sends $name_days. Null: no limit.
     */
    public static function days(Request $request, string $name): ?int
    {
        $data = $request->validate([
            $name => ['nullable', 'integer', 'min:1'],
            "{$name}_unit" => ['nullable', Rule::in(['days', 'weeks', 'months'])],
            "{$name}_days" => ['nullable', 'integer', 'between:1,'.self::MAX_DAYS],
        ], ["{$name}.*" => 'Type a whole number, or leave it empty.']);

        if (! isset($data[$name])) {
            return isset($data["{$name}_days"]) ? (int) $data["{$name}_days"] : null;
        }
        $hours = self::hours($data[$name], $data["{$name}_unit"] ?? 'days');
        validator([$name => $hours], [$name => ['required']], ['required' => 'Ten years at most.'])->validate();

        return intdiv((int) $hours, 24);
    }
}
