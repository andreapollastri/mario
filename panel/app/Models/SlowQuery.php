<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The slow runs of a query in one day.
 *
 * @property string $database
 * @property string $digest
 * @property string $shape
 * @property string $sample
 * @property int $calls
 * @property float $total_ms
 * @property float $max_ms
 */
class SlowQuery extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_at' => 'datetime', 'last_at' => 'datetime', 'calls' => 'integer', 'total_ms' => 'float', 'max_ms' => 'float', 'lock_ms' => 'float', 'rows_examined' => 'integer', 'rows_sent' => 'integer', 'rows_affected' => 'integer'];
    }
}
