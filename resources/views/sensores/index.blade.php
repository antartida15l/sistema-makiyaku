@extends('layouts.app')
@section('title', 'Sensores ESP32')

@section('content')
@php $estados = ['en_linea' => ['En línea', 'ok'], 'esperando' => ['Esperando primera lectura', 'medio'], 'desconectado' => ['Desconectado', 'alto'], 'pausado' => ['Pausado', 'info']]; @endphp
<header class="page-head">
    <div>
        <h1>Sensores ESP32</h1>
        <p>Conecta una placa ESP32 con sensores de humedad del suelo, temperatura, luz y lluvia. Makiyaku guarda cada lectura, la cruza con el clima y puede encender tu bomba de riego.</p>
    </div>
    <div class="head-actions">
        @if($totalLecturas)
            <a href="{{ route('sensores.exportar-todo') }}" class="btn"><x-icono name="descargar" :size="18" />Descargar toda la data (CSV)</a>
            <a href="{{ route('sensores.exportar-todo', ['formato' => 'json']) }}" class="btn btn-sm">JSON</a>
        @endif
        <button type="button" class="btn btn-primary" data-dlg-open="dlg-nuevo"><x-icono name="mas" :size="18" />Nuevo dispositivo</button>
    </div>
</header>

@if($dispositivos->isEmpty())
    <section class="panel">
        <div class="empty">
            <div class="esp-ilus" aria-hidden="true"><span></span><span></span><span></span></div>
            <h3>Todavía no tienes sensores</h3>
            <p>Registra tu ESP32, descarga el código ya configurado con tu token y súbelo desde Arduino IDE. Si aún no tienes la placa, puedes probar con lecturas simuladas.</p>
            <button type="button" class="btn btn-primary" data-dlg-open="dlg-nuevo">Registrar mi primer ESP32</button>
        </div>
    </section>
@else
    <div class="sensor-grid">
        @foreach($dispositivos as $d)
            @php [$txt, $nv] = $estados[$d->estado]; $r = $d->ultimaLectura; @endphp
            <a href="{{ route('sensores.show', $d) }}" class="sensor-card lvl lvl-{{ $nv }}">
                <div class="row between" style="flex-wrap:nowrap">
                    <div><div class="nm">{{ $d->nombre }}</div><div class="t-sec muted">{{ $d->parcela->nombre ?? 'Sin parcela' }} · {{ $d->modelo }}</div></div>
                    <span class="tag lvl lvl-{{ $nv }} {{ $d->estado === 'en_linea' ? 'vivo-tag' : '' }}">{{ $txt }}</span>
                </div>
                <div class="sensor-vals">
                    <div><span class="k">Suelo</span><span class="v num">{{ $r?->humedad_suelo !== null ? number_format($r->humedad_suelo, 0) . '%' : '—' }}</span></div>
                    <div><span class="k">Aire</span><span class="v num">{{ $r?->temperatura !== null ? number_format($r->temperatura, 1, ',', '') . '°' : '—' }}</span></div>
                    <div><span class="k">Humedad</span><span class="v num">{{ $r?->humedad_aire !== null ? number_format($r->humedad_aire, 0) . '%' : '—' }}</span></div>
                </div>
                @if($r?->humedad_suelo !== null)<div class="progress" aria-hidden="true"><i style="width:{{ min(100, $r->humedad_suelo) }}%"></i></div>@endif
                <div class="t-meta">{{ $d->ultima_conexion ? 'Última conexión ' . $d->ultima_conexion->diffForHumans() : 'Nunca se conectó' }}@if($d->riego_automatico) · Riego automático @endif</div>
            </a>
        @endforeach
    </div>
@endif

<section class="panel" style="margin-top:32px">
    <div class="panel-head"><h2>Cómo conectar tu ESP32 en 4 pasos</h2></div>
    <ol class="pasos">
        <li><strong>Registra el dispositivo</strong><span>Elige la parcela donde estará el sensor. Makiyaku crea un token único.</span></li>
        <li><strong>Arma el circuito</strong><span>Humedad de suelo en GPIO34, DHT22 en GPIO4, LDR en GPIO35, lluvia en GPIO32 y relé en GPIO26.</span></li>
        <li><strong>Sube el código</strong><span>Descarga el .ino, pon tu WiFi y la IP de tu PC. Corre <code>php artisan serve --host=0.0.0.0</code>.</span></li>
        <li><strong>Mira los datos en vivo</strong><span>Gráficos, alertas de suelo seco, riego automático y descarga de toda la data.</span></li>
    </ol>
</section>

<dialog class="dlg" id="dlg-nuevo" aria-labelledby="dlg-nuevo-t">
    <form method="POST" action="{{ route('sensores.store') }}">@csrf
        <div class="dlg-head"><h3 id="dlg-nuevo-t">Nuevo dispositivo ESP32</h3></div>
        <div class="dlg-body stack">
            <x-campo name="nombre" label="Nombre" placeholder="Ej. Sensor parcela norte" required autofocus />
            <div class="field">
                <label for="parcela_id">Parcela</label>
                <select id="parcela_id" name="parcela_id" class="select">
                    <option value="">Sin parcela por ahora</option>
                    @foreach($parcelas as $p)<option value="{{ $p->id }}" @selected(old('parcela_id') == $p->id)>{{ $p->nombre }}</option>@endforeach
                </select>
                <span class="hint">Las lecturas se usan para las alertas y el riego de esta parcela.</span>
            </div>
            <div class="form-grid">
                <x-campo name="modelo" label="Placa" value="ESP32" opcional />
                <x-campo name="intervalo_seg" label="Enviar cada" type="number" value="60" min="10" max="3600" sufijo="seg" />
            </div>
        </div>
        <div class="dlg-foot"><button type="button" class="btn" data-dlg-close>Cancelar</button><button type="submit" class="btn btn-primary" data-ocupado="Creando...">Crear dispositivo</button></div>
    </form>
</dialog>
@if($errors->any())<script>document.addEventListener('DOMContentLoaded',function(){var d=document.getElementById('dlg-nuevo');if(d&&d.showModal)d.showModal();});</script>@endif
@endsection
