<?php

namespace App\Console\Concerns;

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
    protected const MIN_PASSWORD_LENGTH = 12;

    protected const MAX_PASSWORD_ATTEMPTS = 3;

    /** Pieces that make a password easy to guess, checked in lower case. */
    protected const FORBIDDEN_PASSWORD_PARTS = ['password', 'qwerty', '123456', 'admin', 'letmein', 'welcome'];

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

    /** The reason a password is not acceptable, or null when it is fine. Never includes the password itself. */
    protected function passwordProblem(string $password, string $repeat, string $email, ?string $currentHash): ?string
    {
        if ($password !== $repeat) {
            return 'The two entries do not match. Try again.';
        }

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return 'The password must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters long. Try again.';
        }

        $lower = mb_strtolower($password);

        if (count(array_unique(mb_str_split($lower))) < 5) {
            return 'The password uses too few different characters. Try again.';
        }

        foreach (self::FORBIDDEN_PASSWORD_PARTS as $part) {
            if (str_contains($lower, $part)) {
                return 'The password contains a very common word or pattern. Choose something harder to guess.';
            }
        }

        $localPart = mb_strtolower(strstr($email, '@', true) ?: $email);
        if (mb_strlen($localPart) >= 4 && str_contains($lower, $localPart)) {
            return 'The password must not contain the email name. Try again.';
        }

        if ($currentHash !== null && password_verify($password, $currentHash)) {
            return 'The new password must be different from the current one. Try again.';
        }

        return null;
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
