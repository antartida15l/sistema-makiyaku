<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    @include('partials.head', ['titulo' => trim($__env->yieldContent('title', 'Entrar')) . ' - Makiyaku'])
</head>
<body class="auth-body">
@include('partials.logo-symbol')
<canvas id="hojas" aria-hidden="true"></canvas>
<div class="auth">
    <aside class="auth-brand">
        <canvas id="hojas-auth" aria-hidden="true"></canvas>
        <span class="blob b1" aria-hidden="true"></span><span class="blob b2" aria-hidden="true"></span><span class="blob b3" aria-hidden="true"></span>
        <a href="{{ url('/') }}" class="brand-top" style="color:#fff"><x-logo :size="44" :mono="true" />makiyaku</a>
        <div class="lead">
            <span class="auth-pill"><span class="pulse-dot"></span>Clima en vivo · Sensores ESP32 · Asistente IA</span>
            <h1>Cada gota, en el <em>momento justo</em>.</h1>
            <p>Makiyaku cruza el clima real de tu parcela con lo que pide cada cultivo y con tus propios sensores, y te dice cuándo regar, cuánta agua usar y cuándo proteger de la helada.</p>
            <ul class="auth-feats">
                <li><x-icono name="clima" :size="18" />Más de 60 variables de Open-Meteo por parcela</li>
                <li><x-icono name="gps" :size="18" />Humedad del suelo real con tu ESP32</li>
                <li><x-icono name="consejo" :size="18" />Yaku, tu asistente agrícola con IA</li>
            </ul>
        </div>
        <p class="foot">Hecho para el campo peruano: costa, sierra y selva.</p>
    </aside>
    <main class="auth-panel">
        <div class="auth-card">
            <a href="{{ url('/') }}" class="brand-mobile" style="color:var(--ink)"><x-logo :size="40" />makiyaku</a>
            @foreach (['error' => 'critico', 'warning' => 'alto'] as $clave => $nivel)
                @if(session($clave) && is_string(session($clave)))
                    <div class="flash lvl lvl-{{ $nivel }}" role="alert"><x-icono name="aviso" :size="20" /><div>{{ session($clave) }}</div></div>
                @endif
            @endforeach
            @yield('content')
        </div>
    </main>
</div>
<script src="{{ asset('js/makiyaku/particulas.js') }}?v={{ @filemtime(public_path('js/makiyaku/particulas.js')) }}" defer></script>
<script src="{{ asset('js/makiyaku/app.js') }}?v={{ @filemtime(public_path('js/makiyaku/app.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
