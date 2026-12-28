<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An address or a network a database can be reached from.
 *
 * @property string $network
 * @property string|null $note
 */
#[Fillable(['network', 'note'])]
class DatabaseNetwork extends Model
{
    /** @return BelongsTo<Database, $this> */
    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }
}
