<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * A command of /usr/local/bin/mario run as root, through sudo: only the exact lines of
 * /etc/sudoers.d/mario-panel. What the command refuses, it says in words: the message of the exception.
 */
final class RootCommand
{
    /**
     * @param  list<string>  $command  such as ['tune', 'configure']
     * @param  ?string  $input  written on standard input: values are never arguments
     */
    public static function run(array $command, bool $sudo = true, ?string $input = null, int $seconds = 120): string
    {
        $process = Process::timeout($seconds);
        if ($input !== null) {
            $process->input($input);
        }
        $result = $process->run([...($sudo ? ['sudo', '-n'] : []), (string) config('services.mario.binary', '/usr/local/bin/mario'), ...$command]);

        if (! $result->successful()) {
            throw new RuntimeException(trim($result->errorOutput() ?: $result->output()) ?: 'mario '.implode(' ', $command).' did not finish.');
        }

        return $result->output();
    }

    /**
     * The JSON a root tool leaves for the panel to read.
     *
     * @return array<string, mixed>
     */
    public static function state(string $path): array
    {
        $state = is_file($path) && is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($state) ? $state : [];
    }
}
