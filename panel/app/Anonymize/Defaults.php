<?php

namespace App\Anonymize;

/**
 * What a column becomes when nobody said: it errs on the side of privacy. Names, emails, phones,
 * addresses and free text are replaced; keys, dates of record, statuses and numbers of the business stay,
 * so the copy still imports and still works. The same rules as Larapilot.
 */
class Defaults
{
    /** Tables of the frameworks: kept, hidden or replaced whatever their column names suggest. */
    private const array FRAMEWORK = [
        'migrations' => ['*' => 'keep'],
        'jobs' => ['payload' => 'mask', '*' => 'keep'],
        'job_batches' => ['options' => 'mask', '*' => 'keep'],
        'failed_jobs' => ['payload' => 'mask', 'exception' => 'mask', '*' => 'keep'],
        'cache' => ['value' => 'mask', '*' => 'keep'],
        'cache_locks' => ['*' => 'keep'],
        'sessions' => ['payload' => 'mask', 'ip_address' => 'ipv4', 'user_agent' => 'userAgent', '*' => 'keep'],
        'password_reset_tokens' => ['email' => 'safeEmail', 'token' => 'mask', '*' => 'keep'],
        'password_resets' => ['email' => 'safeEmail', 'token' => 'mask', '*' => 'keep'],
        'personal_access_tokens' => ['token' => 'mask', '*' => 'keep'],
        'telescope_entries' => ['content' => 'mask', '*' => 'keep'],
        'telescope_entries_tags' => ['tag' => 'mask', '*' => 'keep'],
        'telescope_monitoring' => ['*' => 'keep'],
        'pulse_entries' => ['key' => 'mask', '*' => 'keep'],
        'pulse_values' => ['key' => 'mask', 'value' => 'mask', '*' => 'keep'],
        'pulse_aggregates' => ['key' => 'mask', '*' => 'keep'],
    ];

    /** The bookkeeping of a row, not a person. */
    private const array KEPT = [
        'id', 'uuid', 'ulid', 'status', 'state', 'type', 'kind', 'role', 'slug', 'code', 'sku', 'published',
        'locale', 'lang', 'language', 'currency', 'timezone', 'position', 'order', 'sort', 'priority', 'level',
        'version', 'guard_name', 'model_type', 'morph_type', 'queue', 'connection', 'driver', 'channel',
    ];

    /** The `name` of these is the name of a thing. */
    private const string THINGS = '/(^|_)(countr(y|ies)|currenc(y|ies)|languages?|roles?|permissions?|categor(y|ies)|tags?|products?|plans?|status(es)?|types?|colou?rs?|sizes?|settings?|options?|features?|units?|taxes|taxonomies|menus?|regions?|provinces?|cities)$/';

    public static function secret(string $column): bool
    {
        return preg_match('/(^|_)(password|passwd|pwd|passphrase|secret|token|api_?key|private_?key|remember_token|otp|pin|cvv|cvc|salt|recovery_codes)($|_)/i', $column) === 1;
    }

    public static function framework(string $table): bool
    {
        return isset(self::FRAMEWORK[$table]);
    }

    public static function formatter(string $table, string $column, string $category): string
    {
        $framework = self::FRAMEWORK[$table] ?? null;

        if ($framework !== null) {
            return $framework[$column] ?? $framework['*'];
        }

        $name = strtolower($column);

        if (in_array($category, ['enum', 'boolean', 'uuid'], true)) {
            return 'keep';
        }

        if (in_array($category, ['inet4', 'inet6'], true)) {
            return $category === 'inet4' ? 'ipv4' : 'ipv6';
        }

        if (self::secret($name) || $category === 'binary') {
            return 'mask';
        }

        // The number of a person's papers, whatever it ends with.
        if ($category === 'text' && preg_match('/(^|_)(tax|fiscal|national|passport|vat|ssn)_(id|code|number|no)$/', $name) === 1) {
            return 'shape';
        }

        if (in_array($name, self::KEPT, true) || preg_match('/(_id|_uuid|_type|_at|_count|_code)$/', $name) === 1 && preg_match('/postal|zip|tax|fiscal/', $name) !== 1
            || str_starts_with($name, 'is_') || str_starts_with($name, 'has_')) {
            return 'keep';
        }

        $has = static fn (string ...$needles): bool => array_any($needles, static fn (string $needle): bool => str_contains($name, $needle));

        if (in_array($category, ['date', 'datetime'], true)) {
            return $has('birth', 'dob', 'born', 'nascita') ? 'birthDate' : 'keep';
        }

        if (in_array($category, ['time', 'year'], true)) {
            return 'keep';
        }

        if ($category === 'numeric') {
            return $has('phone', 'mobile', 'fax', 'telefono', 'cellulare', 'tax', 'vat_number', 'ssn', 'iban', 'card', 'account_number', 'national') || $name === 'tel' ? 'shape' : 'keep';
        }

        return match (true) {
            $has('email', 'e_mail') || $name === 'mail' => 'safeEmail',
            $has('phone', 'mobile', 'fax', 'telefon', 'cellular') || $name === 'tel' => 'phoneNumber',
            $has('first_name', 'firstname', 'given_name', 'forename') || $name === 'nome' => 'firstName',
            $has('last_name', 'lastname', 'surname', 'family_name') || $name === 'cognome' => 'lastName',
            $has('username', 'user_name', 'login', 'nickname', 'nicename', 'handle') => 'userName',
            $has('company', 'organisation', 'organization', 'employer', 'ragione_sociale') => 'company',
            $has('job_title', 'jobtitle', 'occupation') => 'jobTitle',
            $has('iban') => 'iban',
            $has('swift') || in_array($name, ['bic', 'bic_code'], true) => 'swiftBicNumber',
            $has('card_number', 'cardnumber') || $name === 'pan' => 'creditCardNumber',
            $has('tax', 'fiscal', 'partita_iva', 'ssn', 'social_security', 'national_id', 'vat', 'passport', 'licence', 'license_number', 'id_number', 'document_number') => 'shape',
            $has('country_code') => 'countryCode',
            $has('country') => 'country',
            $has('postcode', 'postal', 'zip') || $name === 'cap' => 'postcode',
            $has('city', 'town', 'locality') || $name === 'citta' => 'city',
            $has('street', 'address', 'indirizzo') && ! $has('ip_address') => 'streetAddress',
            $has('latitude') || $name === 'lat' => 'latitude',
            $has('longitude') || in_array($name, ['lng', 'lon'], true) => 'longitude',
            $name === 'ip' || $has('ip_address', 'ipaddress') || str_ends_with($name, '_ip') => 'ipv4',
            $has('user_agent', 'useragent') => 'userAgent',
            $has('url', 'website', 'homepage', 'link') => 'url',
            $name === 'name' => preg_match(self::THINGS, strtolower($table)) === 1 ? 'keep' : 'name',
            $has('full_name', 'fullname', 'display_name', 'contact_name', 'customer_name', 'client_name', 'owner_name', 'holder') => 'name',
            // A number of the business (an invoice, an order, a reference) names no person.
            in_array($name, ['number', 'reference', 'ref', 'order_no', 'invoice_no'], true) || str_ends_with($name, '_reference') || ($has('number') && $has('invoice', 'order', 'quote', 'receipt', 'ticket')) => 'keep',
            // Settings of a record, not facts about a person.
            $has('color', 'colour', 'timezone', 'time_zone', 'locale', 'currency') => 'keep',
            default => 'text',
        };
    }

    /** The kind of value a column holds, from its type as MariaDB prints it. */
    public static function category(string $type, bool $json = false): string
    {
        $type = strtolower(trim($type));

        return match (true) {
            $json, str_starts_with($type, 'json') => 'json',
            preg_match('/^(enum|set)\b/', $type) === 1 => 'enum',
            preg_match('/^(bool|boolean)\b|^tinyint\(1\)/', $type) === 1 => 'boolean',
            preg_match('/blob|binary|^bit\b|geometry|point|linestring|polygon|^vector/', $type) === 1 => 'binary',
            preg_match('/^uuid\b/', $type) === 1 => 'uuid',
            preg_match('/^inet([46])\b/', $type, $m) === 1 => 'inet'.$m[1],
            preg_match('/^(datetime|timestamp)/', $type) === 1 => 'datetime',
            preg_match('/^date\b/', $type) === 1 => 'date',
            preg_match('/^time\b/', $type) === 1 => 'time',
            preg_match('/^year\b/', $type) === 1 => 'year',
            preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|real)/', $type) === 1 => 'numeric',
            default => 'text',
        };
    }
}
