<?php

namespace App\Models;

use App\Audit\Audited;
use App\MariaDb\Networks;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A MariaDB database Mario looks after: who can reach it and from where.
 *
 * @property int $id
 * @property string $name
 * @property string|null $note
 * @property string $kind
 * @property string $access
 * @property int|null $size_limit
 * @property bool $over_limit
 * @property int|null $size
 * @property int|null $tables_count
 * @property int|null $rows_count
 * @property Carbon|null $measured_at
 * @property string $mask_locale
 */
#[Fillable(['name', 'note', 'kind', 'access', 'size_limit', 'mask_locale', 'created_by', 'alerts', 'max_query_seconds', 'max_idle_transaction_seconds', 'record_every_hours'])]
class Database extends Model
{
    use Audited, HasFactory;

    public const string KIND_DATABASE = 'database';

    public const string KIND_MIRROR = 'mirror';

    /** From anywhere, from the listed networks, or from this server only. */
    public const string ACCESS_ANY = 'any';

    public const string ACCESS_LIST = 'list';

    public const string ACCESS_NONE = 'none';

    public const array ACCESS = [
        self::ACCESS_LIST => 'Only these addresses',
        self::ACCESS_NONE => 'Only this server',
        self::ACCESS_ANY => 'Anywhere',
    ];

    /** What Laravel's default connection sets: other words people cannot use for a database. */
    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9_-]{0,62}$/D';

    protected function casts(): array
    {
        return [
            'size_limit' => 'integer',
            'over_limit' => 'boolean',
            'size' => 'integer',
            'tables_count' => 'integer',
            'rows_count' => 'integer',
            'measured_at' => 'datetime',
            'alerts' => 'array',
            'max_query_seconds' => 'integer',
            'max_idle_transaction_seconds' => 'integer',
            'record_every_hours' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'name';
    }

    /** @return HasMany<DatabaseNetwork, $this> */
    public function networks(): HasMany
    {
        return $this->hasMany(DatabaseNetwork::class);
    }

    /** Whether MariaDB lets this address in, before it looks at who is asking. */
    public function lets(string $ip): bool
    {
        return in_array($ip, ['127.0.0.1', '::1'], true)
            || $this->access === self::ACCESS_ANY
            || ($this->access === self::ACCESS_LIST && Networks::contains($this->networks->pluck('network'), $ip));
    }

    /** @return HasMany<DbGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(DbGrant::class);
    }

    /** @return HasMany<MaskRule, $this> */
    public function maskRules(): HasMany
    {
        return $this->hasMany(MaskRule::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'database_members')->withPivot('role')->withTimestamps();
    }

    /** @return HasOne<BackupPlan, $this> */
    public function plan(): HasOne
    {
        return $this->hasOne(BackupPlan::class);
    }

    /** @return HasOne<Mirror, $this> the settings of this database, when it is itself a mirror */
    public function mirror(): HasOne
    {
        return $this->hasOne(Mirror::class);
    }

    /** @return HasMany<Mirror, $this> the mirrors made from this database */
    public function mirrors(): HasMany
    {
        return $this->hasMany(Mirror::class, 'source_id');
    }

    /** @return HasMany<Backup, $this> */
    public function backups(): HasMany
    {
        return $this->hasMany(Backup::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<SavedQuery, $this> */
    public function queries(): HasMany
    {
        return $this->hasMany(SavedQuery::class);
    }

    /** @return HasMany<Recording, $this> */
    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    /** @return HasMany<Problem, $this> */
    public function problems(): HasMany
    {
        return $this->hasMany(Problem::class);
    }

    public function isMirror(): bool
    {
        return $this->kind === self::KIND_MIRROR;
    }

    /** The share of the size limit in use, or null without a limit. */
    public function limitPercent(): ?float
    {
        return $this->size_limit === null || $this->size_limit <= 0 || $this->size === null
            ? null
            : $this->size / $this->size_limit * 100;
    }

    /** The access of the database in a few words: "3 addresses", "Anywhere", "This server only". */
    public function accessLabel(): string
    {
        return match ($this->access) {
            self::ACCESS_ANY => 'Anywhere',
            self::ACCESS_LIST => ($n = $this->networks_count ?? $this->networks()->count()) === 1 ? '1 address' : $n.' addresses',
            default => 'This server only',
        };
    }

    /** @return list<string> */
    public function auditExcept(): array
    {
        return ['size', 'tables_count', 'rows_count', 'measured_at', 'over_limit', 'created_by', 'recorded_at'];
    }
}
