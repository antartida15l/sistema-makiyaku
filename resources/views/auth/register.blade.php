@extends('layouts.auth')
@section('title', 'Crear cuenta')
@section('content')
    <div class="auth-head">
        <h2>Crea tu cuenta</h2>
        <p class="sub">En un minuto tendrás tu primera parcela con clima, alertas y asistente.</p>
    </div>

    <x-google-btn texto="Registrarme con Google" />

    <form method="POST" action="{{ route('register') }}" class="stack" novalidate data-registro>
        @csrf
        <div class="field">
            <label for="name">Nombre completo</label>
            <div class="input-ico"><x-icono name="usuario" :size="18" />
                <input id="name" name="name" type="text" class="input" value="{{ old('name') }}" required autofocus autocomplete="name" placeholder="Ej. Rosa Quispe" @error('name') aria-invalid="true" aria-describedby="name-err" @enderror>
            </div>
            @error('name')<span class="err" id="name-err">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="email">Correo electrónico</label>
            <div class="input-ico"><x-icono name="archivo" :size="18" />
                <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autocomplete="username" placeholder="tu@correo.com" @error('email') aria-invalid="true" aria-describedby="email-err" @enderror>
            </div>
            @error('email')<span class="err" id="email-err">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="password">Contraseña</label>
            <div class="input-wrap input-ico"><x-icono name="ajustes" :size="18" />
                <input id="password" name="password" type="password" class="input" required autocomplete="new-password" style="padding-right:48px" data-fuerza="fuerza" @error('password') aria-invalid="true" aria-describedby="password-err" @enderror>
                <button type="button" class="icon-btn toggle-pass" data-pass-toggle="password" aria-label="Mostrar contraseña"><x-icono name="ver" /></button>
            </div>
            <div class="fuerza" id="fuerza" aria-live="polite"><div class="fuerza-bar"><i></i><i></i><i></i><i></i></div><span class="hint">Mínimo 8 caracteres, con letras y números.</span></div>
            @error('password')<span class="err" id="password-err">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="password_confirmation">Repite la contraseña</label>
            <div class="input-ico"><x-icono name="ok" :size="18" />
                <input id="password_confirmation" name="password_confirmation" type="password" class="input" required autocomplete="new-password" data-igual="password">
            </div>
            <span class="hint" data-igual-msg hidden></span>
        </div>
        <label class="check"><input type="checkbox" name="terminos" value="1" @checked(old('terminos')) required><span>Acepto que Makiyaku use mis datos y la ubicación de mis parcelas para calcular el riego.</span></label>
        @error('terminos')<span class="err">{{ $message }}</span>@enderror
        <button type="submit" class="btn btn-primary btn-block btn-lg" data-ocupado="Creando cuenta...">Crear cuenta<x-icono name="derecha" :size="18" /></button>
    </form>
    <p class="auth-sep">¿Ya tienes cuenta? <a href="{{ route('login') }}">Entrar</a></p>
@endsection
