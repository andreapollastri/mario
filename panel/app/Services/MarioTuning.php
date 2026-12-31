<?php

namespace App\Services;

use App\Support\Format;

/**
 * How MariaDB and the swap are set for this server. scripts/mario-tune works it out as root, looks
 * again every two minutes, and leaves what it found in a JSON file; the panel changes the choices
 * through `sudo -n mario tune configure`.
 */
class MarioTuning
{
    /** The settings worth a line on the page: what they do, in words. */
    public const array ABOUT = [
        'innodb_buffer_pool_size' => 'The data kept in memory. What does not fit is read from the disk every time.',
        'innodb_log_file_size' => 'Changes written here first, then to the tables in the background: larger is faster to write, and slower to start after a crash.',
        'innodb_flush_log_at_trx_commit' => '1: every commit reaches the disk before the application goes on. 2: the disk is asked once a second.',
        'innodb_io_capacity' => 'How much background work the disk can take, in operations a second.',
        'innodb_read_io_threads' => 'Reads from the disk at the same time; writes have as many.',
        'max_connections' => 'Applications connected at the same moment, for all databases.',
        'thread_cache_size' => 'Threads kept ready, so that a new connection does not wait for one.',
        'table_open_cache' => 'Tables kept open.',
        'tmp_table_size' => 'A temporary table larger than this goes to the disk.',
        'sort_buffer_size' => 'For each connection that sorts, on top of the rest.',
        'join_buffer_size' => 'For each join that finds no index.',
        'aria_pagecache_buffer_size' => 'Memory for temporary tables on disk.',
        'tmpdir' => 'Where large sorts, temporary tables and new indexes are worked out: on the disk. Ubuntu keeps /tmp in memory, and there they would take the memory of the data.',
        'innodb_max_undo_log_size' => 'What long transactions leave behind: past this, it is given back to the disk.',
        'innodb_buffer_pool_dump_pct' => 'How much of the data in use comes back to memory by itself after a restart, in percent.',
        'lock_wait_timeout' => 'Seconds an ALTER waits for a table in use. While it waits nobody else can use the table: then it gives up, and can be tried again.',
    ];

    public function __construct(private MarioUpdates $updates) {}

    /** @return array<string, mixed> */
    public function state(): array
    {
        return RootCommand::state((string) config('services.mario.tuning.state'));
    }

    public function managed(): bool
    {
        return isset($this->state()['server']);
    }

    /**
     * The lines of the table: what was chosen, and what runs now.
     *
     * @return list<array{name: string, about: string, chosen: string, now: ?string, waits: bool}>
     */
    public function settings(): array
    {
        $state = $this->state();
        $lines = [];
        foreach (self::ABOUT as $name => $about) {
            if (isset($state['settings'][$name])) {
                $now = $state['running'][$name] ?? null;
                $lines[] = [
                    'name' => $name, 'about' => $about, 'chosen' => self::value($name, $state['settings'][$name]),
                    'now' => $now === null ? null : self::value($name, $now),
                    'waits' => in_array($name, (array) ($state['restart_needed'] ?? []), true),
                ];
            }
        }

        return $lines;
    }

    /**
     * What is set around MariaDB, for a server that is there for it.
     *
     * @return list<array{name: string, about: string, value: string}>
     */
    public function around(): array
    {
        $state = $this->state();
        if (! isset($state['temporary']['limit'])) {
            return [];
        }

        return [
            ['name' => 'Temporary files', 'about' => 'Sorts and temporary tables, all together, never take more than half of the free disk; one connection, three quarters of that. A query without an end stops with an error, and the disk is not full for everybody.', 'value' => 'up to '.Format::bytes((int) $state['temporary']['limit'])],
            ['name' => 'Processor and disk', 'about' => 'When both want them, copies, imports and mirrors take what MariaDB leaves.', 'value' => 'MariaDB first'],
            ['name' => 'Short of memory', 'about' => 'The kernel ends a copy before the panel, and the panel before MariaDB. The others go on.', 'value' => 'MariaDB last'],
            ['name' => 'Libraries', 'about' => 'When a library MariaDB uses gets a fix, MariaDB starts again with it at night, between copies. The same for settings that wait for a restart.', 'value' => $this->updates->systemAutomatic() ? 'at night' : 'with your updates'],
        ];
    }

    /** @param  array{profile: string, memory: ?int, swap: string, auto: bool}  $choices */
    public function configure(array $choices): void
    {
        RootCommand::run(['tune', 'configure'], $this->sudo(), json_encode(['auto' => $choices['auto'] ? 'on' : 'off'] + $choices, JSON_THROW_ON_ERROR), 300);
    }

    public function restart(): void
    {
        RootCommand::run(['tune', 'restart'], $this->sudo(), null, 300);
    }

    private function sudo(): bool
    {
        return (bool) config('services.mario.tuning.sudo', true);
    }

    private static function value(string $name, mixed $value): string
    {
        return str_contains($name, '_size') && $name !== 'thread_cache_size' ? Format::bytes((int) $value) : (is_numeric($value) ? number_format((int) $value) : (string) $value);
    }
}
