<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An account that lost its access but is still the definer of a view, a routine, a trigger or an
 * event: locked and without rights, dropped when nothing refers to it any more.
 *
 * @property string $user
 * @property string $host
 */
#[Fillable(['user', 'host'])]
class RetiredAccount extends Model {}
