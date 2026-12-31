<?php

namespace App\Models;

use App\Access\DbUserAccess;
use App\Support\Format;
use App\Tasks\TaskStates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something that takes time. Whoever asks for it gets this row at once; a job in the queue
 * (App\Jobs\RunTask) does it, and every page reads how it goes from here.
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
 * @property int|null $pid
 * @property int $attempt
 * @property int|null $retry_of
 * @property Carbon|null $run_after
 * @property Carbon|null $queued_at
 * @property Carbon|null $created_at
 * @property Carbon|null $started_at
 * @property Carbon|null $heartbeat_at
 * @property Carbon|null $cancel_requested_at
 * @property Carbon|null $finished_at
 */
#[Fillable(['kind', 'database_id', 'database_name', 'sync_id', 'user_id', 'input', 'output', 'status', 'step', 'message', 'attempt', 'retry_of', 'run_after'])]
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
        'download' => 'Download',
        'rows' => 'CSV import',
        'maintain' => 'Table maintenance',
        'checkup' => 'Checkup',
        'discover' => 'Search for copies',
        'expire' => 'Clean-up of old copies',
    ];

    /** The kinds together, as the Activity page filters them. */
    public const array GROUPS = [
        'backups' => ['Backups', ['backup', 'verify', 'upload', 'discover', 'expire']],
        'restores' => ['Restores', ['restore']],
        'mirrors' => ['Mirrors', ['mirror']],
        'transfers' => ['Transfers', ['import', 'export']],
        'files' => ['Duplicates and files', ['copy', 'download', 'rows']],
        'checks' => ['Checks', ['record', 'checkup', 'maintain']],
    ];

    /** They only look: they have a worker of their own, and keep no copy waiting. */
    public const array LIGHT = ['record', 'checkup'];

    /** The queues, one for each program of config/supervisor.conf. */
    public const string COPIES = 'copies';

    public const string MONITOR = 'monitor';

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
            'attempt' => 'integer',
            'run_after' => 'datetime',
            'queued_at' => 'datetime',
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
     * Waiting for a worker now, not for a later time.
     *
     * @param  Builder<self>  $query
     */
    public function scopeDue(Builder $query): void
    {
        $query->where('status', self::PENDING)->where(fn (Builder $query) => $query->whereNull('run_after')->orWhere('run_after', '<=', now()));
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

    public function isLight(): bool
    {
        return in_array($this->kind, self::LIGHT, true);
    }

    public function queue(): string
    {
        return $this->isLight() ? self::MONITOR : self::COPIES;
    }

    /** Who asked for it: a person, or Mario by itself. */
    public function asker(): string
    {
        return match (true) {
            $this->user !== null => $this->user->name,
            $this->sync_id !== null => 'Recurring transfer',
            default => 'On schedule',
        };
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

    /** For the lists: "12s", "<1s" for what took no time worth counting, "—" for what never started. */
    public function took(): string
    {
        return match ($seconds = $this->seconds()) {
            null => '—',
            0 => '<1s',
            default => Format::duration($seconds),
        };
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
            'rows', 'maintain' => $name.'.'.($input['table'] ?? '?'),
            'checkup' => $this->database_name ?? 'Every database',
            'discover' => (string) ($input['connection_name'] ?? '—'),
            'expire' => $this->database_name ?? 'Every database',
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
            'text' => app(TaskStates::class)->text($this),
            'message' => $this->message,
            'bytes_done' => $this->bytes_done,
            'bytes_total' => $this->bytes_total,
            'percent' => $this->percent(),
            'attempt' => $this->attempt ?? 1,
            'retry_of' => $this->retry_of,
            'run_after' => $this->run_after?->toIso8601String(),
            // Where a file is on the server is nobody's business.
            'output' => $this->output === null ? null : (object) array_diff_key($this->output, ['path' => 1]),
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
