<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255', "regex:/^[\\pL\\s'\\-\\.]+$/u"],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::min(8)->letters()->numbers()],
            'terminos' => ['accepted'],
        ], [
            'name.required' => 'Escribe tu nombre.',
            'name.regex' => 'El nombre solo puede tener letras, espacios, puntos o guiones.',
            'email.required' => 'Escribe tu correo electrónico.',
            'email.email' => 'Ese correo no parece válido. Revisa que tenga @ y un dominio.',
            'email.unique' => 'Ya existe una cuenta con este correo. Entra o usa "Continuar con Google".',
            'password.required' => 'Crea una contraseña.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.letters' => 'La contraseña debe incluir al menos una letra.',
            'password.numbers' => 'La contraseña debe incluir al menos un número.',
            'terminos.accepted' => 'Acepta el uso de tus datos para continuar.',
        ]);

        $user = User::create([
            'name' => trim($request->name),
            'email' => strtolower(trim($request->email)),
            'provider' => 'local',
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        Auth::login($user);

        $request->session()->flash('intro', true);

        return redirect(route('dashboard', absolute: false));
    }
}
