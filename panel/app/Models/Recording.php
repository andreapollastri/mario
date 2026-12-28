<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Every statement of a database for a few minutes, and what they say about the application.
 *
 * @property int $id
 * @property int $database_id
 * @property int|null $task_id
 * @property int $seconds
 * @property bool $scheduled
 * @property int $statements
 * @property int $requests
 * @property float $total_ms
 * @property bool $truncated
 * @property list<array<string, mixed>>|null $queries
 * @property list<array<string, mixed>>|null $timeline
 * @property list<array<string, mixed>>|null $findings
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class Recording extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['scheduled' => 'boolean', 'truncated' => 'boolean', 'queries' => 'array', 'timeline' => 'array', 'findings' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'total_ms' => 'float'];
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function toApi(bool $whole = false): array
    {
        return [
            'id' => $this->id, 'seconds' => $this->seconds, 'scheduled' => $this->scheduled, 'statements' => $this->statements, 'requests' => $this->requests,
            'total_ms' => round($this->total_ms, 3), 'truncated' => $this->truncated, 'problems' => count($this->findings ?? []),
            'started_at' => $this->started_at?->toIso8601String(), 'finished_at' => $this->finished_at?->toIso8601String(),
        ] + ($whole ? ['findings' => $this->findings ?? [], 'queries' => $this->queries ?? [], 'busiest_requests' => $this->timeline ?? []] : []);
    }
}
