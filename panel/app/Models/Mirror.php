<?php

namespace App\Models;

use App\Audit\Audited;
use App\Support\RuleSchedule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A database only Mario writes to, refreshed on a schedule from another one: of this server, or of
 * another MariaDB or MySQL server. Every run keeps its copy, so the mirror has a history.
 *
 * @property int $id
 * @property int $database_id
 * @property int|null $source_id
 * @property int|null $connection_id
 * @property string|null $remote_database
 * @property bool $anonymize
 * @property list<array{every: string, at: string, day?: int, keep_days: int, keep_hours?: int}> $rules
 * @property bool $enabled
 * @property Carbon|null $last_due_at
 * @property string $status
 * @property string|null $message
 * @property Carbon|null $refreshed_at
 * @property Carbon|null $frozen_at
 * @property string|null $frozen_reason
 */
#[Fillable(['database_id', 'source_id', 'connection_id', 'remote_database', 'anonymize', 'rules', 'enabled', 'last_due_at'])]
class Mirror extends Model
{
    use Audited;

    public const array DEFAULT_RULES = [['every' => 'daily', 'at' => '04:00', 'keep_days' => 14]];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'anonymize' => 'boolean',
            'enabled' => 'boolean',
            'last_due_at' => 'datetime',
            'refreshed_at' => 'datetime',
            'frozen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    /** @return BelongsTo<Database, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Database::class, 'source_id');
    }

    /** @return BelongsTo<Connection, $this> */
    public function remote(): BelongsTo
    {
        return $this->belongsTo(Connection::class, 'connection_id');
    }

    public function frozen(): bool
    {
        return $this->frozen_at !== null;
    }

    /**
     * How it is, in a word.
     *
     * @return array{label: string, badge: string}
     */
    public function state(): array
    {
        [$label, $badge] = match (true) {
            $this->frozen() => ['Frozen: decide', 'badge-danger'],
            $this->status === 'running' => ['Refreshing', 'badge-muted'],
            $this->connection_id === null && $this->source_id === null => ['Its source is gone', 'badge-danger'],
            $this->status === 'failed' => ['Last refresh failed', 'badge-danger'],
            $this->refreshed_at === null => ['Not filled yet', 'badge-muted'],
            ! $this->enabled => ['Schedule off', 'badge-warn'],
            default => ['Up to date', 'badge-ok'],
        };

        return ['label' => $label, 'badge' => $badge];
    }

    public function next(): ?Carbon
    {
        return RuleSchedule::nextOf($this->enabled && ! $this->frozen() ? $this->rules : []);
    }

    /** "shop", or "shop on Old server". */
    public function sourceLabel(): string
    {
        if ($this->connection_id !== null) {
            return $this->remote_database.' on '.($this->remote?->name ?? 'a deleted connection');
        }

        return $this->source?->name ?? 'a deleted database';
    }

    /** @return list<string> */
    public function auditExcept(): array
    {
        return ['last_due_at', 'status', 'message', 'refreshed_at'];
    }
}
