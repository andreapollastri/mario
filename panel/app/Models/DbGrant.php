<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $db_user_id
 * @property int $database_id
 * @property string $scope
 */
#[Fillable(['db_user_id', 'database_id', 'scope'])]
class DbGrant extends Model
{
    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    /** @return BelongsTo<DbUser, $this> */
    public function dbUser(): BelongsTo
    {
        return $this->belongsTo(DbUser::class);
    }
}
