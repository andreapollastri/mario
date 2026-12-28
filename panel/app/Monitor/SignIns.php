<?php

namespace App\Monitor;

use App\MariaDb\Server;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The error log of MariaDB: the sign-ins it refused, and what it says when something is wrong.
 */
class SignIns
{
    public const int KEEP_DAYS = 30;

    /** An address that tries thousands of names is still one address. */
    private const int NAMES_PER_ADDRESS = 50;

    private const int CHUNK = 8 * 1024 * 1024;

    public function __construct(private Server $server) {}

    public static function path(): string
    {
        return (string) config('mario.engine.error_log');
    }

    public function readable(): bool
    {
        return self::path() !== '' && is_readable(self::path());
    }

    /** Count what was written since the last time. How many sign-ins were refused. */
    public function read(): int
    {
        if (! $this->readable()) {
            return 0;
        }
        [$inode, $offset] = Cache::get('mario.error-log', [null, null]);
        $stat = stat(self::path());
        if ($stat === false) {
            return 0;
        }
        if ($inode !== null && $inode !== $stat['ino'] || $offset > $stat['size']) {
            // Rotated: it starts again.
            $offset = 0;
        }
        // The first time only the end matters, and never more than a chunk.
        $offset = max($offset ?? 0, $stat['size'] - self::CHUNK);

        $handle = fopen(self::path(), 'rb');
        if ($handle === false) {
            return 0;
        }
        fseek($handle, $offset);
        $shift = $this->clockShift();
        $found = [];
        while (($line = fgets($handle)) !== false) {
            if (! str_ends_with($line, "\n")) {
                // Half a line: the next time.
                break;
            }
            $offset += strlen($line);
            if (preg_match("/^(\\d{4}-\\d\\d-\\d\\d\\s+\\d{1,2}:\\d\\d:\\d\\d) .*Access denied for user '(.*?)'@'(.*?)'(?: to database '(.*?)')?/", $line, $m) === 1 && ! Activity::isMario($m[2])) {
                $at = Carbon::parse($m[1], 'UTC')->subSeconds($shift);
                $key = $at->toDateString().'|'.$m[3].'|'.$m[2].'|'.($m[4] ?? '');
                $found[$key] ??= ['day' => $at->toDateString(), 'address' => mb_substr($m[3], 0, 64), 'user' => mb_substr($m[2], 0, 128), 'database' => mb_substr($m[4] ?? '', 0, 64), 'times' => 0, 'first_at' => $at, 'last_at' => $at];
                $found[$key]['times']++;
                $found[$key]['last_at'] = $at;
            }
        }
        fclose($handle);
        Cache::forever('mario.error-log', [$stat['ino'], $offset]);

        foreach ($found as $row) {
            $this->store($row);
        }

        return array_sum(array_column($found, 'times'));
    }

    /**
     * @param  list<string>|null  $users  null: all
     * @return list<array{address: string, users: list<string>, databases: list<string>, times: int, first_at: string, last_at: string}> the most insistent first
     */
    public function byAddress(int $days = 7, ?array $users = null, int $limit = 100): array
    {
        $addresses = [];
        foreach ($this->rows($days, $users) as $row) {
            $address = &$addresses[$row->address];
            $address ??= ['address' => $row->address, 'users' => [], 'databases' => [], 'times' => 0, 'first_at' => $row->first_at, 'last_at' => $row->last_at];
            $address['users'][$row->user] = true;
            if ($row->database !== '') {
                $address['databases'][$row->database] = true;
            }
            $address['times'] += (int) $row->times;
            $address['first_at'] = min($address['first_at'], $row->first_at);
            $address['last_at'] = max($address['last_at'], $row->last_at);
            unset($address);
        }
        usort($addresses, fn (array $a, array $b): int => $b['times'] <=> $a['times']);

        return array_map(fn (array $address): array => ['users' => array_map(strval(...), array_keys($address['users'])), 'databases' => array_map(strval(...), array_keys($address['databases']))] + $address, array_slice($addresses, 0, $limit));
    }

    /** @return array{times: int, last_at: ?string} */
    public function of(string $user, ?string $address, int $days = 7): array
    {
        $rows = $this->rows($days, [$user])->when($address !== null, fn ($rows) => $rows->where('address', $address));

        return ['times' => (int) $rows->sum('times'), 'last_at' => $rows->max('last_at')];
    }

    /** @return list<array{at: string, level: string, text: string}> the last lines of the log, newest first */
    public function log(int $lines = 200, string $search = ''): array
    {
        if (! $this->readable()) {
            return [];
        }
        $size = (int) filesize(self::path());
        $text = (string) file_get_contents(self::path(), offset: max(0, $size - 512 * 1024));
        $entries = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^(\d{4}-\d\d-\d\d\s+\d{1,2}:\d\d:\d\d)\s+\d+\s+\[(\w+)\]\s+(.*)$/', $line, $m) === 1) {
                $entries[] = ['at' => (string) preg_replace('/\s+/', ' ', $m[1]), 'level' => strtolower($m[2]), 'text' => $m[3]];
            } elseif (trim($line) !== '' && $entries !== []) {
                $entries[count($entries) - 1]['text'] .= "\n".$line;
            }
        }
        if ($search !== '') {
            $entries = array_filter($entries, fn (array $entry): bool => mb_stripos($entry['level'].' '.$entry['text'], $search) !== false);
        }

        return array_slice(array_reverse($entries), 0, $lines);
    }

    /** Seconds between the clock of the log, in the time zone of the server, and UTC. */
    private function clockShift(): int
    {
        return (int) $this->server->value("SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', 'SYSTEM'))");
    }

    public function forget(): void
    {
        DB::table('refused_sign_ins')->where('day', '<', now()->utc()->subDays(self::KEEP_DAYS)->toDateString())->delete();
    }

    /**
     * @param  list<string>|null  $users
     * @return Collection<int, \stdClass>
     */
    private function rows(int $days, ?array $users): Collection
    {
        return DB::table('refused_sign_ins')->where('day', '>=', now()->utc()->subDays(max(1, $days) - 1)->toDateString())
            ->when($users !== null, fn ($query) => $query->whereIn('user', $users))->orderByDesc('last_at')->limit(5000)->get();
    }

    /** @param  array<string, mixed>  $row */
    private function store(array $row): void
    {
        $where = ['day' => $row['day'], 'address' => $row['address'], 'user' => $row['user'], 'database' => $row['database']];
        if (DB::table('refused_sign_ins')->where($where)->doesntExist()) {
            if (DB::table('refused_sign_ins')->where('day', $row['day'])->where('address', $row['address'])->count() >= self::NAMES_PER_ADDRESS) {
                $where = ['user' => '…', 'database' => ''] + $where;
            }
            DB::table('refused_sign_ins')->insertOrIgnore($where + ['times' => 0, 'first_at' => $row['first_at'], 'last_at' => $row['last_at']]);
        }
        DB::table('refused_sign_ins')->where($where)->update(['times' => DB::raw('times + '.(int) $row['times']), 'last_at' => $row['last_at']]);
    }
}
