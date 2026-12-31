<?php

namespace App\Notify;

/**
 * What Mario can tell you about, by category. Each channel picks its events; the bell of the
 * panel has its own picks too.
 */
final class Events
{
    public const array CATEGORIES = [
        'errors' => 'Errors',
        'performance' => 'Performance',
        'space' => 'Space and limits',
        'copies' => 'Backups and transfers',
        'updates' => 'Updates',
        'security' => 'Sign-ins and security',
    ];

    /**
     * key => [category, label, level, in the bell by default]
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public const array ALL = [
        'backup.failed' => ['errors', 'A backup failed', 'error', true],
        'backup.unverified' => ['errors', 'A backup did not pass its restore test', 'error', true],
        'backup.not-uploaded' => ['errors', 'A backup did not reach its S3 or SFTP destination', 'error', true],
        'mirror.failed' => ['errors', 'A mirror could not be refreshed', 'error', true],
        'task.failed' => ['errors', 'A restore, a duplicate or a transfer failed', 'error', true],
        'update.failed' => ['errors', 'An update failed', 'error', true],
        'engine.down' => ['errors', 'MariaDB does not answer', 'error', true],
        'worker.down' => ['errors', 'No worker is there: backups and transfers wait', 'error', true],
        'server.restarted' => ['errors', 'MariaDB was restarted', 'warning', true],
        'queries.slow' => ['performance', 'A database has many slow queries', 'warning', true],
        'query.long' => ['performance', 'A query has been running for too long', 'warning', true],
        'query.stopped' => ['performance', 'A query over the limit of its database was stopped', 'warning', true],
        'lock.waiting' => ['performance', 'A query is waiting for a lock', 'warning', true],
        'deadlock' => ['performance', 'Two transactions blocked each other', 'warning', false],
        'problem.found' => ['performance', 'The monitor found a problem: N+1 queries, a missing index, a counter near its end…', 'warning', true],
        'server.strained' => ['performance', 'Processor, memory or swap at their limit', 'warning', true],
        'connections.high' => ['space', 'Connections near their limit', 'warning', true],
        'disk.low' => ['space', 'The disk is almost full (90%)', 'warning', true],
        'database.limit' => ['space', 'A database is near its size limit (90%), or over it', 'warning', true],
        'backup.completed' => ['copies', 'A backup finished', 'info', false],
        'task.completed' => ['copies', 'A restore, a duplicate or a transfer finished', 'info', true],
        'update.available' => ['updates', 'A new version of Mario is available', 'info', true],
        'update.installed' => ['updates', 'Mario was updated', 'info', true],
        'user.created' => ['security', 'A panel user was added', 'info', true],
        'db-user.created' => ['security', 'A database user was created', 'info', false],
        'access.opened' => ['security', 'A database was opened to any address', 'warning', true],
        'admin.signed-in' => ['security', 'An admin signed in', 'info', false],
        'attack.detected' => ['security', 'SQL injection, or an attempt, in the queries of an application', 'error', true],
        'security.problem' => ['security', 'The monitor found a security problem', 'warning', true],
        'signin.refused' => ['security', 'MariaDB refuses many sign-ins', 'warning', true],
        'auth.lockout' => ['security', 'Too many failed sign-ins', 'warning', true],
        'mirror.frozen' => ['security', 'A mirror froze after its source lost data', 'error', true],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** @return list<string> */
    public static function bellDefaults(): array
    {
        return array_keys(array_filter(self::ALL, fn (array $event) => $event[3]));
    }

    /** @return array<string, array<string, string>> category label => [key => label] */
    public static function grouped(): array
    {
        $grouped = [];
        foreach (self::ALL as $key => [$category, $label]) {
            $grouped[self::CATEGORIES[$category]][$key] = $label;
        }

        return $grouped;
    }

    public static function level(string $event): string
    {
        return self::ALL[$event][2] ?? 'info';
    }

    public static function label(string $event): string
    {
        return self::ALL[$event][1] ?? $event;
    }
}
