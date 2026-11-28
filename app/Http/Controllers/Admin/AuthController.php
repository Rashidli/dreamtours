<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login_submit(LoginRequest $request)
    {

        // A fresh session id after login prevents session fixation.
        if (Auth::attempt(['email' => $request->email, 'password' => $request->password])) {
            $request->session()->regenerate();
            // A new sign-in always needs its own two-factor code (CRM §24).
            $request->session()->forget(\App\Support\TwoFactor::SESSION);

            return redirect()->intended(route('home'));
        }

        throw \Illuminate\Validation\ValidationException::withMessages([
            'password' => ['The email or password is incorrect.'],
        ]);

    }

    public function logout(\Illuminate\Http\Request $request)
    {

        Auth::logout();
        // End the whole session (also the two-factor pass), and a fresh CSRF token.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');

    }
}
