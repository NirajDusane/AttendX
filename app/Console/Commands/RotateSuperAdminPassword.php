<?php

namespace App\Console\Commands;

use App\Console\Concerns\ManagesSuperAdminCredentials;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RotateSuperAdminPassword extends Command
{
    use ManagesSuperAdminCredentials;

    protected $signature = 'app:rotate-super-admin-password
        {--email= : Email of the Super Admin whose password is changed}';

    protected $description = 'Change the password of an existing Super Admin. The password is asked for with hidden input and is never shown or stored in plain text.';

    public function handle(): int
    {
        if (! $this->requireInteractive()) {
            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) ($this->option('email') ?: $this->ask('Email address of the Super Admin'))));

        // Only Super Admin accounts can be changed here. Any other case gets the same answer.
        $user = User::query()->where('email', $email)->where('role', 'super_admin')->first();

        if ($user === null) {
            $this->error('No Super Admin account was found with that email. Nothing was changed.');

            return self::FAILURE;
        }

        if (! $this->confirm("Change the password for {$user->email}? Every place they are signed in will be signed out.", false)) {
            $this->line('Cancelled. Nothing was changed.');

            return self::FAILURE;
        }

        $password = $this->askForNewPassword($user->email, $user->password);
        if ($password === null) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $password) {
            // The model's "hashed" cast stores only the hash. A new remember token ends any "remember me" login.
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            // End this user's signed-in sessions (database sessions only; other drivers expire on their own).
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $this->logCommandActivity('Rotated Super Admin password (command line): ' . $user->email);
        });

        $this->info('The password for ' . $user->email . ' was changed and their sessions were ended.');
        $this->line('The password you typed was not shown and is not stored anywhere in plain text.');

        if (config('session.driver') !== 'database') {
            $this->warn('Sessions are not kept in the database here, so existing logins end only when they expire.');
        }

        return self::SUCCESS;
    }
}
