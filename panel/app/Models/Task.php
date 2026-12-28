<?php

namespace App\Models;

use App\Access\DbUserAccess;
use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that takes time, run on its own by `php artisan mario:task <id>`.
 *
 * @property int $id
 * @property string $kind
 * @property int|null $database_id
 * @property string|null $database_name
 * @property int|null $sync_id
 * @property int|null $user_id
 * @property array<string, mixed> $input
 * @property array<string, mixed>|null $output
 * @property string $status
 * @property string|null $step
 * @property string|null $message
 * @property int $bytes_done
 * @property int|null $bytes_total
 * @property list<string>|null $log
 * @property Carbon|null $started_at
 * @property Carbon|null $heartbeat_at
 * @property Carbon|null $cancel_requested_at
 * @property Carbon|null $finished_at
 */
#[Fillable(['kind', 'database_id', 'database_name', 'sync_id', 'user_id', 'input', 'output', 'status', 'step', 'message'])]
class Task extends Model
{
    public const string PENDING = 'pending';

    public const string RUNNING = 'running';

    public const string COMPLETED = 'completed';

    public const string FAILED = 'failed';

    public const string CANCELLED = 'cancelled';

    public const array KINDS = [
        'backup' => 'Backup',
        'restore' => 'Restore',
        'verify' => 'Backup check',
        'upload' => 'Copy to a destination',
        'mirror' => 'Mirror refresh',
        'copy' => 'Duplicate',
        'import' => 'Import',
        'export' => 'Export',
        'record' => 'Recording',
    ];

    /** A running task reports every few seconds; silent for this long, it lost its process. */
    public const int STALE_AFTER_SECONDS = 300;

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'output' => 'array',
            'log' => 'array',
            'bytes_done' => 'integer',
            'bytes_total' => 'integer',
            'launched_at' => 'datetime',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    /** @return BelongsTo<Sync, $this> */
    public function sync(): BelongsTo
    {
        return $this->belongsTo(Sync::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [self::PENDING, self::RUNNING]);
    }

    /**
     * The tasks somebody sees: those of the databases they manage, and the ones they asked for.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->isAdmin(), fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('user_id', $user->id)
            ->orWhereIn('database_id', app(DbUserAccess::class)->managed($user))));
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::PENDING, self::RUNNING], true);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING => 'Waiting',
            self::RUNNING => $this->cancel_requested_at !== null ? 'Stopping' : 'Running',
            self::COMPLETED => 'Done',
            self::FAILED => 'Failed',
            default => 'Stopped',
        };
    }

    /** "120 MB of 1.2 GB" */
    public function progressLabel(): string
    {
        return $this->bytes_done === 0 ? '' : Format::bytes($this->bytes_done).($this->bytes_total === null ? '' : ' of '.Format::bytes($this->bytes_total));
    }

    public function percent(): ?int
    {
        return $this->bytes_total === null || $this->bytes_total <= 0
            ? null
            : (int) min(100, floor($this->bytes_done / $this->bytes_total * 100));
    }

    public function seconds(): ?int
    {
        return $this->started_at === null ? null : (int) $this->started_at->diffInSeconds($this->finished_at ?? now());
    }

    /** What it works on, for lists: "shop", "shop → shop_staging", "shop ← Old server". */
    public function subject(): string
    {
        $name = $this->database_name ?? '—';
        $input = $this->input;

        return match ($this->kind) {
            'copy' => $name.' → '.($input['to'] ?? '?'),
            'import' => $name.' ← '.($input['remote_database'] ?? '?').' on '.($input['connection_name'] ?? '?'),
            'export' => $name.' → '.($input['remote_database'] ?? '?').' on '.($input['connection_name'] ?? '?'),
            'restore' => ($input['from'] ?? $name) !== $name ? $name.' ← '.$input['from'] : $name,
            default => $name,
        };
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'database' => $this->database_name,
            'status' => $this->status,
            'step' => $this->step,
            'message' => $this->message,
            'bytes_done' => $this->bytes_done,
            'bytes_total' => $this->bytes_total,
            'percent' => $this->percent(),
            'output' => $this->output === null ? null : (object) $this->output,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
