<?php

namespace App\Models;

use App\MariaDb\Networks;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * A token of the API with limits of its own: read only or read and write, the addresses it works
 * from, the databases it reaches, the day it ends.
 *
 * @property list<string>|null $networks
 * @property list<string>|null $databases
 * @property int|null $per_minute
 * @property string|null $last_used_ip
 * @property Carbon|null $expires_at
 */
class PersonalAccessToken extends SanctumToken
{
    protected $table = 'personal_access_tokens';

    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'networks', 'databases', 'per_minute', 'last_used_ip'];

    protected function casts(): array
    {
        return [
            'abilities' => 'json',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'networks' => 'array',
            'databases' => 'array',
            'per_minute' => 'integer',
        ];
    }

    public function writes(): bool
    {
        return $this->can('write');
    }

    public function worksFrom(?string $ip): bool
    {
        return $this->networks === null || $this->networks === [] || ($ip !== null && Networks::contains($this->networks, $ip));
    }

    public function reaches(string $database): bool
    {
        return $this->databases === null || $this->databases === [] || in_array($database, $this->databases, true);
    }

    public function limitedToDatabases(): bool
    {
        return $this->databases !== null && $this->databases !== [];
    }
}
