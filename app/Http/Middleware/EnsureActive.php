<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureActive
{
    /**
     * Signed-in users must still have an active account on every request.
     * If an account was blacklisted or made inactive after sign-in, the user is signed out
     * on their next click. Use after the `auth` middleware: ->middleware(['auth', 'active'])
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            // Counts and names only: no password, token or session id goes into the log.
            DB::table('activity_logs')->insert([
                'user_id' => $user->id,
                'action' => 'Signed out automatically: account status is ' . $user->status,
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            $message = $user->inactiveMessage();

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
