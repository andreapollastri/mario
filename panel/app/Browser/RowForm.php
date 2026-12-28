<?php

namespace App\Browser;

use Illuminate\Http\Request;

/**
 * What a form of a row says: for each column a text (`v[column]`), a file (`f[column]`), NULL
 * (`null[column]`), or a function of the server (`fn[column]`). Columns are posted by their position,
 * so any name works.
 */
final class RowForm
{
    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, array<string, mixed>>|null  $current  the cells of the row that is changed
     * @return array<string, mixed>
     */
    public static function values(Request $request, array $columns, ?array $current = null): array
    {
        [$texts, $nulls, $functions] = [(array) $request->input('v', []), (array) $request->input('null', []), (array) $request->input('fn', [])];
        $values = [];

        foreach (array_keys($columns) as $i => $name) {
            $name = (string) $name;
            $column = $columns[$name];
            if ($column['generated'] !== null) {
                continue;
            }

            $file = $request->file('f')[$i] ?? null;
            $function = $functions[$i] ?? null;
            $null = (bool) ($nulls[$i] ?? false);
            $text = array_key_exists($i, $texts) ? (is_array($texts[$i]) ? implode(',', $texts[$i]) : (string) $texts[$i]) : null;

            if ($file !== null) {
                $values[$name] = '0x'.bin2hex((string) file_get_contents($file->getRealPath()));
            } elseif (is_string($function) && isset(Rows::FUNCTIONS[$function])) {
                $values[$name] = ['function' => $function];
            } elseif ($null && $column['nullable']) {
                if ($current === null || $current[$name]['value'] !== null) {
                    $values[$name] = null;
                }
            } elseif ($current !== null) {
                $was = $current[$name];
                // Not on the form, or too long for it: left as it is.
                if ($text !== null && ! $was['cut'] && self::lines($text) !== self::lines($was['value'] ?? '')) {
                    $values[$name] = str_contains((string) $was['value'], "\r\n") ? $text : self::lines($text);
                } elseif ($text !== null && $was['value'] === null && ! $was['cut'] && $text === '' && ! $column['nullable']) {
                    $values[$name] = '';
                } elseif ($text === '' && $was['value'] === null && $column['nullable'] && array_key_exists($i, (array) $request->input('was_null', []))) {
                    // The NULL box was cleared and nothing typed: an empty text.
                    $values[$name] = '';
                }
            } elseif ($text !== null) {
                // A new row: what is left empty takes its default.
                if ($text === '' && ($column['auto'] || $column['default'] !== null || $column['nullable'])) {
                    continue;
                }
                $values[$name] = self::lines($text);
            }
        }

        return $values;
    }

    private static function lines(string $text): string
    {
        return str_replace("\r\n", "\n", $text);
    }
}
