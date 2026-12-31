<?php

namespace App\Copies;

use App\Models\Connection;
use App\Support\Providers;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * An S3 bucket or an SFTP folder where copies go. rclone does the talking; the place is described to it
 * through environment variables, so no secret is written to disk or shown in the list of processes.
 *
 * With an encryption password the files are encrypted here before they leave (rclone crypt): what is
 * out there can be read back with Mario, or with rclone and the same password.
 */
class Destination
{
    /**
     * Send a file.
     *
     * @param  (callable(int $bytes): void)|null  $progress
     */
    public function put(Connection $connection, string $local, string $path, ?callable $progress = null): void
    {
        $this->transfer($connection, ['copyto', $local, $this->remote($connection, $path)], $progress);
    }

    /**
     * Fetch a file.
     *
     * @param  (callable(int $bytes): void)|null  $progress
     */
    public function get(Connection $connection, string $path, string $local, ?callable $progress = null): void
    {
        $this->transfer($connection, ['copyto', $this->remote($connection, $path), $local], $progress);

        if (! is_file($local)) {
            throw new RuntimeException("{$path} is not at the destination any more.");
        }
        chmod($local, 0600);
    }

    /** Write a small file from memory. */
    public function write(Connection $connection, string $path, string $contents): void
    {
        $this->run($connection, ['rcat', $this->remote($connection, $path)], $contents);
    }

    public function read(Connection $connection, string $path): string
    {
        return $this->run($connection, ['cat', $this->remote($connection, $path)]);
    }

    public function delete(Connection $connection, string $path): void
    {
        try {
            $this->run($connection, ['deletefile', $this->remote($connection, $path)]);
        } catch (RuntimeException $e) {
            // Somebody deleted it already, or a lifecycle rule did.
            if (! str_contains($e->getMessage(), 'not found') && ! str_contains($e->getMessage(), 'not at the destination')) {
                throw $e;
            }
        }
    }

    /**
     * The files under the folder of the connection.
     *
     * @return list<array{path: string, size: int, modified: string}>
     */
    public function files(Connection $connection, string $glob = '*'): array
    {
        $output = $this->run($connection, ['lsjson', $this->remote($connection, ''), '--recursive', '--files-only', '--no-mimetype', '--include', $glob], timeout: 300);

        return array_values(array_map(fn (array $file): array => [
            'path' => (string) $file['Path'], 'size' => (int) $file['Size'], 'modified' => (string) $file['ModTime'],
        ], array_filter((array) json_decode($output, true), is_array(...))));
    }

    /**
     * Prove that copies can be written, read back and deleted there. Returns the error, or null, and
     * remembers it on the connection.
     */
    public function check(Connection $connection): ?string
    {
        $error = null;
        $path = '.mario-check-'.bin2hex(random_bytes(4));

        try {
            if ($connection->kind() === 'sftp') {
                $this->pinHostKey($connection);
            }
            $this->write($connection, $path, 'mario');
            if ($this->read($connection, $path) !== 'mario') {
                throw new RuntimeException('A test file did not come back as it was written.');
            }
            $this->delete($connection, $path);
        } catch (Throwable $e) {
            $error = mb_strimwidth($e->getMessage(), 0, 480, '…');
        }

        $connection->forceFill(['checked_at' => now(), 'check_error' => $error])->saveQuietly();

        return $error;
    }

    /**
     * Remember the host keys of an SFTP server the first time it answers: another server at the same
     * address is refused afterwards.
     */
    private function pinHostKey(Connection $connection): void
    {
        if ($connection->host_key !== null) {
            return;
        }

        $result = Process::timeout(20)->run(['ssh-keyscan', '-T', '8', '-p', (string) $connection->port(), $connection->host()]);
        $keys = array_values(array_filter(array_map(trim(...), explode("\n", $result->output())), fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#')));

        if ($keys === []) {
            throw new RuntimeException("Nothing answers over SSH on {$connection->host()}:{$connection->port()}.");
        }

        $connection->forceFill(['host_key' => implode("\n", $keys)])->saveQuietly();
    }

    private function remote(Connection $connection, string $path): string
    {
        if ($connection->encrypts()) {
            return 'enc:'.ltrim($path, '/');
        }

        return 'dst:'.$this->base($connection, $path);
    }

    private function base(Connection $connection, string $path = ''): string
    {
        $base = (string) $connection->path;

        return $path === '' ? $base : ($base === '' ? $path : $base.'/'.$path);
    }

    /** @return array<string, string|false> */
    private function environment(Connection $connection): array
    {
        $settings = $connection->kind() === 'sftp' ? $this->sftp($connection) : [
            'TYPE' => 's3',
            'PROVIDER' => Providers::get($connection->provider)['rclone'],
            'ENV_AUTH' => 'false',
            'ACCESS_KEY_ID' => (string) $connection->username,
            'SECRET_ACCESS_KEY' => (string) $connection->secret,
            'REGION' => $connection->signingRegion(),
            'ENDPOINT' => (string) $connection->endpoint,
            'FORCE_PATH_STYLE' => $connection->path_style ? 'true' : 'false',
            // The bucket exists: never try to make it.
            'NO_CHECK_BUCKET' => 'true',
        ];

        // Nothing of the environment's own AWS settings reaches rclone.
        $env = ['AWS_CA_BUNDLE' => false, 'AWS_PROFILE' => false, 'AWS_ACCESS_KEY_ID' => false, 'AWS_SECRET_ACCESS_KEY' => false, 'AWS_SESSION_TOKEN' => false];
        foreach ($settings as $name => $value) {
            $env['RCLONE_CONFIG_DST_'.$name] = $value;
        }

        if ($connection->encrypts()) {
            $env += [
                'RCLONE_CONFIG_ENC_TYPE' => 'crypt',
                'RCLONE_CONFIG_ENC_REMOTE' => 'dst:'.$this->base($connection),
                'RCLONE_CONFIG_ENC_PASSWORD' => $this->obscure((string) $connection->crypt_password),
                'RCLONE_CONFIG_ENC_FILENAME_ENCRYPTION' => 'off',
                'RCLONE_CONFIG_ENC_DIRECTORY_NAME_ENCRYPTION' => 'false',
            ];
        }

        return $env;
    }

    /** @return array<string, string> */
    private function sftp(Connection $connection): array
    {
        $settings = [
            'TYPE' => 'sftp',
            'HOST' => $connection->host(),
            'PORT' => (string) $connection->port(),
            'USER' => (string) $connection->username,
            'SHELL_TYPE' => 'none',
            'DISABLE_HASHCHECK' => 'true',
        ];
        $secret = (string) $connection->secret;

        if ($connection->usesPrivateKey()) {
            // rclone wants the PEM on one line, with its line breaks written as \n.
            $settings['KEY_PEM'] = str_replace(["\r\n", "\n"], '\n', trim($secret));
        } elseif ($secret !== '') {
            $settings['PASS'] = $this->obscure($secret);
        }

        if ($connection->host_key !== null) {
            // Workers send to the same server at the same time: the name says what is in the file, and it
            // is there whole or not at all, so that nobody reads it while another one writes it.
            $path = storage_path('app/private/ssh/known_hosts-'.substr(hash('sha256', $connection->host_key), 0, 24));
            if (! is_file($path)) {
                File::ensureDirectoryExists(dirname($path), 0700);
                File::replace($path, $connection->host_key."\n", 0600);
            }
            $settings['KNOWN_HOSTS_FILE'] = $path;
        }

        return $settings;
    }

    /** `rclone obscure -` reads the password from its input, so it never shows in a process list. */
    private function obscure(#[\SensitiveParameter] string $password): string
    {
        $result = Process::timeout(15)->input($password)->run([$this->binary(), 'obscure', '-']);

        if (! $result->successful() || trim($result->output()) === '') {
            throw new RuntimeException('rclone could not prepare the password: '.(trim($result->errorOutput()) ?: 'is it installed?'));
        }

        return trim($result->output());
    }

    /** @param  list<string>  $args */
    private function run(Connection $connection, array $args, ?string $input = null, int $timeout = 90): string
    {
        $process = Process::timeout($timeout)->env($this->environment($connection));
        if ($input !== null) {
            $process = $process->input($input);
        }
        $result = $process->run([$this->binary(), ...$args, '--config', '', '--contimeout', '10s', '--timeout', '30s', '--retries', '1', '--low-level-retries', '2']);

        if (! $result->successful()) {
            throw new RuntimeException($this->describe($result->errorOutput(), $result->exitCode()));
        }

        return $result->output();
    }

    /**
     * @param  list<string>  $args
     * @param  (callable(int $bytes): void)|null  $progress
     */
    private function transfer(Connection $connection, array $args, ?callable $progress): void
    {
        $process = Process::forever()->env($this->environment($connection))->start([
            $this->binary(), ...$args, '--config', '', '--contimeout', '15s', '--timeout', '5m', '--retries', '3', '--low-level-retries', '10',
            '--ignore-times', '--s3-chunk-size', '16M', '--use-json-log', '--stats', '2s', '--stats-log-level', 'NOTICE', '--verbose',
        ]);

        $errors = [];
        $buffer = '';
        $feed = function (string $output) use (&$errors, &$buffer, $progress): void {
            $buffer .= $output;
            while (($end = strpos($buffer, "\n")) !== false) {
                $entry = json_decode(substr($buffer, 0, $end), true);
                $buffer = substr($buffer, $end + 1);
                if (is_array($entry) && isset($entry['stats']['bytes']) && $progress !== null) {
                    $progress((int) $entry['stats']['bytes']);
                } elseif (is_array($entry) && ($entry['level'] ?? '') === 'error') {
                    $errors[] = (string) ($entry['msg'] ?? '');
                }
            }
        };

        try {
            while ($process->running()) {
                $feed($process->latestErrorOutput());
                usleep(200_000);
            }
        } catch (Throwable $e) {
            $process->signal(15);

            throw $e;
        }

        $result = $process->wait();
        $feed($process->latestErrorOutput());

        if (! $result->successful()) {
            throw new RuntimeException($this->describe(end($errors) ?: $result->errorOutput(), $result->exitCode()));
        }
    }

    /** A short reason a person can act on, out of what rclone wrote. */
    private function describe(string $error, ?int $code): string
    {
        return match (true) {
            $code === 127, str_contains($error, 'command not found') => 'rclone was not found on this server.',
            str_contains($error, 'InvalidAccessKeyId') => 'The access key ID is not known to this provider.',
            str_contains($error, 'SignatureDoesNotMatch') => 'The secret access key does not match (or the region is wrong).',
            str_contains($error, 'NoSuchBucket') => 'The bucket does not exist: create it first.',
            str_contains($error, 'AccessDenied'), str_contains($error, 'Forbidden'), str_contains($error, 'permission denied') => 'The account may not write there: check what it is allowed to do.',
            str_contains($error, 'unable to authenticate'), str_contains($error, 'no supported methods remain') => 'The server refused the user name, the password or the key.',
            str_contains($error, 'key mismatch') => 'The server answers with a different host key than the first time. If it was reinstalled, save the connection again.',
            str_contains($error, 'object not found'), str_contains($error, 'directory not found') => 'The file is not at the destination any more (not found).',
            str_contains($error, 'connection refused'), str_contains($error, 'i/o timeout'), str_contains($error, 'no such host') => 'Nothing answers there. Check the address and the port.',
            default => mb_strimwidth(trim((string) preg_replace(['/^\d{4}\/\d\d\/\d\d \d\d:\d\d:\d\d (?:ERROR|NOTICE|CRITICAL|Failed)\s*:?\s*/m', '/\s+/'], ['', ' '], $error)) ?: "rclone stopped with exit code {$code}.", 0, 300, '…'),
        };
    }

    private function binary(): string
    {
        return (string) config('mario.rclone', 'rclone');
    }
}
