<?php

namespace App\Models;

use App\Audit\Audited;
use App\Support\Intervals;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An import or an export that repeats on an interval.
 *
 * @property int $id
 * @property int $database_id
 * @property int $connection_id
 * @property string $direction
 * @property string $remote_database
 * @property bool $anonymize
 * @property bool $tables_only
 * @property int $interval_minutes
 * @property bool $enabled
 * @property Carbon|null $next_run_at
 */
#[Fillable(['database_id', 'connection_id', 'direction', 'remote_database', 'anonymize', 'tables_only', 'interval_minutes', 'enabled', 'next_run_at', 'created_by'])]
class Sync extends Model
{
    use Audited;

    protected function casts(): array
    {
        return [
            'anonymize' => 'boolean',
            'tables_only' => 'boolean',
            'enabled' => 'boolean',
            'interval_minutes' => 'integer',
            'next_run_at' => 'datetime',
        ];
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

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** "shop", or "shop on Old server": where the data comes from. */
    public function from(): string
    {
        return $this->direction === 'import' ? $this->there() : $this->here();
    }

    /** What every run replaces. */
    public function to(): string
    {
        return $this->direction === 'import' ? $this->here() : $this->there();
    }

    private function here(): string
    {
        return $this->database->name ?? 'a deleted database';
    }

    private function there(): string
    {
        return $this->remote_database.' on '.($this->remote->name ?? 'a deleted connection');
    }

    public function intervalLabel(): string
    {
        return Intervals::label($this->interval_minutes);
    }

    /** @return list<string> */
    public function auditExcept(): array
    {
        return ['next_run_at', 'created_by'];
    }
}
