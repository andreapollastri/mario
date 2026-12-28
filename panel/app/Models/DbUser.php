<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Somebody who signs in to MariaDB: one name and one password, and a scope on each database. On the
 * server it is an account for each network it may come from (App\MariaDb\AccountSync).
 *
 * @property int $id
 * @property string $name
 * @property string|null $note
 * @property string $password_hash
 * @property bool $require_tls
 * @property int|null $max_connections
 * @property float|null $max_statement_seconds
 * @property int|null $max_queries_per_hour
 * @property int|null $max_updates_per_hour
 * @property int|null $max_connections_per_hour
 * @property bool $locked
 * @property string|null $all_scope
 * @property int|null $owner_id
 * @property Carbon|null $password_changed_at
 */
#[Fillable(['name', 'note', 'password_hash', 'require_tls', 'max_connections', 'max_statement_seconds', 'max_queries_per_hour', 'max_updates_per_hour', 'max_connections_per_hour', 'locked', 'all_scope', 'owner_id', 'password_changed_at'])]
#[Hidden(['password_hash'])]
class DbUser extends Model
{
    use Audited;

    /** Names of the server and of Mario itself. */
    public const array RESERVED = ['root', 'mysql', 'mariadb', 'mariadb.sys', 'mario', 'public', 'debian-sys-maint', 'phpmyadmin'];

    public const string NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.-]{0,31}$/D';

    protected function casts(): array
    {
        return [
            'password_hash' => 'encrypted',
            'require_tls' => 'boolean',
            'max_connections' => 'integer',
            'max_statement_seconds' => 'float',
            'max_queries_per_hour' => 'integer',
            'max_updates_per_hour' => 'integer',
            'max_connections_per_hour' => 'integer',
            'locked' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'name';
    }

    public static function reserved(string $name): bool
    {
        $name = strtolower($name);

        return in_array($name, self::RESERVED, true) || str_starts_with($name, 'mario_') || str_starts_with($name, 'mario-');
    }

    /** @return HasMany<DbGrant, $this> */
    public function grants(): HasMany
    {
        return $this->hasMany(DbGrant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return list<string> */
    public function auditExcept(): array
    {
        return ['password_changed_at', 'owner_id'];
    }
}
