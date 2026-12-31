<?php

namespace App\Support;

use Cron\CronExpression;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Schedules written as rules an admin can read: every hour (at a minute), every 6 or 12 hours,
 * every day or every week, at a time. Backups and mirrors use them; the scheduler calls
 * their command every minute, and a rule is due when its time came since the last run.
 */
class RuleSchedule
{
    public const EVERY = [
        'hourly' => 'Every hour',
        '6h' => 'Every 6 hours',
        '12h' => 'Every 12 hours',
        'daily' => 'Every day',
        'weekly' => 'Every week',
    ];

    /** Hours to keep the copies of a rule, until somebody chooses: the more they are, the sooner they go. */
    public const array SUGGESTED = ['hourly' => 24, '6h' => 72, '12h' => 168, 'daily' => 336, 'weekly' => 1440];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * @param  array{every: string, at?: string, day?: int}  $rule
     */
    public static function cron(array $rule): string
    {
        [$hour, $minute] = array_map('intval', explode(':', $rule['at'] ?? '04:00') + [1 => 0]);

        return match ($rule['every']) {
            'hourly' => "{$minute} * * * *",
            '6h' => sprintf('%d %d,%d,%d,%d * * *', $minute, $hour % 6, $hour % 6 + 6, $hour % 6 + 12, $hour % 6 + 18),
            '12h' => sprintf('%d %d,%d * * *', $minute, $hour % 12, $hour % 12 + 12),
            'weekly' => sprintf('%d %d * * %d', $minute, $hour, ((int) ($rule['day'] ?? 1)) % 7),
            default => "{$minute} {$hour} * * *",
        };
    }

    /**
     * Whether the time of the rule came after $since (and by $now).
     */
    public static function dueSince(array $rule, Carbon $since, Carbon $now): bool
    {
        $previous = (new CronExpression(self::cron($rule)))->getPreviousRunDate($now->copy()->setTimezone(self::timezone()), 0, true);

        return Carbon::instance($previous)->gt($since);
    }

    public static function next(array $rule, Carbon $now): Carbon
    {
        return Carbon::instance((new CronExpression(self::cron($rule)))->getNextRunDate($now->copy()->setTimezone(self::timezone())));
    }

    /**
     * When the first of these rules comes next; null without rules.
     *
     * @param  list<array{every: string, at?: string, day?: int}>  $rules
     */
    public static function nextOf(array $rules): ?Carbon
    {
        $now = Carbon::now();

        return collect($rules)->map(fn (array $rule): Carbon => self::next($rule, $now))->sort()->first();
    }

    /**
     * The rule whose time came since the last run: of several, the one whose copy is kept longest.
     *
     * @param  list<array{every: string, at?: string, day?: int, keep_days?: int, keep_hours?: int}>  $rules
     * @return array{every: string, at?: string, day?: int, keep_days?: int, keep_hours?: int}|null
     */
    public static function due(array $rules, Carbon $since, Carbon $now): ?array
    {
        return collect($rules)->filter(fn (array $rule): bool => self::dueSince($rule, $since, $now))->sortByDesc(self::keepHours(...))->first();
    }

    /**
     * How long the copy of a rule is kept. The days are always there, for who reads them from the API;
     * the hours only when they are not whole days.
     *
     * @param  array{keep_days?: int, keep_hours?: int}  $rule
     */
    public static function keepHours(array $rule): int
    {
        return (int) ($rule['keep_hours'] ?? ($rule['keep_days'] ?? 14) * 24);
    }

    public const int MAX_RULES = 6;

    private const string HOW_LONG = 'Say how long to keep the copies of each frequency: from 1 hour to 10 years.';

    /**
     * The rules of a form or of the API. Rows left empty in the form are not rules. The form sends the
     * minute of an hourly rule, and how long as a number and a unit; the API sends at, and keep_days or
     * keep_hours.
     *
     * @return list<array{every: string, at: string, day?: int, keep_days: int, keep_hours?: int}>
     */
    public static function fromRequest(Request $request): array
    {
        $rules = $request->input('rules');
        if (is_array($rules)) {
            $request->merge(['rules' => array_values(array_filter($rules, fn (mixed $rule): bool => ! is_array($rule) || filled($rule['every'] ?? null)))]);
        }

        $request->validate([
            'rules' => ['nullable', 'array', 'max:'.self::MAX_RULES],
            'rules.*' => ['array'],
            'rules.*.every' => ['required', Rule::in(array_keys(self::EVERY))],
            'rules.*.at' => ['nullable', 'date_format:H:i'],
            'rules.*.minute' => ['nullable', 'integer', 'between:0,59'],
            'rules.*.day' => ['nullable', 'integer', 'between:1,7'],
            'rules.*.keep' => ['nullable', 'integer', 'min:1'],
            'rules.*.unit' => ['nullable', Rule::in(array_keys(Retention::UNITS))],
            'rules.*.keep_days' => ['nullable', 'integer', 'between:1,'.Retention::MAX_DAYS],
            'rules.*.keep_hours' => ['nullable', 'integer', 'between:1,'.Retention::MAX_HOURS],
        ], [
            'rules.*.keep.*' => self::HOW_LONG,
            'rules.*.keep_days.*' => self::HOW_LONG,
            'rules.*.keep_hours.*' => self::HOW_LONG,
            'rules.*.at.*' => 'Type the time as 04:00.',
            'rules.*.minute.*' => 'The minute goes from 0 to 59.',
        ]);

        $rules = array_values((array) $request->input('rules', []));

        return array_map(self::normalize(...), $rules, array_keys($rules));
    }

    /**
     * @param  array<string, mixed>  $rule  validated
     * @return array{every: string, at: string, day?: int, keep_days: int, keep_hours?: int}
     */
    private static function normalize(array $rule, int $index): array
    {
        $hours = match (true) {
            filled($rule['keep'] ?? null) => Retention::hours($rule['keep'], $rule['unit'] ?? 'days'),
            filled($rule['keep_hours'] ?? null) => (int) $rule['keep_hours'],
            filled($rule['keep_days'] ?? null) => (int) $rule['keep_days'] * 24,
            default => null,
        };
        if ($hours === null) {
            throw ValidationException::withMessages(["rules.{$index}.keep_days" => self::HOW_LONG]);
        }
        $minute = $rule['every'] === 'hourly' && filled($rule['minute'] ?? null) ? sprintf('00:%02d', $rule['minute']) : null;

        return [
            'every' => (string) $rule['every'],
            'at' => $minute ?? (string) ($rule['at'] ?? '04:00'),
            ...($rule['every'] === 'weekly' ? ['day' => (int) ($rule['day'] ?? 1)] : []),
            'keep_days' => (int) ceil($hours / 24),
            ...($hours % 24 === 0 ? [] : ['keep_hours' => $hours]),
        ];
    }

    public static function describe(array $rule): string
    {
        $at = $rule['at'] ?? '04:00';

        return match ($rule['every']) {
            'hourly' => 'every hour at :'.substr($at, 3, 2),
            '6h' => 'every 6 hours from '.$at,
            '12h' => 'every 12 hours from '.$at,
            'weekly' => 'every '.(self::DAYS[(int) ($rule['day'] ?? 1)] ?? 'Monday').' at '.$at,
            default => 'every day at '.$at,
        };
    }

    /** "every day at 04:00, kept for 14 days". */
    public static function describeKept(array $rule): string
    {
        return self::describe($rule).', kept for '.Retention::words(self::keepHours($rule), $rule['every']);
    }

    private static function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }
}
