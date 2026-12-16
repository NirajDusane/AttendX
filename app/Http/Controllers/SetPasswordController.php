<?php

namespace App\Http\Controllers;

use App\Support\PasswordPolicy;
use App\Support\PasswordSetupLinks;
use Illuminate\Http\Request;

/**
 * The page behind an emailed set-password link. Anyone with a valid link can use it, so it is outside the
 * login. Every way a link can be wrong (never existed, used, cancelled, expired, inactive account) gives the
 * same page, so nothing is revealed about accounts. The token is never logged.
 */
class SetPasswordController extends Controller
{
    public function __construct(private readonly PasswordSetupLinks $links)
    {
    }

    public function show(string $token)
    {
        $person = $this->links->findValid($token);

        return $person ? $this->form($token, $person->email) : $this->invalid();
    }

    public function store(Request $request, string $token)
    {
        $person = $this->links->findValid($token);
        if (!$person) {
            return $this->invalid();
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
            'password_confirmation' => ['required', 'string', 'max:255'],
        ], [
            'password.required' => 'Please enter a new password.',
            'password_confirmation.required' => 'Please enter the new password a second time.',
        ]);

        // A weak password is refused without using up the link
        $problem = PasswordPolicy::problem($data['password'], $data['password_confirmation'], $person->email, $person->current_hash);
        if ($problem !== null) {
            return back()->withErrors(['password' => $problem]);
        }

        if (!$this->links->consume($token, $data['password'])) {
            return $this->invalid(); // used by another request a moment ago
        }

        return redirect()->route('login')->with('success', 'Your password has been set. You can now sign in.');
    }

    private function form(string $token, string $email)
    {
        return $this->noLeak(response()->view('auth.set-password', ['token' => $token, 'email' => $email, 'valid' => true]));
    }

    private function invalid()
    {
        return $this->noLeak(response()->view('auth.set-password', ['valid' => false], 404));
    }

    /** The address contains the secret, so it must not travel in a Referer header or sit in a cache. */
    private function noLeak($response)
    {
        return $response->withHeaders([
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
