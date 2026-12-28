<?php

namespace App\Anonymize;

use DateTimeInterface;
use Faker\Factory;
use Faker\Generator;
use Throwable;

/**
 * Invents a value for a real one. The same value always becomes the same replacement on one server,
 * because Faker is seeded with an HMAC of it under the key of the panel; without that key a
 * replacement says nothing about the original.
 */
class Replacer
{
    private readonly Generator $faker;

    private readonly string $key;

    public function __construct(private readonly string $locale)
    {
        $this->faker = Factory::create($locale);
        $key = (string) config('app.key');
        $this->key = $key !== '' ? 'mario-anonymize|'.$key : bin2hex(random_bytes(32));
    }

    /**
     * @param  string  $context  what the value belongs to: the same value in another context becomes
     *                           something else
     */
    public function replace(string $value, string $formatter, string $category, ?int $length, string $context, int $attempt = 0): string
    {
        if ($category === 'json' || ($formatter === 'text' && in_array(ltrim($value)[0] ?? '', ['{', '['], true))) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $encoded = json_encode($decoded === [] ? $decoded : $this->scrub($decoded, $context), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                return $value === '{}' || $encoded === false ? '{}' : $encoded;
            }
            if ($category === 'json') {
                return $decoded === null ? 'null' : (is_string($decoded) ? (string) json_encode($this->words($decoded)) : $value);
            }
        }

        $this->faker->seed($this->seed($context."\0".$attempt, $value));

        if ($formatter === 'shape' || $category === 'numeric') {
            return $this->shape($value);
        }

        if (in_array($category, ['date', 'datetime', 'time', 'year'], true)) {
            $moment = $formatter === 'birthDate' ? $this->faker->dateTimeBetween('-90 years', '-18 years') : $this->faker->dateTimeBetween('-10 years');

            return $moment->format(match ($category) {
                'date' => 'Y-m-d', 'time' => 'H:i:s', 'year' => 'Y', default => 'Y-m-d H:i:s',
            });
        }

        if (in_array($category, ['uuid', 'inet4', 'inet6'], true)) {
            return match ($category) {
                'uuid' => $this->faker->uuid(), 'inet4' => $this->faker->ipv4(), default => $this->faker->ipv6(),
            };
        }

        $made = match ($formatter) {
            'safeEmail' => $this->email($value, $context, $length),
            'userName' => $this->local($value, $context),
            'birthDate' => $this->faker->dateTimeBetween('-90 years', '-18 years')->format('Y-m-d'),
            'date' => $this->faker->date(),
            'dateTime' => $this->faker->dateTime()->format('Y-m-d H:i:s'),
            'time' => $this->faker->time(),
            'text' => $this->words($value),
            'boolean' => $this->faker->boolean() ? '1' : '0',
            default => $this->call($formatter, $value),
        };

        if ($length !== null && mb_strlen($made) > $length) {
            $made = rtrim(mb_substr($made, 0, $length));
        }

        return $made === $value ? $this->shape($value) : $made;
    }

    /** Letters and digits that say nothing, always the same for a value: for columns that must differ. */
    public function digest(string $value, string $context, int $length): string
    {
        return substr(hash_hmac('sha256', $context."\0".$value, $this->key).hash_hmac('sha256', $value."\0".$context, $this->key), 0, max(1, min(128, $length)));
    }

    private function call(string $formatter, string $original): string
    {
        if (! Catalog::known($formatter, $this->locale)) {
            return $this->shape($original);
        }

        try {
            $made = $this->faker->format($formatter);
        } catch (Throwable) {
            return $this->shape($original);
        }

        return match (true) {
            $made instanceof DateTimeInterface => $made->format('Y-m-d H:i:s'),
            is_scalar($made) => str_replace("\n", ', ', (string) $made),
            default => $this->words($original),
        };
    }

    /**
     * Every digit a new digit, every letter a new letter of the same case; separators, spaces and
     * length stay: RSSMRA80A01H501U is still sixteen characters of the same pattern.
     */
    private function shape(string $text): string
    {
        $out = '';
        foreach (mb_str_split($text) as $i => $char) {
            $out .= match (true) {
                // A number does not start with a zero it did not have.
                ctype_digit($char) => (string) ($i === 0 && $char !== '0' ? $this->faker->numberBetween(1, 9) : $this->faker->randomDigit()),
                strlen($char) === 1 && ctype_upper($char) => chr($this->faker->numberBetween(65, 90)),
                strlen($char) === 1 && ctype_lower($char) => chr($this->faker->numberBetween(97, 122)),
                mb_strtoupper($char) !== mb_strtolower($char) => chr($this->faker->numberBetween(97, 122)),
                default => $char,
            };
        }

        return $out;
    }

    /** Words of about the length of the original. */
    private function words(string $text): string
    {
        $length = mb_strlen($text);

        if ($length <= 12) {
            return mb_substr($this->faker->word(), 0, max(1, $length));
        }

        $made = $length <= 60 ? $this->faker->sentence(max(2, intdiv($length, 7))) : $this->faker->text(max(80, min(2000, $length)));

        return mb_strlen($made) > $length ? rtrim(mb_substr($made, 0, $length)) : $made;
    }

    /** A username, then a few characters keyed to the original so two people never share one. */
    private function local(string $value, string $context): string
    {
        $base = preg_replace('/[^a-z0-9._-]+/', '', strtolower($this->faker->userName())) ?: 'user';

        return $base.'.'.$this->digest(mb_strtolower($value), $context, 8);
    }

    private function email(string $value, string $context, ?int $length): string
    {
        $made = $this->local($value, $context).'@'.$this->faker->randomElement(['example.com', 'example.net', 'example.org']);

        return $length === null || strlen($made) <= $length
            ? $made
            : $this->digest(mb_strtolower($value), $context, max(1, min(16, $length - 12))).'@example.com';
    }

    /** A JSON document with every string replaced and every key kept. */
    private function scrub(mixed $value, string $context): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = is_string($key) && Defaults::secret($key) && is_scalar($item) ? null : $this->scrub($item, $context.'.'.$key);
            }

            return $out;
        }

        if (! is_string($value) || $value === '') {
            return $value;
        }

        $this->faker->seed($this->seed($context, $value));

        return str_contains($value, '@') ? $this->local($value, $context).'@example.com' : $this->words($value);
    }

    private function seed(string $context, string $value): int
    {
        return (int) hexdec(substr(hash_hmac('sha256', $context."\0".$value, $this->key), 0, 12));
    }
}
