<?php

namespace App\Monitor;

/**
 * Something worth fixing. The subject says which one it is: found again, it is the same problem.
 */
final readonly class Finding
{
    /**
     * kind => [what it is called, the group it is shown in]
     */
    public const array KINDS = [
        'n-plus-one' => ['N+1 queries', 'performance'],
        'repeated' => ['The same query again and again', 'performance'],
        'row-by-row' => ['Writes one row at a time', 'performance'],
        'no-index' => ['Reads the whole table', 'performance'],
        'leading-wildcard' => ['Search that no index can help', 'performance'],
        'deep-offset' => ['Pages far from the first', 'performance'],
        'random-order' => ['Random order', 'performance'],
        'no-limit' => ['Reads without a limit', 'performance'],
        'long-transaction' => ['Transaction kept open', 'performance'],
        'chatty' => ['Too many queries for one request', 'performance'],
        'sql-injection' => ['SQL injection', 'security'],
        'attack-attempt' => ['Attack attempt', 'security'],
        'plain-password' => ['Password in clear', 'security'],
        'no-where' => ['Write without a WHERE', 'security'],
        'app-as-root' => ['Application signed in as root', 'security'],
        // The checkup of a database
        'no-primary-key' => ['Table without a primary key', 'performance'],
        'duplicate-index' => ['Index that repeats another', 'performance'],
        'unused-index' => ['Index nobody uses', 'performance'],
        'full-counter' => ['Counter about to run out', 'reliability'],
        'fragmented' => ['Space to take back', 'performance'],
        'old-engine' => ['Table without transactions', 'reliability'],
        'old-charset' => ['Text that cannot hold every character', 'reliability'],
        'many-types' => ['Keys of different types', 'performance'],
        'clear-secrets' => ['Passwords in clear', 'security'],
        'weak-hash' => ['Passwords with a weak hash', 'security'],
        'open-to-all' => ['Open to any address', 'security'],
        'wide-network' => ['Very wide network', 'security'],
        'no-tls' => ['Not encrypted', 'security'],
        'weak-password' => ['Password easy to guess', 'security'],
        'old-password' => ['Old password', 'security'],
        'unused-user' => ['Database user nobody uses', 'security'],
        'too-many-rights' => ['More rights than it needs', 'security'],
        'foreign-account' => ['Account made outside Mario', 'security'],
        'no-backup' => ['No recent copy', 'reliability'],
        'only-here' => ['Copies on this server only', 'reliability'],
        'never-proven' => ['Copies never tried', 'reliability'],
        'no-certificate' => ['No TLS certificate', 'security'],
        'ssh-passwords' => ['SSH with a password', 'security'],
    ];

    public const array GROUPS = ['security' => 'Security', 'performance' => 'Performance', 'reliability' => 'Reliability'];

    /** @param  array<string, mixed>  $data */
    public function __construct(
        public string $kind,
        public string $level,
        public string $subject,
        public string $title,
        public string $detail,
        public string $advice = '',
        public array $data = [],
        public int $times = 1,
    ) {}

    public static function label(string $kind): string
    {
        return self::KINDS[$kind][0] ?? ucfirst(str_replace('-', ' ', $kind));
    }

    public static function group(string $kind): string
    {
        return self::KINDS[$kind][1] ?? 'performance';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'level' => $this->level, 'title' => $this->title, 'detail' => $this->detail, 'advice' => $this->advice, 'data' => $this->data, 'times' => $this->times];
    }
}
