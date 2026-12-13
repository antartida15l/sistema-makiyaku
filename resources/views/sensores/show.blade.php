@extends('layouts.app')
@section('title', $d->nombre . ' - Sensores')

@section('content')
@php
    $estados = ['en_linea' => ['En línea', 'ok'], 'esperando' => ['Esperando primera lectura', 'medio'], 'desconectado' => ['Desconectado', 'alto'], 'pausado' => ['Pausado', 'info']];
    [$txtEstado, $nvEstado] = $estados[$d->estado];
    $r = $d->ultimaLectura;
@endphp
<header class="page-head">
    <div>
        <a href="{{ route('sensores.index') }}" class="t-sec"><x-icono name="izquierda" :size="16" />Sensores</a>
        <h1 style="margin-top:4px">{{ $d->nombre }}</h1>
        <p>{{ $d->modelo }} · {{ $d->parcela->nombre ?? 'Sin parcela asignada' }} · envía cada {{ $d->intervalo_seg }} s · <span data-v="total">{{ number_format($total, 0, ',', '.') }}</span> lecturas guardadas</p>
    </div>
    <div class="head-actions">
        <span class="tag lvl lvl-{{ $nvEstado }}" data-v="estado">{{ $txtEstado }}</span>
        <button type="button" class="btn" data-sync><x-icono name="actualizar" :size="18" />Jalar data ahora</button>
        <div class="menu">
            <button class="btn btn-primary" data-menu aria-haspopup="true" aria-expanded="false"><x-icono name="descargar" :size="18" />Descargar toda la data</button>
            <div class="menu-pop" hidden>
                <a class="menu-item" href="{{ route('sensores.exportar', $d) }}"><x-icono name="archivo" :size="18" />CSV (Excel)</a>
                <a class="menu-item" href="{{ route('sensores.exportar', [$d, 'formato' => 'json']) }}"><x-icono name="archivo" :size="18" />JSON</a>
                <div class="menu-sep"></div>
                <a class="menu-item" href="{{ route('sensores.exportar-todo') }}"><x-icono name="capas" :size="18" />Todos mis sensores (CSV)</a>
            </div>
        </div>
    </div>
</header>

<div class="stack-lg">
    {{-- Lecturas en vivo --}}
    <section class="live" aria-label="Lecturas en vivo">
        <div class="live-card k1"><span class="l"><x-icono name="tierra" :size="16" />Humedad del suelo</span><div id="g-suelo"></div><span class="d">Mín. {{ $umbrales['min'] }}% · máx. {{ $umbrales['max'] }}%</span></div>
        <div class="live-card k2"><span class="l"><x-icono name="termometro" :size="16" />Temperatura del aire</span><span class="v num" data-v="temperatura">{{ $r?->temperatura ?? '—' }}</span><span class="d">°C</span></div>
        <div class="live-card k3"><span class="l"><x-icono name="agua" :size="16" />Humedad del aire</span><span class="v num" data-v="humedad_aire">{{ $r?->humedad_aire ?? '—' }}</span><span class="d">%</span></div>
        <div class="live-card k4"><span class="l"><x-icono name="sol" :size="16" />Luz</span><span class="v num" data-v="luz">{{ $r?->luz ?? '—' }}</span><span class="d">%</span></div>
        <div class="live-card k5"><span class="l"><x-icono name="lluvia" :size="16" />Sensor de lluvia</span><span class="v num" data-v="lluvia">{{ $r?->lluvia ?? '—' }}</span><span class="d">% mojado</span></div>
        <div class="live-card k6"><span class="l"><x-icono name="tierra" :size="16" />Temp. del suelo</span><span class="v num" data-v="temperatura_suelo">{{ $r?->temperatura_suelo ?? '—' }}</span><span class="d">°C</span></div>
        <div class="live-card k7"><span class="l"><x-icono name="gps" :size="16" />Señal WiFi</span><span class="v num" data-v="rssi">{{ $r?->rssi ?? '—' }}</span><span class="d">dBm · batería <b data-v="bateria">{{ $r?->bateria ?? '—' }}</b> V</span></div>
        <div class="live-card k8 bomba-card" data-bomba="{{ $r?->bomba ? 1 : 0 }}"><span class="l"><x-icono name="agua" :size="16" />Bomba</span><span class="v" data-v="bomba">{{ $r?->bomba ? 'Regando' : 'Apagada' }}</span><span class="d" data-v="motivo">{{ $orden['motivo'] }}</span></div>
    </section>
    <p class="t-meta" style="margin-top:-20px"><span class="vivo" data-v="vivo">Actualizando cada 10 s</span> · última lectura <span data-v="hace">{{ $r?->leido_en?->diffForHumans() ?? 'nunca' }}</span></p>

    <div class="grid g-main">
        <div class="stack-lg" style="min-width:0">
            <section class="panel">
                <div class="panel-head">
                    <h2>Historial de lecturas</h2>
                    <div class="segmented" role="group" aria-label="Periodo">
                        @foreach([6 => '6 h', 24 => '24 h', 72 => '3 días', 168 => '7 días'] as $h => $t)<button type="button" data-horas="{{ $h }}" aria-pressed="{{ $h === 24 ? 'true' : 'false' }}">{{ $t }}</button>@endforeach
                    </div>
                </div>
                <div class="panel-body">
                    <div id="ch-suelo" aria-label="Humedad del suelo"></div>
                    <div id="ch-ambiente" aria-label="Temperatura y humedad del aire" style="margin-top:16px"></div>
                    <p class="t-sec muted hide" data-v="vacio">Aún no hay lecturas en este periodo. Conecta tu ESP32 o agrega lecturas de prueba.</p>
                </div>
            </section>

            <section class="table-frame">
                <div class="panel-head"><h2>Últimas lecturas</h2></div>
                <div class="table-scroll">
                    <table class="tbl">
                        <thead><tr><th>Hora</th><th class="r">Suelo</th><th class="r">Temp.</th><th class="r">Hum. aire</th><th class="r">Luz</th><th class="r">Lluvia</th><th>Bomba</th></tr></thead>
                        <tbody>
                        @forelse($recientes as $l)
                            <tr><td>{{ $l->leido_en->format('d/m H:i:s') }}@if($l->extra['simulada'] ?? false) <span class="tag plain lvl lvl-info">prueba</span>@endif</td>
                                <td class="r">{{ $l->humedad_suelo ?? '—' }}%</td><td class="r">{{ $l->temperatura ?? '—' }} °C</td><td class="r">{{ $l->humedad_aire ?? '—' }}%</td>
                                <td class="r">{{ $l->luz ?? '—' }}</td><td class="r">{{ $l->lluvia ?? '—' }}</td><td>{{ $l->bomba === null ? '—' : ($l->bomba ? 'Encendida' : 'Apagada') }}</td></tr>
                        @empty
                            <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">Sin lecturas todavía.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Codigo y API --}}
            <section class="panel" id="conectar">
                <div class="panel-head"><h2>Conectar la placa</h2><a href="{{ route('sensores.codigo', $d) }}" class="btn btn-sm btn-primary" data-codigo><x-icono name="descargar" :size="16" />Descargar código .ino</a></div>
                <div class="panel-body stack">
                    <div class="field">
                        <label for="url-api">URL del servidor que usará el ESP32</label>
                        <input id="url-api" class="input mono" value="{{ $urlApi }}" data-url-api>
                        <span class="hint">Cambia <code>127.0.0.1</code> o <code>localhost</code> por la IP local de tu PC (ej. <code>http://192.168.1.50:8000/api/esp32</code>) y corre <code>php artisan serve --host=0.0.0.0</code>.</span>
                    </div>
                    <div class="field">
                        <label for="token">Token del dispositivo</label>
                        <div class="row" style="flex-wrap:nowrap">
                            <input id="token" class="input mono" value="{{ $d->token }}" readonly data-secreto type="password">
                            <button type="button" class="btn" data-pass-toggle="token" aria-label="Mostrar token"><x-icono name="ver" :size="18" /></button>
                            <button type="button" class="btn" data-copiar="#token">Copiar</button>
                        </div>
                        <span class="hint">Es la llave de tu sensor. No lo compartas. Si se filtra, genera uno nuevo.</span>
                    </div>
                    <details class="api-doc">
                        <summary>Ver la API para programarla tú mismo</summary>
<pre class="code"><b>POST</b> {{ $urlApi }}/lecturas
X-Device-Token: {{ $d->token_visible }}
Content-Type: application/json

{"humedad_suelo": 42.5, "temperatura": 18.2, "humedad_aire": 61,
 "luz": 70, "lluvia": 0, "temperatura_suelo": 15.1,
 "bateria": 3.9, "rssi": -60, "bomba": false}

<span class="c">// Respuesta 201: el ESP32 enciende o apaga el relé según "regar"</span>
{"ok":true,"guardadas":1,"regar":false,"motivo":"Humedad correcta (42.5%).",
 "umbral_min":{{ $umbrales['min'] }},"umbral_max":{{ $umbrales['max'] }},"intervalo_seg":{{ $d->intervalo_seg }}}

<b>GET</b> {{ $urlApi }}/config   <span class="c">// jala parcela, clima, alertas y orden de riego</span>
<b>GET</b> {{ $urlApi }}/ping     <span class="c">// prueba de conexión</span>
<span class="c">// También acepta lotes: {"lecturas":[{...,"ts":1733800000}, ...]} (hasta 200)</span></pre>
                    </details>
                </div>
            </section>
        </div>

        <aside class="stack-lg" style="min-width:0">
            <section class="panel">
                <div class="panel-head"><h2>Últimas 24 horas</h2></div>
                <div class="panel-body">
                    <dl class="dl" data-resumen>
                        <dt>Lecturas</dt><dd data-r="lecturas">{{ $resumen['lecturas'] }}</dd>
                        <dt>Suelo mín. / máx.</dt><dd data-r="suelo">{{ $resumen['humedad_suelo'] ? $resumen['humedad_suelo']['min'] . ' / ' . $resumen['humedad_suelo']['max'] . ' %' : '—' }}</dd>
                        <dt>Suelo promedio</dt><dd data-r="suelo_prom">{{ $resumen['humedad_suelo']['prom'] ?? '—' }} %</dd>
                        <dt>Temp. mín. / máx.</dt><dd data-r="temp">{{ $resumen['temperatura'] ? $resumen['temperatura']['min'] . ' / ' . $resumen['temperatura']['max'] . ' °C' : '—' }}</dd>
                        <dt>Humedad aire prom.</dt><dd data-r="hum">{{ $resumen['humedad_aire']['prom'] ?? '—' }} %</dd>
                        <dt>Bomba encendida</dt><dd data-r="bomba">{{ $resumen['minutos_bomba'] }} min</dd>
                    </dl>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>Probar sin placa</h2></div>
                <div class="panel-body stack">
                    <p class="t-sec muted">Agrega lecturas simuladas realistas para ver gráficos, alertas y el riego automático funcionando.</p>
                    <div class="row">
                        <form method="POST" action="{{ route('sensores.simular', $d) }}" data-simular>@csrf<input type="hidden" name="cuantas" value="1"><button class="btn btn-sm" type="submit">+1 lectura</button></form>
                        <form method="POST" action="{{ route('sensores.simular', $d) }}" data-simular>@csrf<input type="hidden" name="cuantas" value="30"><button class="btn btn-sm" type="submit">+30 lecturas</button></form>
                    </div>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>Ajustes</h2></div>
                <form method="POST" action="{{ route('sensores.update', $d) }}" class="panel-body stack">@csrf @method('PUT')
                    <x-campo name="nombre" label="Nombre" :value="$d->nombre" required />
                    <div class="field">
                        <label for="parcela_id">Parcela</label>
                        <select id="parcela_id" name="parcela_id" class="select">
                            <option value="">Sin parcela</option>
                            @foreach($parcelas as $p)<option value="{{ $p->id }}" @selected($d->parcela_id === $p->id)>{{ $p->nombre }}</option>@endforeach
                        </select>
                        <span class="hint">Los umbrales de humedad se toman de la parcela (mín. y máx. de humedad).</span>
                    </div>
                    <input type="hidden" name="modelo" value="{{ $d->modelo }}">
                    <x-campo name="intervalo_seg" label="Enviar cada" type="number" :value="$d->intervalo_seg" min="10" max="3600" sufijo="seg" />
                    <label class="switch"><input type="checkbox" name="riego_automatico" value="1" @checked($d->riego_automatico)><span class="track"></span>Riego automático (el ESP32 enciende la bomba)</label>
                    <label class="switch"><input type="checkbox" name="activo" value="1" @checked($d->activo)><span class="track"></span>Dispositivo activo</label>
                    <button class="btn btn-primary" type="submit" data-ocupado="Guardando...">Guardar cambios</button>
                </form>
            </section>

            <section class="panel">
                <div class="panel-body stack">
                    <form method="POST" action="{{ route('sensores.token', $d) }}" data-confirmar="¿Generar un token nuevo?" data-confirmar-texto="El ESP32 dejará de enviar datos hasta que actualices su código." data-confirmar-verbo="Generar token">@csrf
                        <button class="btn btn-block" type="submit">Generar token nuevo</button></form>
                    <form method="POST" action="{{ route('sensores.destroy', $d) }}" data-confirmar="¿Eliminar {{ $d->nombre }}?" data-confirmar-texto="Se borrarán también sus {{ number_format($total, 0, ',', '.') }} lecturas. Descarga la data antes si la necesitas." data-confirmar-verbo="Eliminar dispositivo">@csrf @method('DELETE')
                        <button class="btn btn-danger btn-block" type="submit">Eliminar dispositivo</button></form>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/makiyaku/charts.js') }}?v={{ @filemtime(public_path('js/makiyaku/charts.js')) }}" defer></script>
<script defer>
document.addEventListener('DOMContentLoaded', function () {
  var RUTA = @json(route('sensores.datos', $d)), U = @json($umbrales), horas = 24, ultimoTs = {{ $r?->leido_en?->timestamp ?? 0 }};
  var EST = { en_linea: ['En línea', 'ok'], esperando: ['Esperando primera lectura', 'medio'], desconectado: ['Desconectado', 'alto'], pausado: ['Pausado', 'info'] };
  var $ = function (s) { return document.querySelector(s); }, put = function (k, v) { document.querySelectorAll('[data-v="' + k + '"]').forEach(function (e) { e.textContent = v; }); };
  var f = function (v, n) { return v === null || v === undefined ? '—' : MKCharts.fnum(v, n === undefined ? 1 : n); };

  function gauge(v) {
    MKCharts.medidor($('#g-suelo'), { valor: v === null || v === undefined ? 0 : v, max: 100, tam: 200, texto: v === null || v === undefined ? '—' : MKCharts.fnum(v, 0) + '%',
      zonas: [{ hasta: U.min, color: 'critico' }, { hasta: U.max, color: 'chart-1' }, { hasta: 100, color: 'medio' }] });
  }
  function pintar(j, animar) {
    var e = EST[j.estado] || EST.esperando, tag = $('[data-v="estado"]');
    tag.textContent = e[0]; tag.className = 'tag lvl lvl-' + e[1];
    put('total', MKCharts.fnum(j.total, 0));
    var u = j.ultima || {};
    gauge(u.humedad_suelo);
    put('temperatura', f(u.temperatura)); put('humedad_aire', f(u.humedad_aire, 0)); put('luz', f(u.luz, 0)); put('lluvia', f(u.lluvia, 0));
    put('temperatura_suelo', f(u.temperatura_suelo)); put('rssi', f(u.rssi, 0)); put('bateria', f(u.bateria, 2));
    put('bomba', u.bomba ? 'Regando' : 'Apagada'); put('motivo', j.orden.motivo); put('hace', u.hace || 'nunca');
    $('.bomba-card').setAttribute('data-bomba', u.bomba ? 1 : 0);
    if (animar && u.ts && u.ts !== ultimoTs) { document.querySelectorAll('.live-card').forEach(function (c) { c.classList.remove('flash-in'); void c.offsetWidth; c.classList.add('flash-in'); }); }
    ultimoTs = u.ts || ultimoTs;
    var R = j.resumen, rr = function (k, v) { var x = document.querySelector('[data-r="' + k + '"]'); if (x) x.textContent = v; };
    rr('lecturas', R.lecturas); rr('bomba', R.minutos_bomba + ' min');
    rr('suelo', R.humedad_suelo ? R.humedad_suelo.min + ' / ' + R.humedad_suelo.max + ' %' : '—'); rr('suelo_prom', (R.humedad_suelo ? R.humedad_suelo.prom : '—') + ' %');
    rr('temp', R.temperatura ? R.temperatura.min + ' / ' + R.temperatura.max + ' °C' : '—'); rr('hum', (R.humedad_aire ? R.humedad_aire.prom : '—') + ' %');

    var s = j.serie, vacio = !s.labels.length;
    $('[data-v="vacio"]').classList.toggle('hide', !vacio);
    $('#ch-suelo').style.display = $('#ch-ambiente').style.display = vacio ? 'none' : '';
    if (vacio) return;
    MKCharts.linea($('#ch-suelo'), { labels: s.labels, titulos: s.titulos, series: [{ nombre: 'Humedad del suelo', datos: s.humedad_suelo, color: 'chart-1', area: true }], alto: 220, unidadY: '%', yMin: 0, yMax: 100, maxX: 8,
      lineas: [{ valor: U.min, texto: 'Regar', color: 'critico' }, { valor: U.max, texto: 'Exceso', color: 'medio' }], fmtTip: function (v) { return f(v) + ' %'; } });
    MKCharts.linea($('#ch-ambiente'), { labels: s.labels, titulos: s.titulos, series: [{ nombre: 'Temperatura (°C)', datos: s.temperatura, color: 'chart-4' }, { nombre: 'Humedad del aire (%)', datos: s.humedad_aire, color: 'chart-5' }, { nombre: 'Luz (%)', datos: s.luz, color: 'chart-2', dash: '4 4' }], alto: 200, maxX: 8, fmtTip: function (v) { return f(v); } });
    document.dispatchEvent(new Event('mk:redibujar'));
  }
  function jalar(animar) {
    return fetch(RUTA + '?horas=' + horas, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); }).then(function (j) { if (j.success) pintar(j, animar); }).catch(function () { put('vivo', 'Sin conexión, reintentando...'); });
  }
  document.querySelectorAll('[data-horas]').forEach(function (b) {
    b.addEventListener('click', function () { horas = +b.dataset.horas; document.querySelectorAll('[data-horas]').forEach(function (x) { x.setAttribute('aria-pressed', x === b); }); jalar(false); });
  });
  $('[data-sync]').addEventListener('click', function () { var b = this; b.disabled = true; jalar(true).then(function () { b.disabled = false; MK.toast({ tipo: 'ok', titulo: 'Data actualizada', mensaje: 'Se trajeron las últimas lecturas del sensor.' }); }); });
  document.querySelectorAll('[data-simular]').forEach(function (fm) {
    fm.addEventListener('submit', function (e) {
      e.preventDefault(); var b = fm.querySelector('button'); b.disabled = true;
      fetch(fm.action, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new FormData(fm) })
        .then(function (r) { return r.json(); }).then(function (j) { MK.toast({ tipo: 'ok', titulo: j.creadas + ' lecturas de prueba agregadas' }); return jalar(true); })
        .finally(function () { b.disabled = false; });
    }, true);
  });
  var cod = $('[data-codigo]'), url = $('[data-url-api]');
  cod.addEventListener('click', function () { cod.href = @json(route('sensores.codigo', $d)) + '?url=' + encodeURIComponent(url.value.trim()); });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copiar]'); if (!b) return;
    var i = $(b.dataset.copiar); navigator.clipboard.writeText(i.value).then(function () { b.textContent = 'Copiado'; setTimeout(function () { b.textContent = 'Copiar'; }, 1600); });
  });
  jalar(false);
  setInterval(function () { if (!document.hidden) jalar(true); }, 10000);
});
</script>
@endpush
