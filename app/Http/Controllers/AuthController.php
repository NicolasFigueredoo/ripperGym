<?php

namespace App\Http\Controllers;

use App\Services\Gym\Sucesos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function form(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $cred = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($cred, $request->boolean('recordar'))) {
            Sucesos::registrar('sesion', 'login_fallido', 'Intento de ingreso fallido con '.$cred['email'], usuarioTexto: '(desconocido)');

            return back()->withErrors(['email' => 'Email o contraseña incorrectos.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        Sucesos::registrar('sesion', 'login', 'Inició sesión');

        return redirect()->intended($request->user()->inicio());
    }

    public function logout(Request $request): RedirectResponse
    {
        Sucesos::registrar('sesion', 'logout', 'Cerró sesión');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
