<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $sql
 */
#[Fillable(['database_id', 'user_id', 'name', 'sql'])]
class SavedQuery extends Model {}
