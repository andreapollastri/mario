<?php

namespace App\Anonymize;

use Faker\Factory;
use Locale;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * What a column can become in an anonymized copy: three strategies (keep, hide, same shape), the
 * formatters of fakerphp.org, and those the chosen locale adds (an Italian codice fiscale, a French
 * NIR…). A form only ever names a key of these lists, never a method.
 */
class Catalog
{
    public const string DEFAULT_LOCALE = 'en_US';

    public const array STRATEGIES = [
        'keep' => 'Keep as it is',
        'mask' => 'Hide: NULL, or empty',
        'shape' => 'Same shape, new characters',
    ];

    /** @var array<string, array<string, string>> */
    public const array FORMATTERS = [
        'Person' => [
            'name' => 'Full name',
            'firstName' => 'First name',
            'lastName' => 'Last name',
            'title' => 'Title: Mr., Ms., Dr.',
            'birthDate' => 'Date of birth: 18 to 90 years ago',
        ],
        'Address' => [
            'address' => 'Full address',
            'streetAddress' => 'Street and number',
            'streetName' => 'Street name',
            'buildingNumber' => 'Building number',
            'city' => 'City',
            'postcode' => 'Postcode',
            'country' => 'Country',
            'countryCode' => 'Country code',
            'latitude' => 'Latitude',
            'longitude' => 'Longitude',
        ],
        'Phone' => [
            'phoneNumber' => 'Phone number',
            'e164PhoneNumber' => 'Phone number, E.164',
        ],
        'Company' => [
            'company' => 'Company',
            'jobTitle' => 'Job title',
        ],
        'Internet' => [
            'safeEmail' => 'Email: example.* domains, unique',
            'userName' => 'Username: unique',
            'domainName' => 'Domain name',
            'url' => 'URL',
            'slug' => 'Slug',
            'ipv4' => 'IPv4 address',
            'ipv6' => 'IPv6 address',
            'macAddress' => 'MAC address',
            'userAgent' => 'User agent',
        ],
        'Text' => [
            'word' => 'Word',
            'sentence' => 'Sentence',
            'paragraph' => 'Paragraph',
            'text' => 'Text of about the same length',
        ],
        'Date and time' => [
            'date' => 'Date',
            'dateTime' => 'Date and time',
            'time' => 'Time',
            'year' => 'Year',
        ],
        'Payment' => [
            'iban' => 'IBAN',
            'swiftBicNumber' => 'SWIFT / BIC',
            'creditCardNumber' => 'Card number',
            'creditCardExpirationDateString' => 'Card expiry',
        ],
        'Identifiers' => [
            'uuid' => 'UUID',
            'ean13' => 'EAN-13',
            'isbn13' => 'ISBN-13',
        ],
        'Miscellaneous' => [
            'colorName' => 'Colour name',
            'hexColor' => 'Hex colour',
            'currencyCode' => 'Currency code',
            'languageCode' => 'Language code',
            'boolean' => 'Yes or no',
        ],
    ];

    /** @var array<string, array<string, string>> */
    private static array $local = [];

    /** @return array<string, string> every locale Faker ships, `code => label` */
    public static function locales(): array
    {
        static $locales = null;

        if ($locales === null) {
            $locales = [];
            foreach (scandir(self::providers()) ?: [] as $entry) {
                if (preg_match('/^[a-z]{2}_[A-Z]{2}$/', $entry) === 1) {
                    $label = class_exists(Locale::class) ? Locale::getDisplayName($entry, 'en') : $entry;
                    $locales[$entry] = $label !== $entry && is_string($label) ? "{$label} · {$entry}" : $entry;
                }
            }
            asort($locales);
        }

        return $locales;
    }

    /**
     * The formatters a locale adds to the common ones: the public methods of its providers that take
     * no argument.
     *
     * @return array<string, string>
     */
    public static function local(string $locale): array
    {
        if (isset(self::$local[$locale]) || ! isset(self::locales()[$locale])) {
            return self::$local[$locale] ?? [];
        }

        $found = [];
        foreach (glob(self::providers().'/'.$locale.'/*.php') ?: [] as $file) {
            $base = basename($file, '.php');
            if (preg_match('/^[A-Z][A-Za-z]+$/', $base) !== 1) {
                continue;
            }
            $class = "Faker\\Provider\\{$locale}\\{$base}";
            try {
                if (! class_exists($class)) {
                    continue;
                }
                foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                    $name = $method->getName();
                    if ($method->getDeclaringClass()->getName() === $class && ! $method->isConstructor() && ! str_starts_with($name, '__')
                        && $method->getNumberOfRequiredParameters() === 0 && self::common($name) === null) {
                        $found[$name] = ucfirst(strtolower((string) preg_replace('/(?<!^)([A-Z])/', ' $1', $name)));
                    }
                }
            } catch (Throwable) {
                continue;
            }
        }
        ksort($found);

        return self::$local[$locale] = $found;
    }

    public static function known(string $formatter, string $locale): bool
    {
        return isset(self::STRATEGIES[$formatter]) || self::common($formatter) !== null || isset(self::local($locale)[$formatter]);
    }

    public static function label(string $formatter, string $locale = self::DEFAULT_LOCALE): string
    {
        return self::STRATEGIES[$formatter] ?? self::common($formatter) ?? self::local($locale)[$formatter] ?? $formatter;
    }

    /**
     * The choices of a form, grouped.
     *
     * @return array<string, array<string, string>>
     */
    public static function options(string $locale): array
    {
        $local = self::local($locale);

        return ['Strategy' => self::STRATEGIES] + self::FORMATTERS + ($local === [] ? [] : ["Only in {$locale}" => $local]);
    }

    private static function common(string $formatter): ?string
    {
        foreach (self::FORMATTERS as $formatters) {
            if (isset($formatters[$formatter])) {
                return $formatters[$formatter];
            }
        }

        return null;
    }

    private static function providers(): string
    {
        return dirname((string) (new ReflectionClass(Factory::class))->getFileName()).'/Provider';
    }
}
