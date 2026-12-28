<?php

namespace App\Browser;

/**
 * Which row, in an address: the values of its key as base64url JSON. Values that are not text travel
 * as hexadecimal.
 */
final class RowKey
{
    /** @param  array<string, ?string>  $values  column => value */
    public static function encode(array $values): string
    {
        $safe = array_map(fn (?string $value): ?string => $value === null || mb_check_encoding($value, 'UTF-8') && ! str_starts_with($value, "\0x") ? $value : "\0x".bin2hex($value), $values);

        return rtrim(strtr(base64_encode((string) json_encode($safe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
    }

    /**
     * @param  list<string>  $columns  the columns of the key, as the table has them now
     * @return array<string, string>
     */
    public static function decode(string $key, array $columns): array
    {
        $values = json_decode((string) base64_decode(strtr($key, '-_', '+/'), true), true);

        if (! is_array($values) || $columns === [] || array_diff($columns, array_map(strval(...), array_keys($values))) !== []) {
            abort(404);
        }

        $clean = [];
        foreach ($columns as $column) {
            $value = $values[$column];
            abort_unless(is_string($value), 404);
            $clean[$column] = str_starts_with($value, "\0x") ? (string) hex2bin(substr($value, 2)) : $value;
        }

        return $clean;
    }
}
