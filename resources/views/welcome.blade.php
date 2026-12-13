<!DOCTYPE html>
<html lang="es" data-theme="light">
<head>
    @include('partials.head', ['titulo' => 'Makiyaku - Riego inteligente para tu parcela'])
    <meta name="description" content="Makiyaku calcula cuándo regar y cuánta agua usar según el clima real de tu parcela y lo que pide tu cultivo.">
</head>
<body>
@include('partials.logo-symbol')
<div id="intro-video" role="dialog" aria-label="Presentación de Makiyaku">
    <video id="intro-player" playsinline preload="auto">
        <source src="{{ asset('media/presentacion-makiyaku.mp4') }}" type="video/mp4">
    </video>
</div>

<style>
    #intro-video{position:fixed;inset:0;z-index:9999;background:#000;display:flex;align-items:center;justify-content:center;cursor:pointer}
    #intro-video.oculto{display:none}
    #intro-player{width:100%;height:100%;object-fit:contain}
    body.intro-activa{overflow:hidden}
</style>

<script>
(function () {
    const capa = document.getElementById('intro-video');
    const video = document.getElementById('intro-player');
    document.body.classList.add('intro-activa');

    function cerrar() {
        video.pause();
        capa.classList.add('oculto');
        document.body.classList.remove('intro-activa');
    }

    video.addEventListener('ended', cerrar);
    video.addEventListener('error', cerrar);

    video.muted = false;
    video.play().catch(function () {
        // El navegador bloqueó el sonido automático: se inicia con el primer toque
        const iniciar = function () {
            video.muted = false;
            video.play().catch(cerrar);
        };
        capa.addEventListener('click', iniciar, { once: true });
        capa.addEventListener('touchstart', iniciar, { once: true });
        document.addEventListener('keydown', iniciar, { once: true });
    });
})();
</script>
<div class="landing">
    <section class="hero">
        <canvas id="hojas-hero" aria-hidden="true"></canvas>
        <nav class="land-nav" aria-label="Principal">
            <a href="{{ url('/') }}" class="brand"><x-logo :size="40" /><span class="wordmark">makiyaku</span></a>
            <div class="row">
                @auth<a href="{{ route('dashboard') }}" class="btn btn-primary">Ir al panel</a>
                @else<a href="{{ route('login') }}" class="btn">Entrar</a>@endauth
            </div>
        </nav>
        <div class="hero-in">
            <div>
                <h1>Riega solo cuando el cultivo lo necesita.</h1>
                <p class="lead">Makiyaku cruza el clima real de tu parcela con lo que pide cada cultivo. Te dice cuándo regar, cuánta agua usar y cuándo proteger de la helada.</p>
                <div class="cta">
                    @auth<a href="{{ route('dashboard') }}" class="btn btn-primary">Ir al panel</a>
                    @else<a href="{{ route('register') }}" class="btn btn-primary">Crear cuenta gratis</a><a href="{{ route('google.redirect') }}" class="btn btn-google" style="min-height:44px;font-size:var(--t-sec)"><svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>Entrar con Google</a>@endauth
                </div>
                <p class="t-sec muted" style="margin-top:24px">{{ $cultivos }} cultivos de costa, sierra y selva en el catálogo{{ '' }}@if($parcelas), {{ number_format($parcelas, 0, ',', '.') }} {{ $parcelas === 1 ? 'parcela monitoreada' : 'parcelas monitoreadas' }}@endif.</p>
            </div>

            <section class="hero-card" aria-labelledby="h-vivo">
                <div class="hc-head"><strong id="h-vivo" style="font-family:var(--font-display);font-size:var(--t-lg)">Ahora en el campo peruano</strong>@if($lugares)<span class="vivo">En vivo, {{ now()->format('H:i') }}</span>@endif</div>
                @if($lugares)
                    @foreach($lugares as $l)
                        <div class="hc-row">
                            <img src="{{ asset('img/clima/' . $l['icono'] . '.svg') }}" alt="">
                            <div style="min-width:0"><strong>{{ $l['nombre'] }} <span class="t-meta" style="font-weight:var(--w-regular)">{{ $l['zona'] }}</span></strong>
                                <span class="tag lvl lvl-{{ $l['estado'][0] }}" style="margin-top:4px">{{ $l['estado'][1] }}</span></div>
                            <div><div class="t">{{ number_format($l['temp'], 0) }}°</div><div class="t-meta" style="text-align:right">@if($l['et0'] !== null)ET₀ {{ number_format($l['et0'], 1, ',', '') }} mm @endif</div></div>
                        </div>
                    @endforeach
                    <p class="t-meta" style="padding:12px 24px;margin:0;border-top:1px solid var(--border)">Datos de Open-Meteo, actualizados cada 15 minutos. ET₀: agua que pierde un cultivo de referencia en el día.</p>
                @else
                    <div class="empty" style="padding:32px 24px"><x-icono name="nube" :size="32" /><h3>Sin conexión con el servicio de clima</h3><p>En cuanto vuelva la conexión verás aquí el clima de ahora en Puno, Cusco, Huancayo, Ica, Piura y Tarapoto.</p></div>
                @endif
            </section>
        </div>
    </section>

    <section class="land-sec">
        <h2>Datos de tu parcela, no de la ciudad más cercana</h2>
        <p class="sub">Cada parcela se consulta por sus coordenadas. El sistema traduce el clima del campo en decisiones simples.</p>
        <div class="cols-3">
            <div class="feat"><h3>Clima completo y en vivo</h3><p>Pronóstico por hora y de 14 días, lluvia real, evapotranspiración, humedad y temperatura del suelo, radiación y calidad del aire.</p></div>
            <div class="feat"><h3>Agua en litros y baldes</h3><p>La cantidad se calcula por cultivo, superficie y evapotranspiración, y descuenta la lluvia que ya mojó el suelo.</p></div>
            <div class="feat"><h3>Alertas que no se repiten</h3><p>Una alerta por tema, con un nivel claro y un sonido distinto. Solo vuelven a sonar si la situación empeora.</p></div>
            <div class="feat"><h3>Sensores ESP32 en tu campo</h3><p>Mide la humedad real del suelo, la temperatura y la luz. Makiyaku enciende la bomba cuando el suelo se seca y te deja descargar toda la data.</p></div>
            <div class="feat"><h3>Yaku, asistente con IA</h3><p>Pregúntale por escrito o por voz cuándo regar, si viene helada o cómo conectar tu sensor. Conoce tus parcelas y el clima de hoy.</p></div>
            <div class="feat"><h3>Entra con Google</h3><p>Crea tu cuenta en un toque con tu cuenta de Google, o con tu correo. Instala Makiyaku en tu celular como una app.</p></div>
        </div>
    </section>

    @php $tira = ['papa' => 'Papa', 'quinua' => 'Quinua', 'maiz' => 'Maíz', 'palta' => 'Palta', 'cafe' => 'Café', 'cacao' => 'Cacao', 'arandanos' => 'Arándanos', 'uva' => 'Uva', 'mango' => 'Mango', 'esparragos' => 'Espárragos', 'arroz' => 'Arroz', 'alcachofa' => 'Alcachofa', 'canihua' => 'Cañihua', 'limon' => 'Limón']; @endphp
    <section class="land-sec" style="padding-top:0" aria-labelledby="h-tira">
        <h2 id="h-tira">Cultivos de costa, sierra y selva</h2>
        <p class="sub">Cada ficha trae su foto, cuánta agua pide y qué temperaturas soporta.</p>
        <div class="tira" aria-label="Algunos cultivos del catálogo"><div class="tira-pista">
            @foreach([1, 2] as $vuelta)
                @foreach($tira as $k => $nom)<figure @if($vuelta === 2) aria-hidden="true" @endif><img src="{{ asset('img/cultivos/' . $k . '.jpg') }}" alt="{{ $vuelta === 1 ? $nom : '' }}" loading="lazy" width="220" height="154"><figcaption>{{ $nom }}</figcaption></figure>@endforeach
            @endforeach
        </div></div>
    </section>

    <section class="land-sec" style="padding-top:0">
        <h2>Empieza en tres pasos</h2>
        <div class="steps">
            <div><div class="n">1</div><h3>Registra tu parcela</h3><p class="muted" style="margin-top:8px">Marca dónde está con el GPS del teléfono e indica su superficie.</p></div>
            <div><div class="n">2</div><h3>Elige el cultivo</h3><p class="muted" style="margin-top:8px">Hay {{ $cultivos }} fichas con lo que necesita cada uno de agua y temperatura.</p></div>
            <div><div class="n">3</div><h3>Recibe avisos y riega</h3><p class="muted" style="margin-top:8px">Registra cada riego y el sistema ajusta el siguiente.</p></div>
        </div>
    </section>

    <section class="band"><div class="land-sec">
        <h2>Pensado para zonas con internet inestable</h2>
        <p class="sub">Si se cae la conexión, Makiyaku usa el último dato guardado y te avisa que puede estar atrasado. Después sigue desde donde quedó.</p>
        @guest<div style="margin-top:24px"><a href="{{ route('register') }}" class="btn btn-leaf">Crear cuenta gratis</a></div>@endguest
    </div></section>
    <footer class="land-foot">makiyaku: agua en tus manos. Datos meteorológicos de Open-Meteo.</footer>
</div>
<script src="{{ asset('js/makiyaku/particulas.js') }}?v={{ @filemtime(public_path('js/makiyaku/particulas.js')) }}" defer></script>
</body>
</html>
