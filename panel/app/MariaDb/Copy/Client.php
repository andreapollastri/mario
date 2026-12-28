<?php

namespace App\MariaDb\Copy;

use App\MariaDb\EngineException;

/**
 * mariadb or mariadb-dump as a child process. Reading and writing never block for more than a couple
 * of seconds: `$tick` is called in between, so a task can report and be cancelled whatever the client
 * is waiting for.
 */
final class Client
{
    private const int CHUNK = 262144;

    /** @var resource */
    private $process;

    /** @var array<int, resource> */
    private array $pipes = [];

    /** @var resource */
    private $errors;

    /**
     * @param  list<string>  $argv
     * @param  (callable(): void)|null  $tick
     */
    public function __construct(private readonly array $argv, private $tick = null)
    {
        $this->errors = tmpfile() ?: throw new EngineException('A temporary file could not be written.');
        // Without MYSQL_PWD, MYSQL_HOST and friends: everything is in the options file.
        $env = array_filter(getenv(), fn (string $name): bool => ! str_starts_with($name, 'MYSQL') && ! str_starts_with($name, 'MARIADB'), ARRAY_FILTER_USE_KEY);
        $process = @proc_open($argv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => $this->errors], $this->pipes, null, $env);

        if (! is_resource($process)) {
            throw new EngineException(basename($argv[0]).' could not be started: is it installed?');
        }

        $this->process = $process;
        stream_set_blocking($this->pipes[0], false);
        stream_set_blocking($this->pipes[1], false);
    }

    /**
     * Everything the client prints, in pieces.
     *
     * @param  callable(string): void  $each
     */
    public function read(callable $each): void
    {
        $this->closeInput();

        while (! feof($this->pipes[1])) {
            $read = [$this->pipes[1]];
            $write = $except = null;
            if (@stream_select($read, $write, $except, 2) > 0) {
                $chunk = fread($this->pipes[1], self::CHUNK);
                if ($chunk !== false && $chunk !== '') {
                    $each($chunk);
                }
            }
            $this->tick();
        }
    }

    /**
     * Send SQL to the client. False when it stopped listening: finish() says why.
     */
    public function write(string $data): bool
    {
        $offset = 0;
        $length = strlen($data);

        while ($offset < $length) {
            $write = [$this->pipes[0]];
            $read = $except = null;
            if (@stream_select($read, $write, $except, 2) > 0) {
                $written = @fwrite($this->pipes[0], $offset === 0 && $length <= self::CHUNK ? $data : substr($data, $offset, self::CHUNK));
                if ($written === false || ($written === 0 && ! $this->running())) {
                    return false;
                }
                $offset += $written;
            } elseif (! $this->running()) {
                return false;
            }
            $this->tick();
        }

        return true;
    }

    /**
     * Wait for the client to end.
     *
     * @return array{code: int, error: string}
     */
    public function finish(): array
    {
        $this->closeInput();

        while (true) {
            $status = proc_get_status($this->process);
            if (! $status['running']) {
                break;
            }
            // It prints next to nothing when it reads SQL; a full pipe would still stop it.
            stream_get_contents($this->pipes[1], self::CHUNK);
            usleep(50_000);
            $this->tick();
        }

        fclose($this->pipes[1]);
        proc_close($this->process);
        rewind($this->errors);
        $error = trim((string) stream_get_contents($this->errors, 8192));
        fclose($this->errors);

        return ['code' => (int) $status['exitcode'], 'error' => self::clean($error)];
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, 15);
            foreach ($this->pipes as $pipe) {
                is_resource($pipe) && fclose($pipe);
            }
            proc_close($this->process);
        }
    }

    private function running(): bool
    {
        return proc_get_status($this->process)['running'];
    }

    private function closeInput(): void
    {
        if (isset($this->pipes[0]) && is_resource($this->pipes[0])) {
            fclose($this->pipes[0]);
        }
    }

    private function tick(): void
    {
        if ($this->tick !== null) {
            ($this->tick)();
        }
    }

    /** The lines that say what went wrong, without the name of the program and its warnings. */
    private static function clean(string $error): string
    {
        $lines = array_filter(array_map(trim(...), explode("\n", $error)), fn (string $line): bool => $line !== '' && ! str_contains($line, '[Warning]') && ! str_starts_with($line, '-------'));
        $lines = array_map(fn (string $line): string => (string) preg_replace('/^(?:mariadb-dump|mysqldump|mariadb|mysql|\S+\/mariadb(?:-dump)?): (?:Error: |Got error: )?/', '', $line), $lines);

        return mb_strimwidth(implode(' ', $lines), 0, 800, '…');
    }
}
