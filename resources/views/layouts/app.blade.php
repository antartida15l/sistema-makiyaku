@php
    $u = auth()->user();
    $nav = [
        ['dashboard', 'Panel', 'panel', 'dashboard'],
        ['parcelas.index', 'Parcelas', 'parcela', 'parcelas.*'],
        ['cultivos.index', 'Cultivos', 'cultivo', 'cultivos.*'],
        ['clima.index', 'Clima', 'clima', 'clima.*'],
        ['alertas.index', 'Alertas', 'alerta', 'alertas.*'],
        ['recomendaciones.todas', 'Recomendaciones', 'consejo', 'recomendaciones.*'],
        ['sensores.index', 'Sensores', 'gps', 'sensores.*'],
        ['reportes.index', 'Reportes', 'reportes', 'reportes.*'],
        ['asistente.index', 'Yaku IA', 'consejo', 'asistente.*'],
    ];
    $tabs = ['dashboard', 'parcelas.index', 'clima.index', 'alertas.index'];
    $contador = fn () => '<span class="nav-count" data-alertas-count ' . (($alertasActivas ?? 0) ? '' : 'hidden') . '>' . ($alertasActivas ?? 0) . '</span>';
@endphp
<!DOCTYPE html>
<html lang="es" data-theme="{{ $u?->pref('tema', 'light') ?? 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#12b99f">
    <title>@yield('title', 'Panel') - Makiyaku</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="stylesheet" href="{{ asset('css/makiyaku.css') }}?v={{ @filemtime(public_path('css/makiyaku.css')) }}">
    <script>(function(){try{var t=localStorage.getItem('mk-tema');if(t)document.documentElement.setAttribute('data-theme',t)}catch(e){}})()</script>
    @stack('styles')
</head>
<body>
@include('partials.logo-symbol')
<canvas id="hojas" aria-hidden="true"></canvas>
<a href="#contenido" class="sr-only">Saltar al contenido</a>

{{-- Presentacion: se reproduce sola cada vez que se entra al sistema (al iniciar sesion y al abrir una sesion nueva del navegador) --}}
<x-intro :forzar="(bool) session('intro')" />

<div class="app">
    <header class="topnav">
        <div class="topnav-in">
            <a href="{{ route('dashboard') }}" class="brand" id="marca" aria-label="Makiyaku, ir al panel"><x-logo :size="34" /><span class="wordmark">makiyaku</span></a>
            <nav class="mainnav" aria-label="Principal">
                @foreach($nav as [$ruta, $texto, $icono, $patron])
                    <a href="{{ route($ruta) }}" class="nav-link" @if(request()->routeIs($patron)) aria-current="page" @endif>{{ $texto }}@if($ruta === 'alertas.index'){!! $contador() !!}@endif</a>
                @endforeach
            </nav>
            <div class="topnav-actions">
                <button class="icon-btn hide-sm" data-sonido-toggle aria-pressed="true" aria-label="Silenciar alertas" title="Sonido de alertas">
                    <span class="i-on"><x-icono name="sonido" :size="20" /></span><span class="i-off hide"><x-icono name="silencio" :size="20" /></span>
                </button>
                <button class="icon-btn hide-sm" data-tema-toggle aria-pressed="false" aria-label="Cambiar a tema oscuro" title="Tema">
                    <span class="i-luna"><x-icono name="luna" :size="20" /></span><span class="i-sol hide"><x-icono name="sol" :size="20" /></span>
                </button>
                <a href="{{ route('alertas.index') }}" class="icon-btn" aria-label="Ver alertas" title="Alertas">
                    <x-icono name="alerta" :size="20" />
                    <span class="badge-dot" data-alertas-count @if(!($alertasActivas ?? 0)) hidden @endif>{{ $alertasActivas ?? 0 }}</span>
                </a>
                <div class="menu">
                    <button class="icon-btn" data-menu aria-haspopup="true" aria-expanded="false" aria-label="Menú de {{ $u->name }}">@if($u->avatar)<img src="{{ $u->avatar }}" alt="" class="avatar" style="width:34px;height:34px" referrerpolicy="no-referrer">@else<span class="avatar" style="width:34px;height:34px;font-size:14px">{{ $u->iniciales() }}</span>@endif</button>
                    <div class="menu-pop" hidden>
                        <div style="padding:8px 12px"><strong class="t-sec" style="color:var(--ink)">{{ $u->name }}</strong><div class="t-meta">{{ $u->email }}</div>@if($u->usaGoogle())<div class="t-meta" style="color:var(--ok)">Conectado con Google</div>@endif</div>
                        <div class="menu-sep"></div>
                        <a class="menu-item" href="{{ route('profile.edit') }}"><x-icono name="ajustes" :size="18" />Perfil y ajustes</a>
                        <button class="menu-item" type="button" data-tema-toggle><x-icono name="luna" :size="18" />Cambiar tema</button>
                        <div class="menu-sep"></div>
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="menu-item" type="submit"><x-icono name="salir" :size="18" />Cerrar sesión</button>
                        </form>
                    </div>
                </div>
                <button class="icon-btn menu-btn" data-nav-toggle aria-controls="cajon" aria-label="Abrir menú"><x-icono name="menu" :size="22" /></button>
            </div>
        </div>
    </header>

    <main class="page" id="contenido">
        @foreach (['success' => ['ok', 'ok'], 'status' => ['ok', 'ok'], 'error' => ['critico', 'aviso'], 'warning' => ['alto', 'aviso']] as $clave => [$nivel, $ico])
            @if(session($clave) && is_string(session($clave)))
                <div class="flash lvl lvl-{{ $nivel }}" role="{{ $clave === 'error' ? 'alert' : 'status' }}"><x-icono :name="$ico" :size="20" /><div>{{ session($clave) }}</div></div>
            @endif
        @endforeach
        @yield('content')
    </main>
</div>

{{-- Cajon de navegacion (pantallas medianas y "Mas" en movil) --}}
<div class="scrim" aria-hidden="true"></div>
<aside class="drawer" id="cajon" aria-label="Menú">
    <div class="drawer-head"><span class="brand"><x-logo :size="30" /><span class="wordmark">makiyaku</span></span><button class="icon-btn" data-nav-toggle aria-label="Cerrar menú"><x-icono name="cerrar" :size="22" /></button></div>
    <nav>
        @foreach($nav as [$ruta, $texto, $icono, $patron])
            <a href="{{ route($ruta) }}" class="nav-link" @if(request()->routeIs($patron)) aria-current="page" @endif><x-icono :name="$icono" :size="20" />{{ $texto }}@if($ruta === 'alertas.index'){!! $contador() !!}@endif</a>
        @endforeach
        <div class="nav-group">Cuenta</div>
        <a href="{{ route('profile.edit') }}" class="nav-link" @if(request()->routeIs('profile.*')) aria-current="page" @endif><x-icono name="ajustes" :size="20" />Perfil y ajustes</a>
        <button type="button" class="nav-link" data-sonido-toggle style="border:0;background:none;cursor:pointer;width:100%"><x-icono name="sonido" :size="20" />Sonido de alertas</button>
        <button type="button" class="nav-link" data-tema-toggle style="border:0;background:none;cursor:pointer;width:100%"><x-icono name="luna" :size="20" />Tema claro u oscuro</button>
    </nav>
</aside>

{{-- Barra inferior (movil) --}}
<nav class="tabbar" aria-label="Navegación rápida">
    @foreach($nav as [$ruta, $texto, $icono, $patron])
        @if(in_array($ruta, $tabs))
            <a href="{{ route($ruta) }}" @if(request()->routeIs($patron)) aria-current="page" @endif><x-icono :name="$icono" :size="22" /><span>{{ $texto }}</span>@if($ruta === 'alertas.index'){!! $contador() !!}@endif</a>
        @endif
    @endforeach
    <button type="button" data-nav-toggle aria-controls="cajon"><x-icono name="menu" :size="22" /><span>Más</span></button>
</nav>

<div class="toasts" aria-live="polite"></div>

{{-- Asistente Yaku flotante (no se muestra en su propia pagina) --}}
@unless(request()->routeIs('asistente.*'))
<button type="button" class="yaku-fab" data-yaku-toggle aria-controls="yaku-flotante" aria-expanded="false" aria-label="Abrir asistente Yaku"><span class="yaku-fab-ic" aria-hidden="true"><x-icono name="agua" :size="22" /></span><span class="yaku-fab-txt">Pregúntale a Yaku</span></button>
<section class="yaku-pop" id="yaku-flotante" hidden data-yaku aria-label="Asistente Yaku">
    <header class="yaku-pop-head">
        <span class="yk-av lg" aria-hidden="true"><x-icono name="agua" :size="20" /></span>
        <div><strong>Yaku</strong><div class="t-meta">Asistente agrícola con IA</div></div>
        <a href="{{ route('asistente.index') }}" class="icon-btn" aria-label="Abrir en pantalla completa" title="Pantalla completa"><x-icono name="capas" :size="18" /></a>
        <button type="button" class="icon-btn" data-yaku-limpiar aria-label="Nueva conversación" title="Nueva conversación"><x-icono name="borrar" :size="18" /></button>
        <button type="button" class="icon-btn" data-yaku-toggle aria-label="Cerrar asistente"><x-icono name="cerrar" :size="18" /></button>
    </header>
    <div class="yaku-log" data-yaku-log aria-live="polite"></div>
    <div class="yaku-sug" data-yaku-sug>
        <button type="button" class="chip">¿Qué parcela riego hoy?</button>
        <button type="button" class="chip">¿Hay helada esta semana?</button>
        <button type="button" class="chip">¿Cómo conecto mi ESP32?</button>
    </div>
    <form class="yaku-form" data-yaku-form>
        <label for="yaku-in-f" class="sr-only">Escribe tu pregunta</label>
        <textarea id="yaku-in-f" class="textarea" rows="1" maxlength="800" placeholder="Pregunta algo a Yaku..." required></textarea>
        <button type="submit" class="btn btn-primary" aria-label="Enviar"><x-icono name="derecha" :size="20" /></button>
    </form>
</section>
@endunless

<script>
window.MK_CFG = {
    csrf: @json(csrf_token()),
    rutas: { recientes: @json(route('alertas.recientes')), contador: @json(route('alertas.contador')), preferencias: @json(route('preferencias.guardar')), yaku: @json(route('asistente.chat')) },
    prefs: @json($u?->preferenciasPublicas() ?? []),
};
</script>
<script src="{{ asset('js/makiyaku/particulas.js') }}?v={{ @filemtime(public_path('js/makiyaku/particulas.js')) }}" defer></script>
<script src="{{ asset('js/makiyaku/sonidos.js') }}?v={{ @filemtime(public_path('js/makiyaku/sonidos.js')) }}" defer></script>
<script src="{{ asset('js/makiyaku/app.js') }}?v={{ @filemtime(public_path('js/makiyaku/app.js')) }}" defer></script>
<script src="{{ asset('js/makiyaku/yaku.js') }}?v={{ @filemtime(public_path('js/makiyaku/yaku.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
