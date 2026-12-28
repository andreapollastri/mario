<?php

namespace App\Support;

use App\MariaDb\Databases;
use App\MariaDb\Networks;
use App\Models\Database;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The fields of a database, checked the same way for the forms and for the API.
 */
final class DatabaseInput
{
    /** @return list<mixed> */
    public static function name(string $presence = 'required'): array
    {
        return [$presence, 'string', 'regex:'.Database::NAME_PATTERN, 'not_in:'.implode(',', ['mysql', 'sys', 'information_schema', 'performance_schema', 'test']), 'not_regex:/^mario_/', Rule::unique('databases', 'name')];
    }

    /** @return array<string, string> */
    public static function messages(string $field = 'name'): array
    {
        return [
            $field.'.regex' => 'Use lowercase letters, digits, dashes and underscores, starting with a letter or a digit.',
            $field.'.not_in' => 'That name belongs to the server.',
            $field.'.not_regex' => 'Names that start with mario_ are for Mario itself.',
            $field.'.unique' => 'There is already a database with this name.',
        ];
    }

    /**
     * @return array{name: string, note: ?string, collation: ?string, access: string, networks: array<string, ?string>, size_limit: ?int}
     */
    public static function create(Request $request): array
    {
        $data = $request->validate([
            'name' => self::name(),
            'note' => ['nullable', 'string', 'max:255'],
            'collation' => ['nullable', Rule::in(array_keys(Databases::CHARSETS))],
            ...self::limitRules(),
        ], self::messages());

        return [
            'name' => $data['name'], 'note' => $data['note'] ?? null, 'collation' => $data['collation'] ?? null, 'size_limit' => self::limit($data),
        ] + self::access($request);
    }

    /**
     * From where a database can be reached: `networks` is an array (["203.0.113.7"], [{"network": …,
     * "note": …}]) or the text field of the forms, one on each line.
     *
     * @return array{access: string, networks: array<string, ?string>}
     */
    public static function access(Request $request): array
    {
        $data = $request->validate([
            'access' => ['nullable', Rule::in(array_keys(Database::ACCESS))],
            'networks' => ['nullable'],
        ]);

        $networks = $data['networks'] ?? [];
        if (is_array($networks)) {
            $lines = [];
            foreach ($networks as $network) {
                $lines[] = match (true) {
                    is_string($network) => $network,
                    is_array($network) && is_string($network['network'] ?? null) => $network['network'].' # '.(is_string($network['note'] ?? null) ? str_replace("\n", ' ', $network['note']) : ''),
                    default => throw ValidationException::withMessages(['networks' => 'A network is a text, or an object with network and note.']),
                };
            }
            $networks = implode("\n", $lines);
        }

        try {
            $networks = Networks::fromText((string) $networks);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['networks' => $e->getMessage()]);
        }

        $max = (int) config('mario.networks.max', 100);
        if (count($networks) > $max) {
            throw ValidationException::withMessages(['networks' => "Up to {$max} addresses and networks for each database: use wider networks."]);
        }

        $access = $data['access'] ?? ($networks === [] ? Database::ACCESS_NONE : Database::ACCESS_LIST);
        if ($access === Database::ACCESS_LIST && $networks === []) {
            throw ValidationException::withMessages(['networks' => 'Type at least one address, or choose “Only this server”.']);
        }

        // The list is kept also while it is not used.
        return ['access' => $access, 'networks' => $networks];
    }

    /** @return array<string, list<mixed>> `size_limit` in bytes, or `limit_value` and `limit_unit` from the forms */
    public static function limitRules(): array
    {
        return [
            'size_limit' => ['nullable', 'integer', 'min:1048576'],
            'limit_value' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'limit_unit' => ['nullable', 'in:MB,GB,TB'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function limit(array $data): ?int
    {
        if (isset($data['size_limit'])) {
            return (int) $data['size_limit'];
        }

        return isset($data['limit_value'])
            ? (int) ((float) $data['limit_value'] * ['MB' => 1024 ** 2, 'GB' => 1024 ** 3, 'TB' => 1024 ** 4][$data['limit_unit'] ?? 'GB'])
            : null;
    }

    /** A limit as the form shows it: 5368709120 → [5, 'GB']. @return array{0: int|float|null, 1: string} */
    public static function limitParts(?int $bytes): array
    {
        if ($bytes === null) {
            return [null, 'GB'];
        }
        foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3] as $unit => $size) {
            if ($bytes >= $size) {
                return [round($bytes / $size, 3), $unit];
            }
        }

        return [round($bytes / 1024 ** 2, 3), 'MB'];
    }

    /** What the API returns. @return array<string, mixed> */
    public static function present(Database $database): array
    {
        return [
            'name' => $database->name,
            'kind' => $database->kind,
            'note' => $database->note,
            'size' => $database->size,
            'size_limit' => $database->size_limit,
            'over_limit' => $database->over_limit,
            'tables' => $database->tables_count,
            'rows' => $database->rows_count,
            'access' => $database->access,
            'networks' => $database->networks->map(fn ($network): array => ['network' => $network->network, 'note' => $network->note])->values(),
            'measured_at' => $database->measured_at?->toIso8601String(),
            'created_at' => $database->created_at?->toIso8601String(),
        ];
    }
}
