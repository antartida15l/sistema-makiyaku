<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Crear cuenta o entrar con Google en un solo paso.
 * Si el correo ya existe (cuenta con contrasena), se vincula a Google en lugar de duplicarla.
 */
class GoogleController extends Controller
{
    public function redirigir(): RedirectResponse
    {
        if (!config('services.google.client_id') || !config('services.google.client_secret')) {
            return redirect()->route('login')->with('error', 'El acceso con Google no está configurado todavía. Entra con tu correo y contraseña.');
        }

        return Socialite::driver('google')->scopes(['openid', 'profile', 'email'])
            ->with(['prompt' => 'select_account'])->redirect();
    }

    public function volver(Request $request): RedirectResponse
    {
        if ($request->has('error')) {
            return redirect()->route('login')->with('error', 'Cancelaste el acceso con Google. Puedes intentarlo de nuevo cuando quieras.');
        }

        try {
            $g = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->with('error', 'No pudimos conectar con Google. Vuelve a intentarlo en un momento.');
        }

        if (!$g->getEmail()) {
            return redirect()->route('login')->with('error', 'Tu cuenta de Google no compartió un correo. Usa otra cuenta o regístrate con correo.');
        }

        $email = Str::lower($g->getEmail());
        $user = User::where('provider', 'google')->where('provider_id', $g->getId())->first()
            ?? User::where('email', $email)->first();

        $nuevo = !$user;

        if ($nuevo) {
            $user = User::create([
                'name' => $g->getName() ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Hash::make(Str::random(40)),
                'provider' => 'google',
                'provider_id' => $g->getId(),
                'avatar' => $g->getAvatar(),
                'password_definida' => false,
                'email_verified_at' => now(),
            ]);
        } else {
            $user->forceFill([
                'provider' => 'google',
                'provider_id' => $g->getId(),
                'avatar' => $g->getAvatar() ?: $user->avatar,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->flash('intro', true);

        if ($nuevo) {
            $request->session()->flash('success', '¡Bienvenido a Makiyaku, ' . Str::before($user->name, ' ') . '! Tu cuenta se creó con Google.');
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
