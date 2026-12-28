<?php

namespace App\MariaDb\Copy;

use App\MariaDb\EngineException;
use Throwable;

/**
 * Loads a dump into a database. The file runs in the sandbox of the mariadb client, as an account that
 * reaches that database only: whatever is in it, it cannot touch the rest of the server.
 */
class Loader
{
    private const int BUFFER = 1048576;

    /**
     * @param  (callable(int $bytes): void)|null  $progress  bytes of the file read so far; may throw to stop
     */
    public function load(string $path, Endpoint $target, ?DumpFilter $filter = null, ?callable $progress = null): void
    {
        $filter ??= new DumpFilter;
        $reader = new DumpReader($path);

        $target->withOptionsFile(function (string $file) use ($reader, $target, $filter, $progress): void {
            $client = new Client([
                (string) config('mario.engine.client', 'mariadb'), '--defaults-file='.$file, '--batch', '--binary-mode', '--sandbox', '--disable-local-infile',
                '--max-allowed-packet=1G', '--init-command=SET SESSION foreign_key_checks = 0, SESSION unique_checks = 0', '--', $target->database,
            ], $progress === null ? null : fn () => $progress($reader->position()));

            try {
                $buffer = '';
                $listening = true;
                foreach ($reader->lines() as $line) {
                    $line = $filter->line($line);
                    if ($line === null) {
                        continue;
                    }
                    $buffer .= $line;
                    if (strlen($buffer) >= self::BUFFER) {
                        $listening = $client->write($buffer);
                        $buffer = '';
                        if (! $listening) {
                            break;
                        }
                    }
                }
                if ($listening && $buffer !== '') {
                    $client->write($buffer);
                }
            } catch (Throwable $e) {
                $client->stop();

                throw $e;
            }

            $result = $client->finish();
            if ($result['code'] !== 0) {
                throw new EngineException($target->describe($result['error'] ?: "mariadb stopped with exit code {$result['code']}."));
            }
        });
    }
}
