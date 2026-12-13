@extends('layouts.app')
@section('title', 'Panel')

@section('content')
@php
    $nombre = explode(' ', trim(auth()->user()->name))[0];
    $fmtL = fn ($l) => $l >= 10000 ? number_format($l / 1000, 1, ',', '.') . ' m³' : number_format($l, 0, ',', '.') . ' L';
    $nivelTxt = ['critico' => 'Urgente', 'alto' => 'Hoy', 'medio' => 'Pronto', 'info' => 'Aviso', 'ok' => 'Al día'];
@endphp

<header class="page-head">
    <div>
        <h1>{{ $saludo }}, {{ $nombre }}</h1>
        <p>{{ now()->translatedFormat('l j \d\e F') }}. @if($kpis['riego_hoy'] > 0) Tienes {{ $kpis['riego_hoy'] }} {{ $kpis['riego_hoy'] === 1 ? 'parcela que necesita' : 'parcelas que necesitan' }} riego. @elseif($kpis['parcelas'] > 0) Ninguna parcela necesita riego por ahora. @else Empieza registrando tu primera parcela. @endif</p>
    </div>
    <div class="head-actions">
        @if($kpis['parcelas'] > 0)
        <form method="POST" action="{{ route('alertas.refrescar') }}">@csrf
            <button class="btn" type="submit" data-ocupado="Actualizando..."><x-icono name="actualizar" :size="18" />Actualizar clima y alertas</button>
        </form>
        @endif
        <a href="{{ route('parcelas.create') }}" class="btn btn-primary"><x-icono name="mas" :size="18" />Nueva parcela</a>
    </div>
</header>

@if($kpis['parcelas'] === 0)
    <section class="panel">
        <div class="empty">
            <x-icono name="parcela" :size="40" :stroke="1.5" />
            <h3>Aún no tienes parcelas</h3>
            <p>Registra una parcela con su cultivo y ubicación. Con eso Makiyaku empieza a traer el clima y a calcular cuándo regar.</p>
            <a href="{{ route('parcelas.create') }}" class="btn btn-primary">Crear parcela</a>
        </div>
    </section>
@else
<div class="stack-lg">
    <section class="hero-metricas" aria-label="Resumen">
        <div class="salud">
            <div id="ch-salud" aria-label="Salud del campo: {{ $metricas['salud']['valor'] }} de 100"></div>
            <div><span class="l">Salud del campo</span><strong class="salud-txt" style="color:var(--{{ $metricas['salud']['color'] }})">{{ $metricas['salud']['texto'] }}</strong><span class="t-meta">Según las alertas activas de tus {{ $kpis['parcelas'] }} {{ $kpis['parcelas'] === 1 ? 'parcela' : 'parcelas' }}</span></div>
        </div>
        <div class="kpis kpis-6">
            <div class="figure"><span class="l">Parcelas activas</span><span class="v" data-contar>{{ $kpis['parcelas'] }}</span><span class="d">{{ number_format($kpis['area'] / 10000, 2, ',', '.') }} ha · {{ $metricas['con_gps'] }} con GPS</span></div>
            <div class="figure"><span class="l">Necesitan riego</span><span class="v" data-contar>{{ $kpis['riego_hoy'] }}</span><span class="d">{{ $kpis['riego_hoy'] ? 'Mira el registro de abajo' : 'Todo al día' }}</span></div>
            <div class="figure"><span class="l">Alertas activas</span><span class="v" data-contar>{{ $kpis['alertas'] }}</span><span class="d">{{ $kpis['criticas'] }} {{ $kpis['criticas'] === 1 ? 'crítica' : 'críticas' }} · {{ $metricas['alertas14'] }} en 14 días</span></div>
            <div class="figure"><span class="l">Agua en 14 días</span><span class="v">{{ $fmtL($kpis['agua14']) }}</span>
                <span class="d">@if($kpis['agua_cambio'] === null) Sin riegos antes @else <span class="delta {{ $kpis['agua_cambio'] > 0 ? 'up' : ($kpis['agua_cambio'] < 0 ? 'down' : '') }}">{{ $kpis['agua_cambio'] > 0 ? '+' : '' }}{{ $kpis['agua_cambio'] }}%</span> frente a 14 días antes @endif</span></div>
            <div class="figure"><span class="l">Riegos en 30 días</span><span class="v" data-contar>{{ $metricas['riegos30'] }}</span><span class="d">{{ number_format($metricas['litros_m2'], 1, ',', '.') }} L/m² aplicados</span></div>
            <div class="figure"><span class="l">Sensores en línea</span><span class="v">{{ $metricas['sensores_linea'] }}<small>/{{ $metricas['sensores'] }}</small></span><span class="d">@if($metricas['proxima_cosecha']) Próx. cosecha: {{ $metricas['proxima_cosecha']['faltan'] ? 'en ' . $metricas['proxima_cosecha']['faltan'] . ' días' : 'lista' }} @else ESP32 conectados @endif</span></div>
        </div>
    </section>

    <div class="grid g-main">
        <div class="stack-lg" style="min-width:0">
            {{-- Registro del campo --}}
            <section aria-labelledby="h-campo">
                <div class="row between" style="margin-bottom:12px"><h2 id="h-campo">Hoy en el campo</h2><a href="{{ route('parcelas.index') }}" class="t-sec">Ver todas las parcelas</a></div>
                <div class="ledger">
                    <div class="ledger-head"><span></span><span>Parcela</span><span>Riego</span><span>Clima ahora</span><span></span></div>
                    @foreach($registro as $p)
                        @php
                            $a = $p->alertas->where('grupo', 'riego')->first();
                            $tono = $p->tono_riego; $c = $p->climaActual;
                            $otras = $p->alertas->where('grupo', '!=', 'riego');
                        @endphp
                        <a href="{{ route('parcelas.show', $p) }}" class="ledger-row">
                            <x-gota :nivel="$p->nivel_agua" :tono="$tono" />
                            <div class="row" style="flex-wrap:nowrap;gap:12px">@if($p->cultivo)<img src="{{ $p->cultivo->foto }}" alt="" class="crop-mini" loading="lazy">@endif<div><div class="nm">{{ $p->nombre }}</div><div class="sub">{{ $p->cultivo?->nombreCultivo ?? 'Sin cultivo' }}, {{ number_format($p->area, 0, ',', '.') }} m²</div></div></div>
                            <div>
                                <span class="tag lvl lvl-{{ $a ? $a->nivel : 'ok' }}">{{ $a ? ($nivelTxt[$a->nivel] ?? 'Aviso') : 'Al día' }}</span>
                                <div class="sub" style="margin-top:4px">@if($a) {{ $a->titulo }} @elseif($p->proximo_riego_estimado) Próximo riego el {{ $p->proximo_riego_estimado->translatedFormat('j M') }} @else Sin fecha de riego @endif</div>
                            </div>
                            <div>
                                @if($c)<div class="big">{{ number_format($c->temperatura, 0) }}&nbsp;°C</div><div class="sub">{{ $c->descripcion }}@if($c->temp_min_prevista !== null), mín. {{ number_format($c->temp_min_prevista, 0) }}°@endif</div>
                                @else<div class="sub">Sin clima todavía</div>@endif
                            </div>
                            <div class="row" style="gap:4px">
                                @foreach($otras->take(2) as $o)<span class="tag lvl lvl-{{ $o->nivel }} plain" title="{{ $o->titulo }}"><x-icono :name="$o->icono" :size="14" /></span>@endforeach
                                <x-icono name="derecha" :size="18" />
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>

            {{-- Agua --}}
            <section class="panel" aria-labelledby="h-agua">
                <div class="panel-head"><h2 id="h-agua">Agua aplicada, últimos 14 días</h2><a href="{{ route('reportes.ver', ['tipo' => 'agua']) }}" class="t-sec">Ver reporte</a></div>
                <div class="panel-body">
                    @if($kpis['agua14'] > 0)
                        <div id="ch-agua" aria-label="Litros de agua aplicados por día"></div>
                    @else
                        <div class="empty" style="padding:24px 0"><h3>Sin riegos en este periodo</h3><p>Cuando registres un riego en una parcela, aquí verás cuánta agua usaste cada día.</p><a href="{{ route('parcelas.index') }}" class="btn">Elegir una parcela</a></div>
                    @endif
                </div>
            </section>

            <div class="grid g-2" style="gap:24px">
                <section class="panel" aria-labelledby="h-aguap">
                    <div class="panel-head"><h2 id="h-aguap">Agua por parcela</h2><span class="t-meta">30 días</span></div>
                    <div class="panel-body">@if($aguaParcela->count())<div id="ch-aguap" aria-label="Litros por parcela en 30 días"></div>@else<p class="t-sec muted">Registra riegos para comparar el consumo de cada parcela.</p>@endif</div>
                </section>
                <section class="panel" aria-labelledby="h-al14">
                    <div class="panel-head"><h2 id="h-al14">Alertas por día</h2><span class="t-meta">14 días</span></div>
                    <div class="panel-body">@if($metricas['alertas14'])<div id="ch-al14" aria-label="Alertas creadas por día y nivel"></div>@else<p class="t-sec muted">Sin alertas en los últimos 14 días.</p>@endif</div>
                </section>
            </div>

            <section class="panel" aria-labelledby="h-clima">
                <div class="panel-head">
                    <h2 id="h-clima">Próximas 48 horas</h2>
                    @if($parcelas->filter(fn($p) => $p->tiene_gps)->count())
                    <div class="row"><label for="sel-parcela" class="sr-only">Parcela</label>
                        <select id="sel-parcela" class="select" style="min-height:36px;width:auto">
                            @foreach($parcelas->filter(fn($p) => $p->tiene_gps) as $p)<option value="{{ $p->id }}" @selected($parcelaClima && $parcelaClima->id === $p->id)>{{ $p->nombre }}</option>@endforeach
                        </select>
                        <a href="{{ route('clima.index', ['parcela' => $parcelaClima?->id]) }}" id="lnk-clima" class="btn btn-sm">Clima completo</a>
                    </div>
                    @endif
                </div>
                <div class="panel-body">
                    @if($parcelaClima)
                        
                        <div class="metric-head"><span class="vivo">En vivo de Open-Meteo</span><span class="t-meta" data-a-meta>Cargando...</span></div>
                        <div class="agro agro-12" id="agro-dash" style="margin-bottom:20px">
                            <div class="agro-card" style="--k:var(--chart-4)"><span class="l"><x-icono name="termometro" :size="16" />Temperatura ahora</span><span class="v"><span data-a="temp">-</span><small>°C</small></span><span class="d" data-a="d-sens">Sensación —</span></div>
                            <div class="agro-card" style="--k:var(--chart-5)"><span class="l"><x-icono name="agua" :size="16" />Humedad relativa</span><span class="v"><span data-a="humedad">-</span><small>%</small></span><span class="d" data-a="d-rocio">Punto de rocío —</span></div>
                            <div class="agro-card" style="--k:var(--turquesa)"><span class="l"><x-icono name="actividad" :size="16" />ET₀ hoy</span><span class="v"><span data-a="et0">-</span><small>mm</small></span><span class="d">agua que se evapora</span></div>
                            <div class="agro-card" style="--k:var(--lima-hondo)"><span class="l"><x-icono name="tierra" :size="16" />Humedad del suelo</span><span class="v"><span data-a="suelo">-</span><small>%</small></span><span class="d" data-a="d-suelo">capa de 0 a 9 cm</span></div>
                            <div class="agro-card" style="--k:var(--chart-5)"><span class="l"><x-icono name="lluvia" :size="16" />Prob. de lluvia</span><span class="v"><span data-a="prob">-</span><small>%</small></span><span class="d" data-a="d-lluvia">en 24 horas</span></div>
                            <div class="agro-card" style="--k:var(--medio)"><span class="l"><x-icono name="nube" :size="16" />Lluvia 72 h</span><span class="v"><span data-a="lluvia72">-</span><small>mm</small></span><span class="d" data-a="d-helada">horas bajo 0 °C: —</span></div>
                            <div class="agro-card" style="--k:var(--chart-3)"><span class="l"><x-icono name="viento" :size="16" />Viento</span><span class="v"><span data-a="viento">-</span><small>km/h</small></span><span class="d" data-a="d-rafaga">ráfagas —</span></div>
                            <div class="agro-card" style="--k:var(--alto)"><span class="l"><x-icono name="sol" :size="16" />Índice UV máx.</span><span class="v"><span data-a="uv">-</span><small></small></span><span class="d" data-a="d-uv">—</span></div>
                            <div class="agro-card" style="--k:var(--chart-6)"><span class="l"><x-icono name="medidor" :size="16" />Déficit de vapor</span><span class="v"><span data-a="vpd">-</span><small>kPa</small></span><span class="d" data-a="d-vpd">estrés de la planta</span></div>
                            <div class="agro-card" style="--k:var(--chart-4)"><span class="l"><x-icono name="calor" :size="16" />Radiación solar</span><span class="v"><span data-a="radiacion">-</span><small>kWh/m²</small></span><span class="d" data-a="d-sol">horas de sol —</span></div>
                            <div class="agro-card" style="--k:var(--salvia)"><span class="l"><x-icono name="termometro" :size="16" />Temp. del suelo</span><span class="v"><span data-a="suelo_temp">-</span><small>°C</small></span><span class="d">a 6 cm</span></div>
                            <div class="agro-card" style="--k:var(--chart-3)"><span class="l"><x-icono name="capas" :size="16" />Presión</span><span class="v"><span data-a="presion">-</span><small>hPa</small></span><span class="d" data-a="d-nubes">nubosidad —</span></div>
                        </div>
                        <div class="ventanas" id="ventanas"><div><x-icono name="agua" :size="18" /><span>Mejor hora para regar: <strong data-a="v-riego">—</strong></span></div><div><x-icono name="viento" :size="18" /><span>Mejor hora para fumigar: <strong data-a="v-fumigar">—</strong></span></div><div><x-icono name="termometro" :size="18" /><span>Mín. <strong data-a="tmin-t">—</strong> · Máx. <strong data-a="tmax-t">—</strong></span></div></div>
                        <div id="ch-temp" aria-label="Temperatura prevista"></div>
                        <div id="ch-lluvia" aria-label="Lluvia prevista" style="margin-top:8px"></div>
                        <div class="grid g-2" style="margin-top:16px;gap:16px">
                            <div><h3 class="mini-h">Humedad y viento</h3><div id="ch-humviento" aria-label="Humedad relativa y viento"></div></div>
                            <div><h3 class="mini-h">Déficit de vapor y UV</h3><div id="ch-vpd" aria-label="Déficit de presión de vapor e índice UV"></div></div>
                        </div>
                        <div class="row between" style="margin-top:24px;margin-bottom:8px"><h3 class="mini-h" style="margin:0">Próximos días, hora por hora</h3>
                            <div class="segmented" role="group" aria-label="Variable del mapa"><button type="button" aria-pressed="true" data-mapa="temp">Temperatura</button><button type="button" aria-pressed="false" data-mapa="prob">Prob. de lluvia</button></div></div>
                        <div id="ch-semana" aria-label="Mapa de calor de los próximos días por hora"></div>
                        <p id="msg-clima" class="t-sec muted hide"></p>
                    @else
                        <div class="empty" style="padding:24px 0"><h3>Todavía no hay clima</h3><p>Agrega las coordenadas GPS a una parcela para ver su pronóstico aquí.</p></div>
                    @endif
                </div>
            </section>
        </div>

        <aside class="stack-lg" style="min-width:0">
            @if($cosechas->count())
            <section class="panel" aria-labelledby="h-cos">
                <div class="panel-head"><h2 id="h-cos">Calendario de cosecha</h2></div>
                <ul class="cosechas">
                    @foreach($cosechas as $co)
                        <li><a href="{{ route('parcelas.show', $co['parcela']) }}">
                            <img src="{{ $co['parcela']->cultivo->foto }}" alt="" loading="lazy">
                            <span class="body"><span class="row between"><span class="title">{{ $co['parcela']->nombre }}</span><span class="t-meta">{{ $co['faltan'] ? 'faltan ' . $co['faltan'] . ' d' : 'lista' }}</span></span>
                                <span class="t-meta">{{ $co['parcela']->cultivo->nombreCultivo }} · {{ $co['fecha']->translatedFormat('j M') }}</span>
                                <span class="prog" role="progressbar" aria-valuenow="{{ $co['progreso'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Avance del ciclo"><i style="width:{{ $co['progreso'] }}%"></i></span></span>
                        </a></li>
                    @endforeach
                </ul>
            </section>
            @endif

            <section class="panel" aria-labelledby="h-sens">
                <div class="panel-head"><h2 id="h-sens">Sensores ESP32</h2><a href="{{ route('sensores.index') }}" class="t-sec">{{ $dispositivos->count() ? 'Ver todos' : 'Conectar' }}</a></div>
                @forelse($dispositivos as $dv)
                    @php $lr = $dv->ultimaLectura; @endphp
                    <a href="{{ route('sensores.show', $dv) }}" class="item" style="color:inherit;border-top:1px solid var(--border)">
                        <span class="ic" style="--c:var(--{{ $dv->en_linea ? 'ok' : 'ink-3' }});--c-soft:var(--{{ $dv->en_linea ? 'ok-soft' : 'surface-3' }})"><x-icono name="gps" :size="20" /></span>
                        <span class="body"><span class="title">{{ $dv->nombre }}</span><br><span class="t-sec muted">{{ $dv->parcela->nombre ?? 'Sin parcela' }} · {{ $dv->en_linea ? 'en línea' : ($dv->ultima_conexion ? $dv->ultima_conexion->diffForHumans() : 'sin conexión') }}</span></span>
                        <span class="num" style="font-size:var(--t-lg);font-weight:600">{{ $lr?->humedad_suelo !== null ? number_format($lr->humedad_suelo, 0) . '%' : '—' }}</span>
                    </a>
                @empty
                    <div class="empty" style="padding:24px"><p>Conecta un ESP32 para medir la humedad real del suelo y regar automáticamente.</p><a href="{{ route('sensores.index') }}" class="btn btn-sm">Conectar sensor</a></div>
                @endforelse
            </section>

            <section class="panel" aria-labelledby="h-api">
                <div class="panel-head"><h2 id="h-api">Estado de las APIs</h2><span class="t-meta">hoy</span></div>
                <ul class="api-list">
                    @foreach($apis as $ap)
                        <li class="lvl lvl-{{ ['ok' => 'ok', 'falla' => 'critico', 'sin_uso' => 'info'][$ap['estado']] }}">
                            <span class="api-dot"></span>
                            <span class="api-n">{{ $ap['nombre'] }}<span class="t-meta">{{ $ap['llamadas'] ? number_format($ap['llamadas'], 0, ',', '.') . ' llamadas · ' . $ap['exito'] . '% éxito' : 'Sin llamadas hoy' }}</span></span>
                            <span class="api-ms num">{{ $ap['latencia'] !== null ? $ap['latencia'] . ' ms' : '—' }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="panel" aria-labelledby="h-alertas">
                <div class="panel-head"><h2 id="h-alertas">Alertas</h2><a href="{{ route('alertas.index') }}" class="t-sec">Ver todas</a></div>
                @forelse($alertas as $a)
                    <a href="{{ route('alertas.index') }}" class="item lvl lvl-{{ $a->nivel }}" style="color:inherit;border-top:1px solid var(--border)">
                        <span class="ic"><x-icono :name="$a->icono" :size="20" /></span>
                        <span class="body"><span class="title">{{ $a->titulo }}</span><br><span class="t-sec muted">{{ $a->parcela->nombre ?? '' }}</span></span>
                        <span class="tag lvl lvl-{{ $a->nivel }}">{{ $a->etiqueta_nivel }}</span>
                    </a>
                @empty
                    <div class="empty" style="padding:32px 24px"><x-icono name="ok" :size="32" /><h3>Sin alertas</h3><p>Todo está en orden. Te avisaremos si algo cambia.</p></div>
                @endforelse
            </section>

            @if($recomendaciones->count())
            <section class="panel" aria-labelledby="h-reco">
                <div class="panel-head"><h2 id="h-reco">Recomendado para ti</h2><a href="{{ route('recomendaciones.todas') }}" class="t-sec">Ver todas</a></div>
                @foreach($recomendaciones as $r)
                    <div class="item" style="border-top:1px solid var(--border)">
                        <span class="ic"><x-icono :name="$r->icono" :size="20" /></span>
                        <span class="body"><span class="title">{{ $r->titulo }}</span><br><span class="t-sec muted">{{ $r->parcela->nombre ?? '' }}</span></span>
                    </div>
                @endforeach
            </section>
            @endif

            <section class="panel" aria-labelledby="h-cult">
                <div class="panel-head"><h2 id="h-cult">Superficie por cultivo</h2></div>
                <div class="panel-body">
                    <div id="ch-cultivos" aria-label="Superficie por cultivo"></div>
                    <ul class="legend" style="list-style:none;padding:0;margin:16px 0 0;flex-direction:column;gap:8px">
                        @foreach($distribucion as $i => $d)
                            <li class="row between" style="flex-wrap:nowrap"><span class="row" style="flex-wrap:nowrap;gap:10px">@if($d['foto'])<img src="{{ $d['foto'] }}" alt="" class="crop-mini" style="width:32px;height:32px;border-radius:8px;box-shadow:0 0 0 2px var(--chart-{{ ($i % 6) + 1 }})" loading="lazy">@else<i style="background:var(--chart-{{ ($i % 6) + 1 }})"></i>@endif{{ $d['nombre'] }}</span><span class="num">{{ number_format($d['valor'], 0, ',', '.') }} m²</span></li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section class="panel" aria-labelledby="h-act">
                <div class="panel-head"><h2 id="h-act">Actividad reciente</h2></div>
                <div class="panel-body">
                    @if($actividad->isEmpty())<p class="t-sec muted">Todavía no hay actividad.</p>@else
                    <ul class="timeline">
                        @foreach($actividad as $x)
                            <li class="lvl lvl-{{ $x['nivel'] }}" style="--c:var(--{{ $x['nivel'] === 'ok' ? 'ok' : $x['nivel'] }})"><div style="font-size:var(--t-sec)">{{ $x['texto'] }}</div><div class="t-meta">{{ $x['cuando']->diffForHumans() }}</div></li>
                        @endforeach
                    </ul>@endif
                </div>
            </section>
        </aside>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('js/makiyaku/charts.js') }}?v={{ @filemtime(public_path('js/makiyaku/charts.js')) }}" defer></script>
<script defer>
document.addEventListener('DOMContentLoaded', function () {
  var fL = function (v) { return v >= 10000 ? MKCharts.fnum(v / 1000, 1) + ' m³' : MKCharts.fnum(v, 0) + ' L'; };
  var agua = document.getElementById('ch-agua');
  if (agua) MKCharts.barras(agua, { labels: @json($serieAgua['labels']), series: [{ nombre: 'Agua', datos: @json($serieAgua['datos']), color: 'chart-1' }], alto: 220, maxX: 7, fmtY: function (v) { return v >= 1000 ? MKCharts.fnum(v / 1000) + 'k' : MKCharts.fnum(v); }, fmtTip: function (v) { return fL(v); }, unidadY: 'L' });
  MKCharts.anillo(document.getElementById('ch-salud'), { valor: {{ $metricas['salud']['valor'] }}, max: 100, sub: 'de 100', color: @json($metricas['salud']['color']), tam: 112 });
  var ap = document.getElementById('ch-aguap');
  if (ap) MKCharts.barrasH(ap, { items: @json($aguaParcela), fmt: fL, color: 'chart-1' });
  var al = document.getElementById('ch-al14');
  if (al) MKCharts.barras(al, { labels: @json($serieAlertas['labels']), apilado: true, enteros: true, alto: 200, maxX: 7, series: [
    { nombre: 'Críticas', datos: @json($serieAlertas['critico']), color: 'critico' }, { nombre: 'Altas', datos: @json($serieAlertas['alto']), color: 'alto' },
    { nombre: 'Medias', datos: @json($serieAlertas['medio']), color: 'medio' }, { nombre: 'Info', datos: @json($serieAlertas['info']), color: 'chart-5' }], fmtY: function (v) { return MKCharts.fnum(v, 0); } });
  var dona = document.getElementById('ch-cultivos');
  if (dona) MKCharts.dona(dona, { items: @json($distribucion->map(fn($d) => ['nombre' => $d['nombre'], 'valor' => $d['valor']])->values()), centro: { valor: '{{ number_format($kpis['area'] / 10000, 1, ',', '.') }} ha', texto: 'sembradas' }, unidad: 'm²' });

  var sel = document.getElementById('sel-parcela'); if (!sel) return;
  var rutaP = @json(route('dashboard.pronostico')), rutaC = @json(route('clima.index'));
  function cargar() {
    var id = sel.value, msg = document.getElementById('msg-clima');
    document.getElementById('lnk-clima').href = rutaC + '?parcela=' + id;
    fetch(rutaP + '?parcela_id=' + id, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j.success) { msg.textContent = j.message; msg.classList.remove('hide'); return; } msg.classList.add('hide');
      var dd = j.data, ag = j.agro || {}, f1 = function (v) { return v === null || v === undefined ? '-' : MKCharts.fnum(v, 1); };
      var put = function (k, t) { var e = document.querySelector('[data-a="' + k + '"]'); if (e) e.textContent = t; };
      var f0 = function (v) { return v === null || v === undefined ? '-' : MKCharts.fnum(v, 0); };
      ['temp', 'et0', 'suelo', 'lluvia72', 'radiacion', 'suelo_temp'].forEach(function (k) { put(k, f1(ag[k])); });
      put('humedad', f0(ag.humedad)); put('prob', f0(ag.prob)); put('viento', f0(ag.viento)); put('uv', f1(ag.uv)); put('presion', f0(ag.presion));
      put('vpd', ag.vpd === null || ag.vpd === undefined ? '-' : MKCharts.fnum(ag.vpd, 2));
      put('d-sens', 'Sensación ' + f1(ag.sensacion) + ' °C'); put('d-rocio', 'Punto de rocío ' + f1(ag.rocio) + ' °C');
      put('d-lluvia', f1(ag.lluvia) + ' mm en 24 horas'); put('d-helada', 'Horas bajo 0 °C: ' + ag.helada72 + ' · bajo 7 °C: ' + ag.frio72);
      put('d-rafaga', 'Ráfagas de ' + f0(ag.rafaga) + ' km/h');
      put('d-uv', ag.uv === null ? '-' : (ag.uv < 3 ? 'Bajo' : ag.uv < 6 ? 'Moderado' : ag.uv < 8 ? 'Alto' : ag.uv < 11 ? 'Muy alto' : 'Extremo'));
      put('d-vpd', ag.vpd === null ? '-' : (ag.vpd < .4 ? 'Muy húmedo: riesgo de hongos' : ag.vpd <= 1.5 ? 'Rango ideal' : 'La planta pierde mucha agua'));
      put('d-sol', 'Horas de sol ' + f1(ag.horas_sol) + ' · ' + (ag.amanecer || '') + '–' + (ag.atardecer || ''));
      put('d-nubes', 'Nubosidad ' + f0(ag.nubes) + '%' + (ag.isoterma ? ' · 0 °C a ' + MKCharts.fnum(ag.isoterma, 0) + ' m' : ''));
      put('v-riego', ag.ventana_riego || 'sin ventana buena en 24 h'); put('v-fumigar', ag.ventana_fumigar || 'sin ventana buena en 24 h');
      put('tmin-t', f1(ag.tmin) + ' °C' + (ag.tmin_hora ? ' a las ' + ag.tmin_hora : '')); put('tmax-t', f1(ag.tmax) + ' °C' + (ag.tmax_hora ? ' a las ' + ag.tmax_hora : ''));
      var meta = document.querySelector('[data-a-meta]'); if (meta) meta.textContent = j.parcela + (j.elevacion ? ' · ' + MKCharts.fnum(j.elevacion, 0) + ' msnm' : '') + ' · consultado ' + j.consultado + (j.desactualizado ? ' (sin conexión, datos guardados)' : '');
      if (window.MKContar) MKContar(document.getElementById('agro-dash'));
      MKCharts.linea(document.getElementById('ch-temp'), { rangos: [24, 48], labels: dd.labels, titulos: dd.titulos, series: [{ nombre: 'Temperatura', datos: dd.temp, color: 'chart-1', area: true }], alto: 190, unidadY: '°C', fmtY: function (v) { return MKCharts.fnum(v, 0); }, fmtTip: function (v) { return MKCharts.fnum(v, 1) + ' °C'; }, lineas: [{ valor: 0, texto: 'Helada', color: 'medio' }], ahora: 0, maxX: 8 });
      MKCharts.barras(document.getElementById('ch-lluvia'), { rangos: [24, 48], labels: dd.labels, titulos: dd.titulos, series: [{ nombre: 'Lluvia', datos: dd.lluvia, color: 'chart-2' }], linea: { nombre: 'Probabilidad', datos: dd.prob, color: 'chart-3', max: 100, fmt: function (v) { return MKCharts.fnum(v, 0) + '%'; } }, alto: 150, unidadY: 'mm', fmtY: function (v) { return MKCharts.fnum(v, 1); }, fmtTip: function (v) { return MKCharts.fnum(v, 1) + ' mm'; }, maxX: 8 });
      MKCharts.linea(document.getElementById('ch-humviento'), { rangos: [24, 48], labels: dd.labels, titulos: dd.titulos, series: [{ nombre: 'Humedad (%)', datos: dd.humedad, color: 'chart-5', area: true }, { nombre: 'Viento (km/h)', datos: dd.viento, color: 'chart-3' }], alto: 170, maxX: 6, fmtTip: function (v) { return f1(v); } });
      MKCharts.linea(document.getElementById('ch-vpd'), { rangos: [24, 48], labels: dd.labels, titulos: dd.titulos, series: [{ nombre: 'VPD (kPa)', datos: dd.vpd, color: 'chart-6', area: true }, { nombre: 'Índice UV', datos: dd.uv, color: 'chart-4' }], alto: 170, maxX: 6, lineas: [{ valor: 1.5, texto: 'Estrés', color: 'alto' }], fmtTip: function (v) { return f1(v); } });
      semana = j.semana; pintarSemana();
      document.dispatchEvent(new Event('mk:redibujar'));
    }).catch(function () { msg.textContent = 'No se pudo cargar el pronóstico.'; msg.classList.remove('hide'); });
  }
  var semana = null, varMapa = 'temp';
  function pintarSemana() {
    var host = document.getElementById('ch-semana'); if (!host || !semana || !semana.dias.length) return;
    var horas = []; for (var i = 0; i < 24; i++) horas.push(String(i).padStart(2, '0') + 'h');
    var esT = varMapa === 'temp';
    MKCharts.calor(host, { filas: semana.dias.map(function (dn, k) { return { nombre: dn, valores: semana[varMapa][k] }; }), columnas: horas,
      escala: esT ? 'temp' : 'lluvia', min: esT ? undefined : 0, max: esT ? undefined : 100, izq: 58,
      fmt: function (v) { return esT ? MKCharts.fnum(v, 1) + ' °C' : MKCharts.fnum(v, 0) + '%'; } });
  }
  document.querySelectorAll('[data-mapa]').forEach(function (b) { b.addEventListener('click', function () {
    document.querySelectorAll('[data-mapa]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); varMapa = b.dataset.mapa;
    var host = document.getElementById('ch-semana'); host.querySelectorAll('svg').forEach(function (x) { x.remove(); }); pintarSemana(); }); });
  sel.addEventListener('change', cargar); cargar();
});
</script>
@endpush
