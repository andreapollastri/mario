<?php

namespace App\Access;

use App\MariaDb\Networks;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;

/**
 * API tokens and their limits, the same from the panel, the API and the command line.
 */
class ApiTokens
{
    public const array ABILITIES = ['read' => 'Read only', 'write' => 'Read and write'];

    public const int DEFAULT_PER_MINUTE = 600;

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'ability' => ['nullable', 'in:'.implode(',', array_keys(self::ABILITIES))],
            // An array, or the text field of the form: one address or network on a line.
            'networks' => ['nullable'],
            'databases' => ['nullable', 'array'],
            'databases.*' => ['string', 'max:64'],
            // Requests a minute; empty: DEFAULT_PER_MINUTE.
            'per_minute' => ['nullable', 'integer', 'min:1', 'max:6000'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ];
    }

    /**
     * @param  array{name: string, ability?: ?string, networks?: mixed, databases?: ?list<string>, per_minute?: int|string|null, expires_in_days?: int|string|null}  $input
     */
    public function create(User $user, array $input): NewAccessToken
    {
        $networks = $input['networks'] ?? [];

        try {
            $networks = array_map(strval(...), array_keys(Networks::fromText(is_array($networks) ? implode("\n", array_filter($networks, is_string(...))) : (string) $networks)));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['networks' => $e->getMessage()]);
        }

        $databases = array_values(array_unique($input['databases'] ?? []));
        $unknown = array_diff($databases, $user->visibleDatabases()->whereIn('name', $databases)->pluck('name')->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['databases' => 'No such database: '.implode(', ', $unknown).'.']);
        }

        $days = $input['expires_in_days'] ?? null;
        $token = $user->createToken(
            $input['name'],
            ($input['ability'] ?? 'write') === 'read' ? ['read'] : ['read', 'write'],
            $days === null ? null : Carbon::now()->addDays((int) $days),
        );
        $token->accessToken->forceFill([
            'networks' => $networks === [] ? null : $networks,
            'databases' => $databases === [] ? null : $databases,
            'per_minute' => filled($input['per_minute'] ?? null) ? (int) $input['per_minute'] : null,
        ])->save();

        return $token;
    }
}
