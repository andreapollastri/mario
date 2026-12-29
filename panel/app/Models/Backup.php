<?php

namespace App\Models;

use App\Copies\BackupStore;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A copy of a database: a compressed SQL dump on this server, on an S3 or SFTP destination, or both.
 *
 * @property int $id
 * @property int|null $database_id
 * @property string $database_name
 * @property string $kind
 * @property string|null $path
 * @property int $size
 * @property int $raw_size
 * @property string|null $sha256
 * @property array<string, int>|null $manifest
 * @property string|null $note
 * @property bool $pinned
 * @property bool $anonymized
 * @property int|null $connection_id
 * @property string|null $remote_path
 * @property string|null $remote_error
 * @property Carbon|null $remote_expires_at
 * @property Carbon|null $verified_at
 * @property string|null $verify_error
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
#[Fillable(['database_id', 'database_name', 'kind', 'path', 'size', 'raw_size', 'sha256', 'manifest', 'note', 'pinned', 'anonymized', 'connection_id', 'remote_path', 'remote_error', 'remote_expires_at', 'verified_at', 'verify_error', 'expires_at', 'created_by'])]
class Backup extends Model
{
    public const array KINDS = [
        'manual' => 'By hand',
        'scheduled' => 'Scheduled',
        'mirror' => 'Mirror run',
        'safety' => 'Before a restore',
        'upload' => 'Uploaded',
        'found' => 'Found at a destination',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'raw_size' => 'integer',
            'manifest' => 'array',
            'pinned' => 'boolean',
            'anonymized' => 'boolean',
            'remote_expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (Backup $backup): void {
            if ($backup->path !== null) {
                app(BackupStore::class)->remove($backup->path);
            }
        });
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    /** @return BelongsTo<Connection, $this> */
    public function remote(): BelongsTo
    {
        return $this->belongsTo(Connection::class, 'connection_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The file is on this server (it may also be on the destination). */
    public function isLocal(): bool
    {
        return $this->path !== null;
    }

    public function isRemote(): bool
    {
        return $this->remote_path !== null;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function rows(): ?int
    {
        return $this->manifest === null ? null : array_sum($this->manifest);
    }

    public function fileName(): string
    {
        $extension = preg_match('/\.(?:sql|zip)$/', (string) ($this->path ?? $this->remote_path), $match) === 1 ? $match[0] : '.sql.gz';

        return $this->database_name.'-'.$this->created_at?->format('Y-m-d-His').($this->anonymized ? '-anonymized' : '').$extension;
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'database' => $this->database_name,
            'kind' => $this->kind,
            'file_name' => $this->fileName(),
            'size' => $this->size,
            'raw_size' => $this->raw_size,
            'rows' => $this->rows(),
            'sha256' => $this->sha256,
            'note' => $this->note,
            'anonymized' => $this->anonymized,
            'pinned' => $this->pinned,
            'local' => $this->isLocal(),
            'remote' => $this->isRemote() ? ['connection_id' => $this->connection_id, 'connection' => $this->remote?->name, 'path' => $this->remote_path, 'expires_at' => $this->remote_expires_at?->toIso8601String()] : null,
            'remote_error' => $this->remote_error,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verify_error' => $this->verify_error,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
