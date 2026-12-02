<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class ProvisionSuperadmin extends Command
{
    protected $signature = 'admin:provision-superadmin {email}';

    protected $description = 'Create or update an ExpenseTracker superadmin in the database';

    public function handle(): int
    {
        $email = trim($this->argument('email'));
        $details = [];
        $validator = Validator::make(['email' => $email], ['email' => 'required|email|max:255']);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        if (!User::where('email', $email)->exists()) {
            $details = [
                'first_name' => $this->ask('First name'),
                'last_name' => $this->ask('Last name'),
                'phonenumber' => $this->ask('Phone number'),
                'country' => $this->ask('Country'),
                'address' => $this->ask('Address'),
            ];
            $validator = Validator::make($details, [
                'first_name' => 'required|string|max:255',
                'last_name' => 'required|string|max:255',
                'phonenumber' => 'required|string|max:20',
                'country' => 'required|string|max:255',
                'address' => 'required|string|max:255',
            ]);

            if ($validator->fails()) {
                $this->error($validator->errors()->first());

                return self::FAILURE;
            }
        }

        $password = $this->secret('New superadmin password');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72
            || $password !== $this->secret('Confirm the new password')) {
            $this->error('Enter matching passwords between 12 and 72 bytes.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $password, $details) {
            $user = User::where('email', $email)->lockForUpdate()->first();

            if (!$user) {
                if (!$details) {
                    throw new \RuntimeException('The account was removed during provisioning. Run the command again.');
                }

                do {
                    $customerId = 'SA' . random_int(10000000, 99999999);
                } while (User::where('customerid', $customerId)->exists());

                $user = new User($details + ['email' => $email, 'customerid' => $customerId]);
            }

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
