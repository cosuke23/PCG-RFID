<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([...$credentials, 'is_active' => true])) {
            AuditLog::record('login_failed', null, ['email' => $credentials['email']]);

            return back()->withErrors(['email' => 'Wrong email or password, or the account is disabled.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        AuditLog::record('login', Auth::user());

        // Verifiers (guards) land on the card check screen.
        return redirect()->intended(route(Auth::user()->role === 'verifier' ? 'verify' : 'personnel.index'));
    }

    public function logout(Request $request)
    {
        AuditLog::record('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
