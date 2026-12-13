<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $u = $request->user();
        $validated = $request->validateWithBag('updatePassword', [
            // Quien entro con Google y nunca eligio contrasena no tiene una "actual" que escribir.
            'current_password' => $u->tienePassword() ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', Password::min(8)->letters()->numbers(), 'confirmed'],
        ], [
            'current_password.required' => 'Escribe tu contraseña actual.',
            'current_password.current_password' => 'La contraseña actual no es correcta.',
            'password.confirmed' => 'Las contraseñas nuevas no coinciden.',
            'password.min' => 'Usa al menos 8 caracteres.',
            'password.letters' => 'Incluye al menos una letra.',
            'password.numbers' => 'Incluye al menos un número.',
        ]);

        $u->forceFill(['password' => Hash::make($validated['password']), 'password_definida' => true])->save();

        return back()->with('status', 'password-updated');
    }
}
