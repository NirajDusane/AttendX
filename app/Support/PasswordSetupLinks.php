<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Emailed "set your password" links.
 *
 * Rules:
 *  - The token is 64 random hex characters. Only its SHA-256 hash is stored, so a copy of the database
 *    cannot be used to open a link.
 *  - A link works once, for 72 hours, and only for an active HOD, teacher or student.
 *  - Making a new link cancels the older unused ones for that person.
 *  - Using a link sets the password, ends that person's sign-in sessions and cancels any other open link.
 *  - Nothing here ever logs or returns a password, and the log never contains the token or the link.
 *  - The address in the link comes from APP_URL, never from the request, so a forged Host header cannot
 *    put another site's address in an email.
 *
 * issue() writes to the database and is meant to be called inside the caller's transaction, so a failed
 * email or a failed save can undo the new link together with the rest of the change.
 */
class PasswordSetupLinks
{
    public const VALID_HOURS = 72;

    /** Super Admin accounts are never set up through a link (they use the command). */
    public const ROLES = ['admin', 'teacher', 'student'];

    /** A password nobody knows, for a new account that will set its own through the link. */
    public function unusablePasswordHash(): string
    {
        return Hash::make(Str::random(64));
    }

    /**
     * Make a new link for a person and cancel their older unused ones.
     *
     * @return string the full link, to put in the email
     */
    public function issue(int $userId, ?int $createdBy = null, string $kind = 'emailed'): string
    {
        $now = now();

        DB::table('password_setup_tokens')
            ->where('user_id', $userId)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'updated_at' => $now]);

        $token = bin2hex(random_bytes(32));

        DB::table('password_setup_tokens')->insert([
            'user_id' => $userId,
            'kind' => $kind,
            'token_hash' => $this->hash($token),
            'expires_at' => $now->copy()->addHours(self::VALID_HOURS),
            'created_by' => $createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->url($token);
    }

    public function url(string $token): string
    {
        return rtrim((string) config('app.url'), '/') . route('set-password.show', ['token' => $token], false);
    }

    /**
     * The person behind a link that can still be used, or null. A wrong, used, cancelled or expired link,
     * and a link for an account that is not active, all give the same null.
     */
    public function findValid(string $token): ?object
    {
        if (!$this->looksLikeToken($token)) {
            return null;
        }

        return $this->validRow(DB::table('password_setup_tokens'), $token);
    }

    /**
     * Use a link: set the password, close the link, end all sessions. Returns the person, or null when the
     * link is no longer valid (for example another request used it a moment earlier).
     */
    public function consume(string $token, string $newPassword): ?object
    {
        if (!$this->looksLikeToken($token)) {
            return null;
        }

        return DB::transaction(function () use ($token, $newPassword) {
            // Lock the link row so two requests cannot both use it
            $row = $this->validRow(DB::table('password_setup_tokens')->lockForUpdate(), $token);
            if (!$row) {
                return null;
            }

            $now = now();

            DB::table('users')->where('id', $row->user_id)->update([
                'password' => Hash::make($newPassword),
                'updated_at' => $now,
            ]);

            DB::table('password_setup_tokens')->where('id', $row->token_id)->update(['used_at' => $now, 'updated_at' => $now]);

            DB::table('password_setup_tokens')
                ->where('user_id', $row->user_id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'updated_at' => $now]);

            $ended = UserSessions::endFor((int) $row->user_id);

            // Logged inside the transaction: if logging fails, nothing is changed
            DB::table('activity_logs')->insert([
                'user_id' => $row->user_id,
                'action' => 'Set a new password using a set-password link' . ($ended > 0 ? " (ended $ended sign-in session(s))" : ''),
                'ip_address' => request()->ip(),
                'created_at' => $now,
            ]);

            return $row;
        });
    }

    /** The link row joined with its person, only when the link is still usable. */
    private function validRow($query, string $token): ?object
    {
        $now = now();

        return $query
            ->join('users', 'users.id', '=', 'password_setup_tokens.user_id')
            ->where('password_setup_tokens.token_hash', $this->hash($token))
            ->whereNull('password_setup_tokens.used_at')
            ->whereNull('password_setup_tokens.revoked_at')
            ->where('password_setup_tokens.expires_at', '>', $now)
            ->where('users.status', 'active')
            ->whereIn('users.role', self::ROLES)
            ->select('password_setup_tokens.id as token_id', 'users.id as user_id', 'users.email', 'users.first_name', 'users.password as current_hash')
            ->first();
    }

    private function looksLikeToken(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/', $token);
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
