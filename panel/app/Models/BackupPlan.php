<?php

namespace App\Models;

use App\Audit\Audited;
use App\Support\RuleSchedule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * When a database is copied, how long copies stay here, and the S3 or SFTP place they also go to.
 *
 * @property list<array{every: string, at: string, day?: int, keep_days: int, keep_hours?: int}> $rules
 * @property bool $enabled
 * @property bool $verify
 * @property int|null $connection_id
 * @property int|null $remote_keep_days
 * @property bool $keep_local
 * @property Carbon|null $last_due_at
 */
#[Fillable(['rules', 'enabled', 'verify', 'connection_id', 'remote_keep_days', 'keep_local', 'last_due_at'])]
class BackupPlan extends Model
{
    use Audited;

    public const array DEFAULT_RULES = [['every' => 'daily', 'at' => '03:00', 'keep_days' => 7]];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'enabled' => 'boolean',
            'verify' => 'boolean',
            'remote_keep_days' => 'integer',
            'keep_local' => 'boolean',
            'last_due_at' => 'datetime',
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

    public function next(): ?Carbon
    {
        return RuleSchedule::nextOf($this->enabled ? $this->rules : []);
    }

    /** @return list<string> */
    public function auditExcept(): array
    {
        return ['last_due_at'];
    }
}
