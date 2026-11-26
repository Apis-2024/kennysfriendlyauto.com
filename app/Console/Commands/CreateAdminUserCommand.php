<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class CreateAdminUserCommand extends Command
{
    protected $signature = 'app:create-admin-user';

    protected $description = 'Interactively create a new admin user for the Filament panel.';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Admin creation requires an interactive terminal.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Name'));
        $email = mb_strtolower(trim((string) $this->ask('Email')));
        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        try {
            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                $this->error('That email already exists. No user or password was changed.');

                return self::FAILURE;
            }

            // Disabling hidden fallback prevents visible password entry on a
            // terminal which cannot suppress echo. Passwords have no CLI options.
            $password = $this->secret('Password', false);
            $confirmation = $this->secret('Confirm password', false);
            $passwordValidator = Validator::make(
                ['password' => $password, 'password_confirmation' => $confirmation],
                ['password' => ['required', 'string', 'confirmed', Password::defaults()]],
            );

            if ($passwordValidator->fails()) {
                foreach ($passwordValidator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }

            $user = new User(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
            $user->email_verified_at = now();
            $user->save();
        } catch (QueryException) {
            // This includes concurrent duplicate-email creation. Database errors
            // may contain bindings, so never print or log the original exception.
            $this->error('Admin creation failed. Check database availability and email uniqueness.');

            return self::FAILURE;
        }

        $this->info('Admin user created successfully.');

        $this->line('Email: '.$email);

        return self::SUCCESS;
    }
}
