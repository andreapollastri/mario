<?php

namespace App\Copies;

use App\Models\Connection;
use App\Support\Providers;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The fields of a connection, validated the same way for the form of the panel and for the API.
 */
final class ConnectionInput
{
    /**
     * @return array<string, mixed>
     */
    public static function validate(Request $request, ?Connection $connection = null): array
    {
        $request->validate(['provider' => ['required', Rule::in(Providers::ids())]]);
        $provider = (string) $request->input('provider');

        if ($connection !== null && Providers::kind($provider) !== $connection->kind()) {
            throw ValidationException::withMessages(['provider' => 'A connection keeps its kind: add a new one instead.']);
        }

        $common = $request->validate([
            'name' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN][\pL\pN ._-]*$/u', Rule::unique('connections', 'name')->ignore($connection)],
        ], ['name.regex' => 'Use letters, digits, spaces, dots, dashes and underscores.']) + ['provider' => $provider];

        $data = $common + match (Providers::kind($provider)) {
            'database' => self::server($request, $connection),
            'sftp' => self::sftp($request, $connection),
            default => self::s3($request, $provider, $connection),
        };

        if (Providers::kind($provider) !== 'database') {
            $crypt = $request->validate(['crypt_password' => ['nullable', 'string', 'min:12', 'max:200']], [
                'crypt_password.min' => 'Use at least 12 characters: this password is all that protects the copies out there.',
            ])['crypt_password'] ?? null;
            if ($connection === null) {
                $data['crypt_password'] = $crypt;
            } elseif ($crypt !== null && $crypt !== $connection->crypt_password) {
                // The copies already there could not be read any more.
                throw ValidationException::withMessages(['crypt_password' => 'The encryption password is set once: add another connection to use a different one.']);
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private static function server(Request $request, ?Connection $connection): array
    {
        $data = $request->validate([
            ...self::hostRules(),
            'username' => ['required', 'string', 'max:128'],
            'password' => [$connection === null ? 'required' : 'nullable', 'string', 'max:1024'],
            'tls' => ['nullable', Rule::in(array_keys(Connection::TLS))],
        ], self::messages());

        return [
            'endpoint' => 'mysql://'.self::host($data['host']).':'.(int) ($data['port'] ?? 3306),
            'username' => $data['username'],
            'tls' => $data['tls'] ?? 'verify',
        ] + (filled($data['password'] ?? null) ? ['secret' => $data['password']] : []);
    }

    /** @return array<string, mixed> */
    private static function sftp(Request $request, ?Connection $connection): array
    {
        $data = $request->validate([
            ...self::hostRules(),
            'username' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._@-]+$/'],
            'password' => ['nullable', 'string', 'max:1024'],
            'private_key' => ['nullable', 'string', 'max:16384', 'starts_with:-----BEGIN'],
            'path' => ['nullable', 'string', 'max:255', 'not_regex:/(^|\/)\.\.(\/|$)|[\x00-\x1f]/'],
        ], self::messages() + ['private_key.starts_with' => 'Paste the whole private key, from its -----BEGIN line.']);

        $secret = $data['private_key'] ?? $data['password'] ?? null;
        if ($secret === null && $connection === null) {
            throw ValidationException::withMessages(['password' => 'Type a password or paste a private key.']);
        }

        return [
            'endpoint' => 'sftp://'.self::host($data['host']).':'.(int) ($data['port'] ?? 22),
            'username' => $data['username'],
            'path' => rtrim(trim((string) ($data['path'] ?? '')), '/') ?: null,
            // Saving the connection again is how a server that was reinstalled is accepted: the check
            // that follows pins its keys afresh.
            'host_key' => null,
        ] + ($secret === null ? [] : ['secret' => trim($secret)]);
    }

    /** @return array<string, mixed> */
    private static function s3(Request $request, string $provider, ?Connection $connection): array
    {
        $needsEndpoint = Providers::get($provider)['needs_endpoint'];
        $data = $request->validate([
            'endpoint' => [Rule::requiredIf($needsEndpoint), 'nullable', 'url:http,https', 'max:255'],
            'region' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'username' => ['required', 'string', 'max:255'],
            'password' => [$connection === null ? 'required' : 'nullable', 'string', 'max:1024'],
            // The bucket, with a folder if the copies go in one.
            'path' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9][a-z0-9.-]{1,62}(\/[^\x00-\x1f]*)?$/', 'not_regex:/(^|\/)\.\.(\/|$)/'],
            'path_style' => ['nullable', 'boolean'],
        ], [
            'endpoint.required' => 'This provider needs an endpoint URL.',
            'username.required' => 'Type the access key ID.',
            'password.required' => 'Type the secret access key.',
            'path.required' => 'Type the bucket the copies go in.',
            'path.regex' => 'Type the name of the bucket, with a folder if you want one: backups/mario.',
        ]);

        return [
            'endpoint' => isset($data['endpoint']) ? rtrim($data['endpoint'], '/') : null,
            'region' => $data['region'] ?? null,
            'username' => $data['username'],
            'path' => trim($data['path'], '/'),
            'path_style' => $request->has('path_style') ? $request->boolean('path_style') : Providers::get($provider)['path_style'],
        ] + (filled($data['password'] ?? null) ? ['secret' => $data['password']] : []);
    }

    /** @return array<string, list<mixed>> */
    private static function hostRules(): array
    {
        return [
            'host' => ['required', 'string', 'max:255', 'regex:/^([A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?|\[?[0-9A-Fa-f:.]+\]?)$/'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ];
    }

    private static function host(string $host): string
    {
        $host = strtolower(trim($host, '[]'));

        return str_contains($host, ':') ? "[{$host}]" : $host;
    }

    /** @return array<string, string> */
    private static function messages(): array
    {
        return ['host.regex' => 'Type a host name or an IP address, without a protocol and without a path.'];
    }
}
