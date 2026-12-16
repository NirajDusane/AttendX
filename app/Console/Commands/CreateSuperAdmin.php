<?php

namespace App\Console\Commands;

use App\Console\Concerns\ManagesSuperAdminCredentials;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateSuperAdmin extends Command
{
    use ManagesSuperAdminCredentials;

    protected $signature = 'app:create-super-admin
        {--email= : Login email of the new Super Admin}
        {--first-name= : First name}
        {--last-name= : Last name}
        {--mobile= : Optional mobile number}';

    protected $description = 'Create a Super Admin account. The password is asked for with hidden input and is never shown or stored in plain text.';

    public function handle(): int
    {
        if (! $this->requireInteractive()) {
            return self::FAILURE;
        }

        $input = [
            'email' => mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address')))),
            'first_name' => trim((string) ($this->option('first-name') ?: $this->ask('First name'))),
            'last_name' => trim((string) ($this->option('last-name') ?: $this->ask('Last name'))),
            'mobile' => trim((string) ($this->option('mobile') ?? '')),
        ];

        $validator = Validator::make($input, [
            'email' => 'required|email|max:255|unique:users,email',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'mobile' => 'nullable|string|max:20|unique:users,mobile',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }

        $password = $this->askForNewPassword($input['email']);
        if ($password === null) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($input, $password) {
            // forceCreate: role and status are deliberately not mass-assignable on the model.
            // The model's "hashed" cast stores only the hash of the password.
            User::forceCreate([
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $input['email'],
                'mobile' => $input['mobile'] !== '' ? $input['mobile'] : null,
                'password' => $password,
                'role' => 'super_admin',
                'status' => 'active',
                'department_id' => null,
            ]);

            $this->logCommandActivity('Created Super Admin account (command line): ' . $input['email']);
        });

        $this->info('Super Admin account created for ' . $input['email'] . '.');
        $this->line('The password you typed was not shown and is not stored anywhere in plain text.');

        return self::SUCCESS;
    }
}
