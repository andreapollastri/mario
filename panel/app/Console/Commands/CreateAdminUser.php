<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateAdminUser extends Command
{
    protected $signature = 'mario:admin {email} {password? : Asked when it is not here, where nobody reads it over your shoulder}
        {--stdin : Read the password from standard input}';

    protected $description = 'Create a panel admin, or make an account an admin again with a new password.';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error("{$email} is not an email address.");

            return self::FAILURE;
        }

        $password = (string) ($this->option('stdin') ? trim((string) fgets(STDIN)) : ($this->argument('password') ?? $this->secret('Password (empty: make one)')));
        $made = $password === '';
        $password = $made ? Str::password(20, symbols: false) : $password;
        if (strlen($password) < 12) {
            $this->error('The password needs at least 12 characters.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();
        // For an account that is there, the way back in from the server: an admin again.
        ($user ?? new User(['name' => 'Admin', 'email' => $email]))->forceFill(['password' => Hash::make($password), 'role' => 'admin'])->save();
        $this->info($user ? 'User updated: an admin, with the new password.' : 'Admin created.');
        $made && $this->line("Password: {$password}   (shown only now)");

        return self::SUCCESS;
    }
}
