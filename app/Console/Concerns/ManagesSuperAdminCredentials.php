<?php

namespace App\Console\Concerns;

use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleRuntimeException;

/**
 * Shared by the Super Admin commands.
 *
 * Rules that must never be broken here:
 *  - a password is never taken from an argument or option, so it cannot end up in shell history or process lists;
 *  - a password is never printed, written to a log or stored anywhere except as a hash on the user row;
 *  - if the terminal cannot hide what is typed, the command stops instead of showing the password.
 */
trait ManagesSuperAdminCredentials
{
    protected const MAX_PASSWORD_ATTEMPTS = 3;

    /**
     * Ask for a new password twice (hidden). Returns the plain password, or null when the command must stop.
     * Everything printed here is a fixed message. The typed text is never part of any output.
     */
    protected function askForNewPassword(string $email, ?string $currentHash = null): ?string
    {
        for ($attempt = 1; $attempt <= self::MAX_PASSWORD_ATTEMPTS; $attempt++) {
            try {
                $password = (string) $this->secret('New password (what you type is hidden)', false);
                $repeat = (string) $this->secret('Repeat the new password', false);
            } catch (ConsoleRuntimeException) {
                $this->error('This terminal cannot hide typed text, so no password was asked for. Run the command in a terminal that supports hidden input.');

                return null;
            }

            $problem = $this->passwordProblem($password, $repeat, $email, $currentHash);

            if ($problem === null) {
                return $password;
            }

            $this->warn($problem);
        }

        $this->error('Too many unsuitable passwords. Nothing was changed.');

        return null;
    }

    /** The reason a password is not acceptable, or null when it is fine. The rules live in PasswordPolicy. */
    protected function passwordProblem(string $password, string $repeat, string $email, ?string $currentHash): ?string
    {
        return PasswordPolicy::problem($password, $repeat, $email, $currentHash);
    }

    /** Record the action in the activity log. Command line actions have no signed-in user and no IP. */
    protected function logCommandActivity(string $action): void
    {
        DB::table('activity_logs')->insert([
            'user_id' => null,
            'action' => $action,
            'ip_address' => null,
            'created_at' => now(),
        ]);
    }

    /** These commands ask questions, so they cannot run unattended. */
    protected function requireInteractive(): bool
    {
        if ($this->input->isInteractive()) {
            return true;
        }

        $this->error('This command asks for a password, so it cannot run with --no-interaction. Nothing was changed.');

        return false;
    }
}
