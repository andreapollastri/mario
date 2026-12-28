<?php

namespace App\MariaDb\Copy;

use App\MariaDb\EngineException;

/**
 * Writes SQL to a compressed file, and counts on the way: bytes, SHA-256, and the rows of each table.
 * mariadb-dump puts every row on a line of its own that starts with "(" (the first one may follow the
 * VALUES of its INSERT), and line breaks inside values are escaped: counting lines is counting rows.
 */
final class DumpWriter
{
    private const string INSERT = 'INSERT INTO `((?:[^`]|``)++)`(?: \((?:`(?:[^`]|``)++`(?:, )?)*+\))? VALUES( \()?';

    /** @var resource */
    private $file;

    private \DeflateContext $deflate;

    private \HashContext $hash;

    private int $size = 0;

    private int $raw = 0;

    private string $tail = "\n";

    private ?string $table = null;

    /** @var array<string, int> */
    private array $manifest = [];

    private bool $complete = false;

    public function __construct(private readonly string $path)
    {
        $file = @fopen($path, 'wb');
        if ($file === false) {
            throw new EngineException('The copy could not be written to '.dirname($path).': check that the folder exists and the disk is not full.');
        }
        chmod($path, 0600);
        $this->file = $file;
        $this->deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => max(1, min(9, (int) config('mario.backups.gzip_level', 5)))]) ?: throw new EngineException('zlib is not available.');
        $this->hash = hash_init('sha256');
    }

    /** The beginning of a line that has not ended yet, when it could name an account. */
    private string $held = '';

    public function write(string $sql): void
    {
        $sql = $this->held.$sql;
        $end = strrpos($sql, "\n");
        $rest = $end === false ? $sql : substr($sql, $end + 1);
        $this->held = strlen($rest) < 4096 && ($rest[0] ?? '(') !== '(' ? $rest : '';
        $this->add($this->held === '' ? $sql : substr($sql, 0, strlen($sql) - strlen($rest)));
    }

    private function add(string $sql): void
    {
        if (str_contains($sql, 'DEFINER=')) {
            // Accounts of this server mean nothing on another one: views and routines go without. Values
            // never begin a line with this: their line breaks are escaped.
            $sql = (string) preg_replace('~^(CREATE |/\*!\d+ (?:CREATE\*/ /\*!\d+ )?)DEFINER=`(?:[^`\n]|``)*`@`(?:[^`\n]|``)*` ?~m', '$1', $sql);
        }

        $this->raw += strlen($sql);
        $this->count($sql);
        $this->put((string) deflate_add($this->deflate, $sql, ZLIB_NO_FLUSH));
    }

    public function bytes(): int
    {
        return $this->raw;
    }

    /** The last line of the dump went by: it was not cut short. */
    public function complete(): bool
    {
        return $this->complete;
    }

    public function finish(): DumpFile
    {
        $this->add($this->held);
        $this->held = '';
        $this->put((string) deflate_add($this->deflate, '', ZLIB_FINISH));
        fflush($this->file);
        fclose($this->file);

        return new DumpFile($this->size, $this->raw, hash_final($this->hash), $this->manifest);
    }

    private function put(string $bytes): void
    {
        if ($bytes === '') {
            return;
        }
        if (@fwrite($this->file, $bytes) !== strlen($bytes)) {
            throw new EngineException('The copy could not be written: the disk is full.');
        }
        hash_update($this->hash, $bytes);
        $this->size += strlen($bytes);
    }

    private function count(string $sql): void
    {
        // Lines cut between two pieces: the beginning of the last one is looked at again with the next.
        $text = $this->tail.$sql;
        $last = strrpos($text, "\n");
        $offset = 0;

        if ($last === false) {
            // Still in the middle of a long row.
            $this->tail = "\x01";

            return;
        }

        while (preg_match('/\n(?:'.self::INSERT.'|-- Table structure for table `((?:[^`]|``)++)`|-- Dump completed)/', $text, $m, PREG_OFFSET_CAPTURE, $offset) === 1 && $m[0][1] < $last) {
            $this->rows($text, $offset, $m[0][1]);
            if (str_starts_with($m[0][0], "\n-- Dump completed")) {
                $this->complete = true;
                $this->table = null;
            } else {
                $this->begin(($m[1][0] ?? '') !== '' ? $m[1][0] : $m[3][0], ($m[2][0] ?? '') !== '');
            }
            $offset = $m[0][1] + strlen($m[0][0]);
        }

        $this->rows($text, $offset, $last);
        $this->tail = substr($text, $last);

        // A row can be megabytes long: once its beginning was seen, the rest of the line is of no use.
        if (strlen($this->tail) > 512) {
            if ($this->tail[1] === '(') {
                $this->table !== null && $this->manifest[$this->table]++;
                $this->tail = "\x01";
            } elseif (preg_match('/^\n'.self::INSERT.'/', $this->tail, $m) === 1 && isset($m[2])) {
                $this->begin($m[1], true);
                $this->tail = "\x01";
            } elseif (! str_starts_with($this->tail, "\nINSERT INTO ")) {
                $this->tail = substr($this->tail, 0, 512);
            }
        }
    }

    private function begin(string $table, bool $withRow): void
    {
        $this->table = str_replace('``', '`', $table);
        $this->manifest[$this->table] = ($this->manifest[$this->table] ?? 0) + ($withRow ? 1 : 0);
    }

    private function rows(string $text, int $from, int $to): void
    {
        if ($this->table !== null && $to > $from) {
            $this->manifest[$this->table] += substr_count($text, "\n(", $from, min(strlen($text), $to + 1) - $from);
        }
    }
}
