<?php

namespace App\Models;

use App\Audit\Audited;
use App\Support\Providers;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Another place: a MariaDB or MySQL server (transfers, mirrors), an S3 bucket or an SFTP folder (the
 * copies that leave this server). A server is kept in `endpoint` as mysql://host:port or
 * sftp://host:port; for S3 `path` is the bucket, with a folder if there is one.
 *
 * @property int $id
 * @property string $name
 * @property string $provider
 * @property string|null $endpoint
 * @property string|null $region
 * @property string|null $username
 * @property string|null $secret
 * @property string|null $path
 * @property bool $path_style
 * @property string|null $tls
 * @property string|null $host_key
 * @property string|null $crypt_password
 * @property Carbon|null $checked_at
 * @property string|null $check_error
 */
#[Fillable(['name', 'provider', 'endpoint', 'region', 'username', 'secret', 'path', 'path_style', 'tls', 'host_key', 'crypt_password'])]
#[Hidden(['username', 'secret', 'crypt_password', 'host_key'])]
class Connection extends Model
{
    use Audited;

    public const array TLS = [
        'verify' => 'Encrypted, certificate checked',
        'encrypt' => 'Encrypted, any certificate',
        'off' => 'Not encrypted',
    ];

    protected function casts(): array
    {
        return [
            'username' => 'encrypted',
            'secret' => 'encrypted',
            'crypt_password' => 'encrypted',
            'path_style' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeServers(Builder $query): void
    {
        $query->whereIn('provider', ['mariadb', 'mysql']);
    }

    /** @param Builder<self> $query */
    public function scopeDestinations(Builder $query): void
    {
        $query->whereNotIn('provider', ['mariadb', 'mysql']);
    }

    /** database | s3 | sftp */
    public function kind(): string
    {
        return Providers::kind($this->provider);
    }

    public function isServer(): bool
    {
        return $this->kind() === 'database';
    }

    public function providerLabel(): string
    {
        return Providers::label($this->provider);
    }

    public function host(): string
    {
        return trim((string) parse_url((string) $this->endpoint, PHP_URL_HOST), '[]');
    }

    public function port(): int
    {
        return (int) (parse_url((string) $this->endpoint, PHP_URL_PORT) ?: match ($this->kind()) {
            'database' => 3306, 'sftp' => 22, default => 443,
        });
    }

    public function usesPrivateKey(): bool
    {
        return str_starts_with(ltrim((string) $this->secret), '-----BEGIN');
    }

    /** The region S3 requests are signed for: the one typed in, or the provider's default. */
    public function signingRegion(): string
    {
        return $this->region ?: Providers::get($this->provider)['default_region'];
    }

    /** Where it points, for lists. */
    /** @return HasMany<Mirror, $this> the mirrors of databases of this server */
    public function mirrors(): HasMany
    {
        return $this->hasMany(Mirror::class);
    }

    /** @return HasMany<Sync, $this> */
    public function syncs(): HasMany
    {
        return $this->hasMany(Sync::class);
    }

    public function location(): string
    {
        return match ($this->kind()) {
            'database' => $this->host().':'.$this->port(),
            'sftp' => $this->username.'@'.$this->host().($this->path ? ':'.$this->path : ''),
            default => $this->path.' on '.($this->endpoint ? parse_url($this->endpoint, PHP_URL_HOST) : 'AWS '.$this->signingRegion()),
        };
    }

    public function encrypts(): bool
    {
        return filled($this->crypt_password);
    }

    /** Null until the first check, then whether the last one went well. */
    public function reachable(): ?bool
    {
        return $this->checked_at === null ? null : $this->check_error === null;
    }

    /**
     * As the API returns it: secrets never leave the server.
     *
     * @return array<string, mixed>
     */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'provider' => $this->provider,
            'kind' => $this->kind(),
            'location' => $this->location(),
            'endpoint' => $this->endpoint,
            'region' => $this->region,
            'path' => $this->path,
            'tls' => $this->tls,
            'encrypted_copies' => $this->encrypts(),
            'checked_at' => $this->checked_at?->toIso8601String(),
            'error' => $this->check_error,
        ];
    }

    /** @return list<string> */
    public function auditExcept(): array
    {
        return ['checked_at', 'check_error'];
    }
}
