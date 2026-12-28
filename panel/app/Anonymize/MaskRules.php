<?php

namespace App\Anonymize;

use App\Models\Database;
use Illuminate\Validation\ValidationException;

/**
 * Saving the choices: only what differs from the default is kept.
 */
class MaskRules
{
    /** @param  array<string, array<string, ?string>>  $tables  table => column => formatter, or null for the default */
    public function set(Database $database, array $tables): void
    {
        $locale = $database->mask_locale ?: Catalog::DEFAULT_LOCALE;

        foreach ($tables as $table => $columns) {
            foreach ($columns as $column => $formatter) {
                if ($formatter !== null && $formatter !== '' && ! Catalog::known($formatter, $locale)) {
                    throw ValidationException::withMessages(['columns' => "{$table}.{$column}: “{$formatter}” is not one of the choices for {$locale}."]);
                }
            }
        }

        foreach ($tables as $table => $columns) {
            foreach ($columns as $column => $formatter) {
                $key = ['table_name' => (string) $table, 'column_name' => (string) $column];
                $formatter === null || $formatter === ''
                    ? $database->maskRules()->where($key)->delete()
                    : $database->maskRules()->updateOrCreate($key, ['formatter' => $formatter]);
            }
        }
    }
}
