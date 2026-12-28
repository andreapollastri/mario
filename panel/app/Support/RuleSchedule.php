<?php

namespace App\Support;

use Cron\CronExpression;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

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
     * @param  list<array{every: string, at?: string, day?: int, keep_days?: int}>  $rules
     * @return array{every: string, at?: string, day?: int, keep_days?: int}|null
     */
    public static function due(array $rules, Carbon $since, Carbon $now): ?array
    {
        return collect($rules)->filter(fn (array $rule): bool => self::dueSince($rule, $since, $now))->sortByDesc(fn (array $rule): int => (int) ($rule['keep_days'] ?? 0))->first();
    }

    public const int MAX_RULES = 6;

    /**
     * The rules of a form or of the API. Rows left empty in the form are not rules.
     *
     * @return list<array{every: string, at: string, day?: int, keep_days: int}>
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
            'rules.*.day' => ['nullable', 'integer', 'between:1,7'],
            'rules.*.keep_days' => ['required', 'integer', 'between:1,3650'],
        ], [
            'rules.*.keep_days.*' => 'Say how many days to keep the copies of each rule: from 1 to 3650.',
            'rules.*.at.*' => 'Type the time as 04:00.',
        ]);

        return array_values(array_map(fn (array $rule): array => [
            'every' => (string) $rule['every'],
            'at' => (string) ($rule['at'] ?? '04:00'),
            ...($rule['every'] === 'weekly' ? ['day' => (int) ($rule['day'] ?? 1)] : []),
            'keep_days' => (int) $rule['keep_days'],
        ], (array) $request->input('rules', [])));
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

    private static function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }
}
