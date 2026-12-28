<?php

namespace App\Monitor;

use App\Models\Database;
use App\Models\Problem;
use App\Notify\Alert;
use App\Notify\Notifier;

/**
 * The list of what is wrong: each problem once, new ones are told, solved ones go by themselves
 * when a checkup no longer finds them.
 */
class Problems
{
    public const string QUERIES = 'queries';

    public const string CHECKUP = 'checkup';

    public const string SECURITY = 'security';

    /** Seen in the queries and then never again for this long: it was solved. */
    private const int FORGET_DAYS = 30;

    /**
     * @param  list<Finding>  $findings
     * @param  bool  $all  these are all there are: the ones of this source that are missing are solved
     * @return list<Problem> the new ones
     */
    public function record(?Database $database, string $source, array $findings, bool $all = false): array
    {
        $new = $seen = [];

        foreach ($findings as $finding) {
            $fingerprint = sha1(($database->id ?? 'server').'|'.$finding->kind.'|'.$finding->subject);
            $seen[] = $fingerprint;
            $problem = Problem::query()->where('fingerprint', $fingerprint)->first();
            $details = ['level' => $finding->level, 'title' => mb_strimwidth($finding->title, 0, 250, '…'), 'detail' => $finding->detail, 'advice' => $finding->advice ?: null, 'data' => $finding->data, 'last_at' => now()];

            if ($problem === null) {
                $new[] = Problem::query()->create($details + ['database_id' => $database?->id, 'source' => $source, 'kind' => $finding->kind, 'fingerprint' => $fingerprint, 'times' => $finding->times, 'first_at' => now()]);

                continue;
            }

            $back = $problem->resolved_at !== null;
            $problem->fill($details + ['times' => $source === self::QUERIES ? $problem->times + $finding->times : $problem->times, 'resolved_at' => null] + ($back ? ['first_at' => now()] : []))->save();
            if ($back && $problem->ignored_at === null) {
                $new[] = $problem;
            }
        }

        if ($all) {
            Problem::query()->where('database_id', $database?->id)->where('source', $source)->whereNull('resolved_at')->whereNotIn('fingerprint', $seen)->update(['resolved_at' => now()]);
        }

        $this->tell($database, $new);

        return $new;
    }

    public function forget(): void
    {
        Problem::query()->where('source', self::QUERIES)->whereNull('resolved_at')->where('last_at', '<', now()->subDays(self::FORGET_DAYS))->update(['resolved_at' => now()]);
        Problem::query()->where('resolved_at', '<', now()->subDays(90))->delete();
    }

    /** @param  list<Problem>  $problems */
    private function tell(?Database $database, array $problems): void
    {
        $where = $database === null ? 'the server' : $database->name;
        $url = $database === null ? route('monitor.problems') : route('monitor.database', [$database]);

        $groups = [
            'attack.detected' => fn (Problem $problem): bool => in_array($problem->kind, ['sql-injection', 'attack-attempt'], true),
            'security.problem' => fn (Problem $problem): bool => $problem->group() === 'security' && ! in_array($problem->kind, ['sql-injection', 'attack-attempt'], true) && $problem->level !== 'info',
            'problem.found' => fn (Problem $problem): bool => $problem->group() !== 'security' && $problem->level !== 'info',
        ];

        foreach ($groups as $event => $belongs) {
            $some = array_values(array_filter($problems, $belongs));
            if ($some === []) {
                continue;
            }
            $titles = array_map(fn (Problem $problem): string => $problem->title, $some);
            Notifier::send(new Alert(
                $event,
                count($some) === 1 ? "{$where}: {$titles[0]}" : count($some).' new problems in '.$where,
                count($some) === 1 ? $some[0]->detail : implode('; ', array_slice($titles, 0, 5)).(count($titles) > 5 ? ' and '.(count($titles) - 5).' more' : '').'.',
                $url,
                ['problems' => count($some)],
                $database?->name,
            ));
        }
    }
}
