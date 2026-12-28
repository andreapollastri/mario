<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * What one column becomes in an anonymized copy, when an admin chose something other than the default.
 *
 * @property string $table_name
 * @property string $column_name
 * @property string $formatter
 */
#[Fillable(['table_name', 'column_name', 'formatter'])]
class MaskRule extends Model {}
