<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ends every signed-in session of one user, so the next request from any of their
 * browsers goes back to the login page.
 *
 * It works on the database `sessions` table, which is what this app uses.
 * With any other session driver this deletes nothing; the status check in the
 * EnsureActive middleware still stops accounts that are no longer active.
 */
class UserSessions
{
    /**
     * @return int how many sessions were ended
     */
    public static function endFor(int $userId): int
    {
        $connection = config('session.connection');
        $table = config('session.table', 'sessions');

        if (!Schema::connection($connection)->hasTable($table)) {
            return 0;
        }

        return DB::connection($connection)->table($table)->where('user_id', $userId)->delete();
    }
}
