<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Model;

/**
 * A choice of the panel that is not of one database.
 *
 * @property string $key
 * @property array<string, mixed>|null $value
 */
class PanelSetting extends Model
{
    use Audited;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /** @return array<string, mixed> */
    public static function read(string $key): array
    {
        return self::query()->find($key)->value ?? [];
    }

    /** @param  array<string, mixed>  $value */
    public static function write(string $key, array $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
