<?php

namespace App\MariaDb\Copy;

/**
 * What a dump turned out to be.
 */
final readonly class DumpFile
{
    /**
     * @param  array<string, int>  $manifest  table => rows
     */
    public function __construct(
        public int $size,
        public int $rawSize,
        public string $sha256,
        public array $manifest,
    ) {}
}
