<?php

namespace App\Copies;

use App\Anonymize\Anonymizer;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\DumpFile;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Models\Connection;
use App\Models\Database;
use App\Models\User;
use App\Support\Retention;
use App\Tasks\Progress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Copies of databases: made here, sent to S3 or SFTP, fetched back, and removed when their time is up.
 */
class Backups
{
    public function __construct(
        private Dumper $dumper,
        private BackupStore $store,
        private Destination $destination,
    ) {}

    /**
     * @param  array{kind: string, keep_days?: ?int, keep_hours?: ?int, note?: ?string, user?: ?User}  $options
     */
    public function make(Database $database, Endpoint $source, array $options, ?Anonymizer $anonymizer, Progress $progress): Backup
    {
        $previous = $database->backups()->latest('id')->first();
        $this->store->ensureRoom((int) (($previous->size ?? $database->size ?? 0) * 1.2));

        $path = $this->store->name($database->name);
        $progress->step($anonymizer === null ? 'Copying the database' : 'Copying the database, without personal data', $previous?->raw_size);
        $file = $this->dumper->dump($source, $this->store->create($path), $progress->callback(), $anonymizer);

        return $this->record($database, $path, $file, $options + ['anonymized' => $anonymizer !== null]);
    }

    /** @param  array{kind: string, keep_days?: ?int, keep_hours?: ?int, note?: ?string, user?: ?User, anonymized?: bool}  $options */
    public function record(Database $database, string $path, DumpFile $file, array $options): Backup
    {
        $hours = $options['keep_hours'] ?? (isset($options['keep_days']) ? (int) $options['keep_days'] * 24 : null);

        return Backup::query()->create([
            'database_id' => $database->id,
            'database_name' => $database->name,
            'kind' => $options['kind'],
            'path' => $path,
            'size' => $file->size,
            'raw_size' => $file->rawSize,
            'sha256' => $file->sha256,
            'manifest' => $file->manifest === [] ? null : $file->manifest,
            'note' => $options['note'] ?? null,
            'anonymized' => $options['anonymized'] ?? false,
            'expires_at' => $hours === null ? null : Retention::until((int) $hours),
            'created_by' => ($options['user'] ?? null)?->id,
        ]);
    }

    /**
     * Send a copy to its S3 or SFTP destination, with a small file beside it that says what it is: a new
     * server can find the copies there and restore them.
     */
    public function upload(Backup $backup, Connection $connection, ?int $keepDays, Progress $progress): void
    {
        if ($backup->path === null) {
            throw new EngineException('This copy is not on this server: it cannot be sent anywhere.');
        }

        $path = $backup->remote_path ?? $backup->path;
        $progress->step("Sending the copy to {$connection->name}", $backup->size);

        try {
            $this->destination->put($connection, $this->store->absolute($backup->path), $path, $progress->callback());
            $this->destination->write($connection, $path.'.json', (string) json_encode([
                'mario' => 1,
                'database' => $backup->database_name,
                'kind' => $backup->kind,
                'created_at' => $backup->created_at?->toIso8601String(),
                'size' => $backup->size,
                'raw_size' => $backup->raw_size,
                'sha256' => $backup->sha256,
                'anonymized' => $backup->anonymized,
                'note' => $backup->note,
                'manifest' => $backup->manifest,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {
            $backup->forceFill(['connection_id' => $connection->id, 'remote_error' => mb_strimwidth($e->getMessage(), 0, 480, '…')])->save();

            throw $e;
        }

        $backup->forceFill([
            'connection_id' => $connection->id,
            'remote_path' => $path,
            'remote_error' => null,
            'remote_expires_at' => $keepDays === null ? null : Carbon::now()->addDays($keepDays),
        ])->save();
    }

    /**
     * The file of a copy on this server, fetched from its destination when it is only there.
     *
     * @template T
     *
     * @param  callable(string $path): T  $use
     * @return T
     */
    public function withFile(Backup $backup, Progress $progress, callable $use): mixed
    {
        if ($backup->path !== null) {
            $path = $this->store->absolute($backup->path);
            if (! is_file($path)) {
                throw new EngineException('The file of this copy is not on the server any more.');
            }

            return $use($path);
        }

        if ($backup->remote_path === null || $backup->remote === null) {
            throw new EngineException('The file of this copy is gone.');
        }

        $this->store->ensureRoom($backup->size);
        $temporary = $this->store->temporary();

        try {
            $progress->step("Fetching the copy from {$backup->remote->name}", $backup->size);
            $this->destination->get($backup->remote, $backup->remote_path, $temporary, $progress->callback());

            if ($backup->sha256 !== null && hash_file('sha256', $temporary) !== $backup->sha256) {
                throw new EngineException('The copy at the destination is not the one that was sent: its SHA-256 is different.');
            }

            return $use($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * Look for copies made by Mario at a destination, this server's or another one's, and list the ones
     * the panel does not know.
     *
     * @return int how many were found
     */
    public function discover(Connection $connection): int
    {
        $known = Backup::query()->where('connection_id', $connection->id)->whereNotNull('remote_path')->pluck('remote_path')->flip();
        $files = $this->destination->files($connection, '*.sql.gz*');
        $notes = array_filter(array_column($files, 'path'), fn (string $path): bool => str_ends_with($path, '.json'));
        $found = 0;

        foreach ($files as $file) {
            if (! str_ends_with($file['path'], '.sql.gz') || isset($known[$file['path']])) {
                continue;
            }

            $about = in_array($file['path'].'.json', $notes, true) ? (array) json_decode($this->destination->read($connection, $file['path'].'.json'), true) : [];
            $name = (string) ($about['database'] ?? strstr($file['path'].'/', '/', true));
            $backup = new Backup([
                'database_id' => Database::query()->where('name', $name)->value('id'),
                'database_name' => mb_substr($name, 0, 64),
                'kind' => 'found',
                'size' => $file['size'],
                'raw_size' => (int) ($about['raw_size'] ?? 0),
                'sha256' => $about['sha256'] ?? null,
                'manifest' => is_array($about['manifest'] ?? null) ? $about['manifest'] : null,
                'anonymized' => (bool) ($about['anonymized'] ?? false),
                'note' => $about['note'] ?? null,
                'connection_id' => $connection->id,
                'remote_path' => $file['path'],
            ]);
            $backup->created_at = Carbon::parse($about['created_at'] ?? $file['modified']);
            $backup->save();
            $found++;
        }

        return $found;
    }

    public function delete(Backup $backup): void
    {
        $this->deleteRemote($backup);
        $backup->delete();
    }

    /**
     * What is past its time, here or at its destination. The copies of a frozen mirror stay until
     * somebody has looked at it; the last good copy of a schedule always stays.
     *
     * @return Collection<int, Backup>
     */
    public function expired(): Collection
    {
        $frozen = Database::query()->whereHas('mirror', fn ($query) => $query->whereNotNull('frozen_at'))->pluck('id')->all();

        return Backup::query()->where('pinned', false)
            ->where(fn ($query) => $query->whereNull('database_id')->orWhereNotIn('database_id', $frozen))
            ->where(fn ($query) => $query
                ->where(fn ($local) => $local->whereNotNull('path')->where('expires_at', '<', now()))
                ->orWhere(fn ($remote) => $remote->whereNotNull('remote_path')->where('remote_expires_at', '<', now())))
            ->get()->reject($this->isLast(...))->values();
    }

    /**
     * Remove what expired, here and at the destinations.
     *
     * @return array{copies: int, bytes: int, failed: int} bytes: the room made on this server
     */
    public function expire(): array
    {
        $done = ['copies' => 0, 'bytes' => 0, 'failed' => 0];

        foreach ($this->expired() as $backup) {
            try {
                if ($backup->remote_path !== null && $backup->remote_expires_at?->isPast()) {
                    $this->deleteRemote($backup);
                }
                if ($backup->path !== null && $backup->expires_at?->isPast()) {
                    $this->dropLocal($backup);
                    $done['bytes'] += $backup->size;
                }
                if ($backup->path === null && $backup->remote_path === null) {
                    $backup->delete();
                }
                $done['copies']++;
            } catch (Throwable $e) {
                $backup->forceFill(['remote_error' => mb_strimwidth($e->getMessage(), 0, 480, '…')])->save();
                $done['failed']++;
            }
        }
        $this->sweep();

        return $done;
    }

    /** Files only a task that is over needed. */
    public function sweep(): void
    {
        $this->store->sweep();
    }

    /** The file leaves this server; the copy at the destination stays. */
    public function dropLocal(Backup $backup): void
    {
        if ($backup->path !== null) {
            $this->store->remove($backup->path);
            $backup->forceFill(['path' => null, 'expires_at' => null])->save();
        }
    }

    private function deleteRemote(Backup $backup): void
    {
        if ($backup->remote_path !== null && $backup->remote !== null) {
            $this->destination->delete($backup->remote, $backup->remote_path);
            $this->destination->delete($backup->remote, $backup->remote_path.'.json');
        }
        $backup->forceFill(['remote_path' => null, 'remote_expires_at' => null])->save();
    }

    private function isLast(Backup $backup): bool
    {
        return in_array($backup->kind, ['scheduled', 'mirror'], true)
            && ! Backup::query()->where('database_name', $backup->database_name)->where('kind', $backup->kind)->where('id', '>', $backup->id)->exists();
    }
}
