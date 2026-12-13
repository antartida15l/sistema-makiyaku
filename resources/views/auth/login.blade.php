@extends('layouts.auth')
@section('title', 'Entrar')
@section('content')
    <div class="auth-head">
        <h2>Bienvenido de vuelta</h2>
        <p class="sub">Revisa tus parcelas, el clima de hoy, tus sensores y las alertas pendientes.</p>
    </div>

    @if(session('status'))
        <div class="flash lvl lvl-ok" role="status"><x-icono name="ok" /><div>{{ session('status') }}</div></div>
    @endif

    <x-google-btn texto="Entrar con Google" />

    <form method="POST" action="{{ route('login') }}" class="stack" novalidate>
        @csrf
        <div class="field">
            <label for="email">Correo electrónico</label>
            <div class="input-ico"><x-icono name="usuario" :size="18" />
                <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="tu@correo.com" @error('email') aria-invalid="true" aria-describedby="email-err" @enderror>
            </div>
            @error('email')<span class="err" id="email-err">{{ $message }}</span>@enderror
        </div>
        <div class="field">
            <label for="password">Contraseña</label>
            <div class="input-wrap input-ico"><x-icono name="ajustes" :size="18" />
                <input id="password" name="password" type="password" class="input" required autocomplete="current-password" style="padding-right:48px">
                <button type="button" class="icon-btn toggle-pass" data-pass-toggle="password" aria-label="Mostrar contraseña"><x-icono name="ver" /></button>
            </div>
            <span class="caps-hint hint" data-caps-for="password" hidden>Bloq Mayús está activado.</span>
            @error('password')<span class="err">{{ $message }}</span>@enderror
        </div>
        <div class="auth-links">
            <label class="check" style="min-height:auto"><input type="checkbox" name="remember" value="1"><span>Mantener la sesión iniciada</span></label>
            @if (Route::has('password.request'))<a href="{{ route('password.request') }}">Olvidé mi contraseña</a>@endif
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg" data-ocupado="Entrando...">Entrar al sistema<x-icono name="derecha" :size="18" /></button>
    </form>
    <p class="auth-sep">¿Aún no tienes cuenta? <a href="{{ route('register') }}">Crea una gratis</a></p>
@endsection
