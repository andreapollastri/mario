<?php

namespace App\Models;

use App\Monitor\Finding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something the monitor found, for as long as it is there.
 *
 * @property int $id
 * @property int|null $database_id
 * @property string $source
 * @property string $kind
 * @property string $level
 * @property string $fingerprint
 * @property string $title
 * @property string $detail
 * @property string|null $advice
 * @property array<string, mixed>|null $data
 * @property int $times
 * @property Carbon $first_at
 * @property Carbon $last_at
 * @property Carbon|null $ignored_at
 * @property Carbon|null $resolved_at
 */
class Problem extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'times' => 'integer', 'first_at' => 'datetime', 'last_at' => 'datetime', 'ignored_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at')->whereNull('ignored_at');
    }

    /** @param  Builder<self>  $query */
    public function scopeWorstFirst(Builder $query): void
    {
        $query->orderByRaw("CASE level WHEN 'error' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END")->orderByDesc('last_at')->orderBy('id');
    }

    public function label(): string
    {
        return Finding::label($this->kind);
    }

    public function group(): string
    {
        return Finding::group($this->kind);
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id, 'database' => $this->database?->name, 'group' => $this->group(), 'kind' => $this->kind, 'level' => $this->level, 'title' => $this->title, 'detail' => $this->detail, 'advice' => $this->advice,
            'data' => $this->data === null ? null : (object) $this->data, 'times' => $this->times, 'first_at' => $this->first_at->toIso8601String(), 'last_at' => $this->last_at->toIso8601String(),
            'ignored' => $this->ignored_at !== null, 'resolved_at' => $this->resolved_at?->toIso8601String(),
        ];
    }
}
