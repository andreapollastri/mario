<?php

namespace App\Copies;

use App\MariaDb\EngineException;
use App\Support\Format;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The folder of this server where the copies are: one folder for each database.
 */
class BackupStore
{
    private const string DOWNLOAD = 'download-';

    public const int DOWNLOAD_HOURS = 24;

    public function root(): string
    {
        return rtrim((string) config('mario.backups.path'), '/');
    }

    /** "shop/shop-20260401-030000-x7Kq.sql.gz" */
    public function name(string $database, string $extension = '.sql.gz'): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $database);

        return $safe.'/'.$safe.'-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(4)).$extension;
    }

    /** Where a new copy goes; its folder is made. */
    public function create(string $path): string
    {
        $absolute = $this->absolute($path);

        if (! File::isDirectory(dirname($absolute)) && ! @mkdir(dirname($absolute), 0700, true) && ! File::isDirectory(dirname($absolute))) {
            throw new EngineException('The folder of the copies cannot be written: '.$this->root().'.');
        }

        return $absolute;
    }

    public function absolute(string $path): string
    {
        if ($path === '' || str_contains('/'.$path.'/', '/../') || str_contains($path, "\0")) {
            throw new EngineException('That is not the path of a copy.');
        }

        return $this->root().'/'.ltrim($path, '/');
    }

    public function remove(string $path): void
    {
        $absolute = $this->absolute($path);
        @unlink($absolute);
        // The folder of a database goes with its last copy.
        @rmdir(dirname($absolute));
    }

    /** A place for a file only a running task needs. */
    public function temporary(string $extension = '.sql.gz'): string
    {
        return $this->create('.tmp/'.Str::lower(Str::random(20)).$extension);
    }

    /** A file somebody asked for, until it is downloaded: `sweep` removes it after a day. */
    public function download(): string
    {
        return '.tmp/'.self::DOWNLOAD.Str::lower(Str::random(20)).'.sql.gz';
    }

    /** What a killed task left behind, and the downloads of yesterday. */
    public function sweep(): void
    {
        foreach (glob($this->root().'/.tmp/*') ?: [] as $file) {
            $hours = str_starts_with(basename($file), self::DOWNLOAD) ? self::DOWNLOAD_HOURS : 48;
            if (filemtime($file) < time() - $hours * 3600) {
                @unlink($file);
            }
        }
    }

    /** Refuse to start what would fill the disk. */
    public function ensureRoom(int $expected): void
    {
        $root = $this->root();
        $free = @disk_free_space(is_dir($root) ? $root : dirname($root));
        $margin = (int) config('mario.backups.min_free_bytes');

        if ($free !== false && $free - $expected < $margin) {
            throw new EngineException('There is not enough room on the disk: '.Format::bytes($free).' free, about '.Format::bytes($expected).' needed.');
        }
    }

    public function used(): int
    {
        $total = 0;
        foreach (File::isDirectory($this->root()) ? File::allFiles($this->root()) : [] as $file) {
            $total += $file->getSize();
        }

        return $total;
    }
}
