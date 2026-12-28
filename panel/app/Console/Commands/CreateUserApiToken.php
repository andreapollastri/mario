<?php

namespace App\Console\Commands;

use App\Access\ApiTokens;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateUserApiToken extends Command
{
    protected $signature = 'mario:api-token {email : Panel user email}
        {--name=api : Token name}
        {--read-only : The token cannot change anything}
        {--database=* : Only these databases}
        {--from=* : Only from these addresses or networks}
        {--per-minute= : Requests a minute it can make}
        {--days= : Days until it stops working}';

    protected $description = 'Issue an API token (same as Settings → API tokens; shown once).';

    public function handle(ApiTokens $tokens): int
    {
        $email = $this->argument('email');
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $this->error("No user found with email {$email}.");

            return self::FAILURE;
        }

        try {
            $token = $tokens->create($user, [
                'name' => (string) $this->option('name'),
                'ability' => $this->option('read-only') ? 'read' : 'write',
                'networks' => $this->option('from'),
                'per_minute' => $this->option('per-minute'),
                'databases' => $this->option('database'),
                'expires_in_days' => $this->option('days'),
            ]);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line($token->plainTextToken);
        $this->newLine();
        $this->warn('Store this token securely; it will not be shown again.');

        return self::SUCCESS;
    }
}
