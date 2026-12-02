<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProvisionSuperadmin extends Command
{
    protected $signature = 'admin:provision-superadmin {email}';

    protected $description = 'Set an existing ExpenseTracker user as a superadmin';

    public function handle(): int
    {
        $email = $this->argument('email');
        if (!User::where('email', $email)->exists()) {
            $this->error('Register the account before provisioning superadmin access.');

            return self::FAILURE;
        }

        $password = $this->secret('New superadmin password');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72
            || $password !== $this->secret('Confirm the new password')) {
            $this->error('Enter matching passwords between 12 and 72 bytes.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $password) {
            $user = User::where('email', $email)->lockForUpdate()->firstOrFail();
            $user->forceFill([
                'access_role' => User::ROLE_SUPERADMIN,
                'password' => Hash::make($password),
            ])->save();
            $user->tokens()->delete();
        });

        $this->info('Superadmin access provisioned.');

        return self::SUCCESS;
    }
}
