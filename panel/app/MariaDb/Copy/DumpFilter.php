<?php

namespace App\MariaDb\Copy;

use App\MariaDb\EngineException;

/**
 * Reads a dump line by line on its way to the server: what names another account or another database is
 * taken out, and only the wanted parts go through.
 */
class DumpFilter
{
    private const int PASS = 1;

    private string $section = 'header';

    private ?string $object = null;

    /** What ends a statement, inside DELIMITER; null outside. */
    private ?string $delimiter = null;

    private bool $atStatement = false;

    /** The routine, trigger or event going by is left out. */
    private bool $skipBody = false;

    /** A statement being left out, until the line that ends it. */
    private bool $skipStatement = false;

    private ?string $use = null;

    /** @var array<string, int> the tables that went through */
    public array $seen = [];

    /**
     * @param  list<string>|null  $tables  only these tables and views; null for all
     * @param  list<string>  $without  triggers, events, routines, views, tables
     */
    public function __construct(private readonly ?array $tables = null, private readonly array $without = []) {}

    /** The line to send, or null to leave it out. */
    public function line(string $line): ?string
    {
        // Rows: nothing to look at, and nearly all of the file.
        $first = $line[0] ?? '';
        if ($this->delimiter === null && ($first === '(' || str_starts_with($line, 'INSERT INTO'))) {
            return $this->skipStatement || ! $this->wanted() ? null : $line;
        }

        if ($this->skipStatement) {
            $this->skipStatement = ! str_ends_with(rtrim($line), ';');

            return null;
        }

        if (preg_match('/^DELIMITER\s+(\S+)/i', $line, $m) === 1) {
            $this->delimiter = $m[1] === ';' ? null : $m[1];
            [$this->atStatement, $this->skipBody] = [true, false];

            return $line;
        }

        if ($this->delimiter !== null) {
            return $this->body($line) ? $this->definer($line) : null;
        }

        if ($first === '-' && $this->section($line)) {
            return null;
        }

        if ($first === '/' && preg_match('/^\/\*!\d+ SET (?:TIME_ZONE=@OLD_TIME_ZONE|SQL_MODE=@OLD_SQL_MODE)/', $line) === 1) {
            [$this->section, $this->object] = ['footer', null];
        }

        if (preg_match('/^(?:\/\*!\d+\s+)?(?:CREATE|DROP|ALTER)\s+DATABASE\b/i', $line) === 1
            || preg_match('/^SET\s+(?:@@(?:GLOBAL|SESSION)\.(?:GTID_PURGED|GTID_MODE|SQL_LOG_BIN)|@MYSQLDUMP_TEMP_LOG_BIN)/i', $line) === 1) {
            $this->skipStatement = ! str_ends_with(rtrim($line), ';');

            return null;
        }

        if (preg_match('/^USE\s+`?((?:[^`;]|``)+)`?\s*;/i', $line, $m) === 1) {
            if ($this->use !== null && $this->use !== $m[1]) {
                throw new EngineException("The file holds more than one database ({$this->use}, {$m[1]}): split it, one file each.");
            }
            $this->use = $m[1];

            return null;
        }

        return $this->wanted() ? $this->definer($line) : null;
    }

    /** A line between delimiters: part of a trigger, an event or a routine, or a setting around them. */
    private function body(string $line): bool
    {
        if ($this->atStatement && trim($line) !== '') {
            $kind = preg_match('~^\s*(?:/\*!\d+\s+)?CREATE\b.*?\b(TRIGGER|EVENT|PROCEDURE|FUNCTION|PACKAGE|TABLE|VIEW)\b~i', $line, $m) === 1 ? strtoupper($m[1]) : null;
            $this->skipBody = match ($kind) {
                'TRIGGER' => in_array('triggers', $this->without, true) || ! $this->hasTable($line),
                'EVENT' => $this->tables !== null || in_array('events', $this->without, true),
                'PROCEDURE', 'FUNCTION', 'PACKAGE' => $this->tables !== null || in_array('routines', $this->without, true),
                default => false,
            };
            $this->atStatement = false;
        }

        $pass = ! $this->skipBody;
        if (str_ends_with(rtrim($line), (string) $this->delimiter)) {
            [$this->atStatement, $this->skipBody] = [true, false];
        }

        return $pass;
    }

    /** Whether the table of a trigger is among the wanted ones. */
    private function hasTable(string $line): bool
    {
        if ($this->tables === null) {
            return true;
        }

        $table = preg_match('/\bON\s+(?:`(?:[^`]|``)+`\s*\.\s*)?(?:`((?:[^`]|``)+)`|(\S+))\s+FOR\s+EACH\s+ROW\b/i', $line, $m) === 1
            ? str_replace('``', '`', $m[1] !== '' ? $m[1] : $m[2])
            : $this->object;

        return in_array($table, $this->tables, true);
    }

    private function wanted(): bool
    {
        $part = match ($this->section) {
            'table', 'data', 'sequence' => 'tables',
            'view', 'placeholder' => 'views',
            'events', 'routines' => $this->section,
            default => null,
        };

        if ($part !== null && in_array($part, $this->without, true)) {
            return false;
        }

        if ($this->tables === null || $this->object === null) {
            // Asked for some tables, the routines and events of the database are not among them.
            return $this->tables === null || ! in_array($this->section, ['events', 'routines'], true);
        }

        return in_array($this->object, $this->tables, true);
    }

    /** "-- Table structure for table `orders`": which part of the file comes next. */
    private function section(string $line): bool
    {
        $patterns = [
            '/^-- (?:MariaDB|MySQL) dump /' => 'header',
            '/^-- Table structure for table `(.+)`\s*$/' => 'table',
            '/^-- Dumping data for table `(.+)`\s*$/' => 'data',
            '/^-- Sequence structure for `(.+)`\s*$/' => 'sequence',
            '/^-- Temporary (?:table|view) structure for view `(.+)`\s*$/' => 'placeholder',
            '/^-- Final view structure for view `(.+)`\s*$/' => 'view',
            '/^-- Dumping events for database/' => 'events',
            '/^-- Dumping routines for database/' => 'routines',
        ];

        foreach ($patterns as $pattern => $section) {
            if (preg_match($pattern, $line, $m) === 1) {
                $this->section = $section;
                $this->object = isset($m[1]) ? str_replace('``', '`', $m[1]) : null;
                if ($section === 'table' && $this->wanted()) {
                    $this->seen[$this->object] = self::PASS;
                }

                return true;
            }
        }

        // Comments have no use for the server.
        return str_starts_with($line, '--') && ($line[2] ?? "\n") <= ' ';
    }

    /** Views and routines belong to whoever loads them, not to an account of another server. */
    private function definer(string $line): string
    {
        return stripos($line, 'DEFINER') === false ? $line : (string) preg_replace(
            '/\bDEFINER\s*=\s*(?:`(?:[^`]|``)*`|\'(?:[^\']|\'\')*\'|"[^"]*"|[\w.$-]+)(?:@(?:`(?:[^`]|``)*`|\'(?:[^\']|\'\')*\'|"[^"]*"|[\w.%$-]+))?(?=\s|\*\/)/i',
            '',
            $line,
            1,
        );
    }
}
