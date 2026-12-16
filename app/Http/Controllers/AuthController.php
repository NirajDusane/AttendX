<?php

namespace App\Http\Controllers;

use App\Support\SidebarMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Handle an authentication attempt (Login Logic)
     */
    public function login(Request $request)
    {
        // 1. Validate the form data (Make sure email and password are provided)
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // 2. Attempt to log the user in
        if (Auth::attempt($credentials)) {

            // 3. Security: Regenerate session to prevent fixation attacks
            $request->session()->regenerate();

            // 4. Get the logged-in user details
            $user = Auth::user();

            // 5. Only active accounts may log in (blacklisted / alumni are refused)
            if ($user->status !== 'active') {
                return $this->rejectLogin($request, $user->inactiveMessage());
            }

            // 6. Each role goes to its own home page (a role with no panel is refused)
            $home = SidebarMenu::homeRoute($user);
            if ($home === null) {
                return $this->rejectLogin($request, 'This account cannot sign in here.');
            }

            return redirect()->route($home);
        }

        // 7. If login fails, send back to login page with an error
        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email'); // Keep the wrong email in the input box
    }

    /**
     * Undo a successful credential check and send the user back to the login page.
     */
    private function rejectLogin(Request $request, string $message)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['email' => $message]);
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
