<?php

namespace App\Support;

/**
 * The one set of rules for a chosen password. Used by the Super Admin commands and by the set-password page,
 * so the two can never drift apart. Messages never include the password itself.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;

    /** Pieces that make a password easy to guess, checked in lower case. */
    private const FORBIDDEN_PARTS = ['password', 'qwerty', '123456', 'admin', 'letmein', 'welcome'];

    /** The reason a password is not acceptable, or null when it is fine. */
    public static function problem(string $password, string $repeat, string $email, ?string $currentHash = null): ?string
    {
        if ($password !== $repeat) {
            return 'The two entries do not match. Try again.';
        }

        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'The password must be at least ' . self::MIN_LENGTH . ' characters long. Try again.';
        }

        $lower = mb_strtolower($password);

        if (count(array_unique(mb_str_split($lower))) < 5) {
            return 'The password uses too few different characters. Try again.';
        }

        foreach (self::FORBIDDEN_PARTS as $part) {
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
}
