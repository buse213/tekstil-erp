<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['email' => 'e-posta', 'password' => 'şifre']);

        if (! Auth::attempt($credentials)) {
            // Hangisinin yanlış olduğunu söyleme: saldırgan kayıtlı e-postaları öğrenmesin.
            return back()->withInput($request->only('email'))->withErrors('E-posta veya şifre hatalı.');
        }

        // Oturum numarasını yenile (session fixation saldırısına karşı).
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
