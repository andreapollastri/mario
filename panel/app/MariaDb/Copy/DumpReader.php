<?php

namespace App\MariaDb\Copy;

use App\MariaDb\EngineException;
use Generator;
use ZipArchive;

/**
 * The lines of a dump: a .sql file, a .sql.gz, or the first .sql of a .zip. What it is is told from its
 * first bytes, not from its name.
 */
final class DumpReader
{
    private const int CHUNK = 1048576;

    private int $position = 0;

    public readonly int $size;

    public function __construct(private readonly string $path)
    {
        $size = @filesize($path);
        if ($size === false) {
            throw new EngineException('The file of this copy is not on the server any more.');
        }
        $this->size = $size;
    }

    /** How much of the file was read, in bytes of the file as it is on disk. */
    public function position(): int
    {
        return min($this->position, $this->size);
    }

    /** @return Generator<int, string> lines with their line break */
    public function lines(): Generator
    {
        $rest = [];
        $first = true;
        foreach ($this->chunks() as $chunk) {
            if ($first) {
                $chunk = str_starts_with($chunk, "\xEF\xBB\xBF") ? substr($chunk, 3) : $chunk;
                if (str_starts_with($chunk, 'PGDMP') || str_contains(substr($chunk, 0, 2048), 'PostgreSQL database dump')) {
                    throw new EngineException('This is a copy of a PostgreSQL database: MariaDB cannot load it.');
                }
                $first = false;
            }
            $end = strrpos($chunk, "\n");
            if ($end === false) {
                $rest[] = $chunk;

                continue;
            }
            $lines = explode("\n", implode('', $rest).substr($chunk, 0, $end));
            foreach ($lines as $line) {
                yield $line."\n";
            }
            $rest = [substr($chunk, $end + 1)];
        }

        $last = implode('', $rest);
        if ($last !== '') {
            yield $last."\n";
        }
    }

    /** @return Generator<int, string> */
    private function chunks(): Generator
    {
        $file = @fopen($this->path, 'rb');
        if ($file === false) {
            throw new EngineException('The file of this copy cannot be read.');
        }

        try {
            $magic = (string) fread($file, 4);
            rewind($file);

            if (str_starts_with($magic, "PK\x03\x04")) {
                yield from $this->zip();
            } elseif (str_starts_with($magic, "\x1f\x8b")) {
                yield from $this->gzip($file);
            } elseif (str_starts_with($magic, 'BZh') || $magic === "\x28\xb5\x2f\xfd" || str_starts_with($magic, "\xfd7zX") || str_starts_with($magic, "7z\xbc\xaf")) {
                throw new EngineException('Mario reads .sql, .sql.gz and .zip files: compress this one again as gzip.');
            } else {
                while (! feof($file)) {
                    $chunk = (string) fread($file, self::CHUNK);
                    $this->position += strlen($chunk);
                    if ($chunk !== '') {
                        yield $chunk;
                    }
                }
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  resource  $file
     * @return Generator<int, string>
     */
    private function gzip($file): Generator
    {
        $inflate = inflate_init(ZLIB_ENCODING_GZIP);

        while (! feof($file)) {
            $data = (string) fread($file, self::CHUNK >> 2);
            $this->position += strlen($data);

            while ($data !== '') {
                $before = inflate_get_read_len($inflate);
                $out = @inflate_add($inflate, $data);
                if ($out === false) {
                    throw new EngineException('The file is damaged: it cannot be decompressed to the end.');
                }
                if ($out !== '') {
                    yield $out;
                }
                if (inflate_get_status($inflate) !== ZLIB_STREAM_END) {
                    break;
                }
                // Files put one after the other are one file.
                $data = substr($data, inflate_get_read_len($inflate) - $before);
                $inflate = inflate_init(ZLIB_ENCODING_GZIP);
                if (trim($data, "\0") === '') {
                    break;
                }
            }
        }

        if (! in_array(inflate_get_status($inflate), [ZLIB_STREAM_END, ZLIB_OK], true) || (inflate_get_read_len($inflate) > 0 && inflate_get_status($inflate) !== ZLIB_STREAM_END)) {
            throw new EngineException('The file is cut short: its end is missing.');
        }
    }

    /** @return Generator<int, string> */
    private function zip(): Generator
    {
        $zip = new ZipArchive;
        if ($zip->open($this->path, ZipArchive::RDONLY) !== true) {
            throw new EngineException('The .zip file cannot be opened.');
        }

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_ends_with(strtolower($name), '.sql') && ! str_starts_with($name, '__MACOSX/')) {
                $names[] = $name;
            }
        }

        if (count($names) !== 1) {
            throw new EngineException($names === [] ? 'There is no .sql file in the .zip.' : 'The .zip holds more than one .sql file: upload one at a time.');
        }

        $stat = $zip->statName($names[0]);
        $stream = $zip->getStream($names[0]);
        if ($stream === false) {
            throw new EngineException('The .zip file cannot be read (is it protected by a password?).');
        }

        $read = 0;
        while (! feof($stream)) {
            $chunk = (string) fread($stream, self::CHUNK);
            $read += strlen($chunk);
            $this->position = (int) ($this->size * min(1, $read / max(1, (int) ($stat['size'] ?? 1))));
            if ($chunk !== '') {
                yield $chunk;
            }
        }
        fclose($stream);
        $zip->close();
    }
}
