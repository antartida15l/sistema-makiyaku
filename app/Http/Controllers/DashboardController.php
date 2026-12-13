<?php

namespace App\Http\Controllers;

use App\Models\Alerta;
use App\Models\Dispositivo;
use App\Services\ApiMetricas;
use App\Models\EventoRiego;
use App\Models\Parcela;
use App\Models\Recomendacion;
use App\Services\ClimaCompletoService;
use App\Services\MonitoreoService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private MonitoreoService $monitoreo, private ClimaCompletoService $clima)
    {
    }

    public function index(Request $request)
    {
        $u = $request->user();

        // Sin cron (XAMPP) esto mantiene clima y alertas al dia, como mucho cada 15 minutos.
        $this->monitoreo->refrescarSiHaceFalta($u->id);

        $parcelas = Parcela::where('user_id', $u->id)->activas()
            ->with(['cultivo', 'ubicacion', 'climaActual', 'alertas' => fn ($q) => $q->where('archivada', false)])->get();

        $ids = $parcelas->pluck('id');
        $hoy = Carbon::today();

        // Agua: ultimos 14 dias y comparacion con los 14 anteriores
        $eventos = EventoRiego::whereIn('parcela_id', $ids)->where('fecha_riego', '>=', $hoy->copy()->subDays(29))->get();
        $serieAgua = ['labels' => [], 'datos' => []];
        for ($i = 13; $i >= 0; $i--) {
            $f = $hoy->copy()->subDays($i);
            $serieAgua['labels'][] = $f->format('d/m');
            $serieAgua['datos'][] = round($eventos->filter(fn ($e) => $e->fecha_riego->isSameDay($f))->sum('cantidad_agua'));
        }
        $agua14 = array_sum($serieAgua['datos']);
        $aguaAnt = round($eventos->filter(fn ($e) => $e->fecha_riego->lt($hoy->copy()->subDays(13)) && $e->fecha_riego->gte($hoy->copy()->subDays(27)))->sum('cantidad_agua'));

        $activas = Alerta::porUsuario($u->id)->activas();
        $alertas = (clone $activas)->with('parcela:id,nombre')->ordenarPorUrgencia()->limit(5)->get();

        // Registro del campo: primero lo mas urgente
        $orden = ['critico' => 0, 'alto' => 1, 'medio' => 2];
        $registro = $parcelas->sortBy(function (Parcela $p) use ($orden) {
            $a = $p->alertas->where('grupo', Alerta::GRUPO_RIEGO)->first();

            return $a ? ($orden[$a->nivel] ?? 3) : 4 + $p->nivel_agua / 100;
        })->values()->take(8);

        $distribucion = $parcelas->groupBy(fn ($p) => $p->cultivo?->nombreCultivo ?? 'Sin cultivo')
            ->map(fn ($g, $nombre) => ['nombre' => $nombre, 'valor' => round((float) $g->sum('area')), 'foto' => $g->first()->cultivo?->foto])->sortByDesc('valor')->values();

        // Actividad reciente: riegos y alertas mezclados por fecha
        $actividad = collect()
            ->merge(EventoRiego::whereIn('parcela_id', $ids)->with('parcela:id,nombre')->latest('fecha_riego')->limit(5)->get()->map(fn ($e) => [
                'cuando' => $e->fecha_riego, 'icono' => 'agua', 'nivel' => 'ok', 'texto' => 'Riego en ' . ($e->parcela->nombre ?? 'parcela') . ': ' . number_format($e->cantidad_agua, 0, ',', '.') . ' L']))
            ->merge(Alerta::porUsuario($u->id)->with('parcela:id,nombre')->latest()->limit(5)->get()->map(fn ($a) => [
                'cuando' => $a->created_at, 'icono' => $a->icono, 'nivel' => $a->nivel, 'texto' => $a->titulo . ' en ' . ($a->parcela->nombre ?? 'parcela')]))
            ->sortByDesc('cuando')->take(6)->values();

        $conClima = $parcelas->first(fn ($p) => $p->climaActual);

        // ---- Metricas extra del panel ----
        $eventos30 = $eventos->filter(fn ($e) => $e->fecha_riego->gte($hoy->copy()->subDays(29)));
        $area = max(1, (float) $parcelas->sum('area'));
        $aguaParcela = $parcelas->map(fn ($p) => ['nombre' => $p->nombre, 'valor' => round($eventos30->where('parcela_id', $p->id)->sum('cantidad_agua'))])
            ->filter(fn ($x) => $x['valor'] > 0)->sortByDesc('valor')->take(8)->values();

        $cosechas = $parcelas->filter(fn ($p) => $p->cultivo?->cicloProductivo && $p->fecha_siembra)->map(function ($p) use ($hoy) {
            $siembra = Carbon::parse($p->fecha_siembra)->startOfDay();
            $ciclo = (int) $p->cultivo->cicloProductivo;
            $dias = (int) $siembra->diffInDays($hoy);

            return ['parcela' => $p, 'progreso' => min(100, (int) round($dias / $ciclo * 100)), 'faltan' => max(0, $ciclo - $dias), 'fecha' => $siembra->copy()->addDays($ciclo)];
        })->sortBy('faltan')->take(5)->values();

        $alertas14 = Alerta::porUsuario($u->id)->where('created_at', '>=', $hoy->copy()->subDays(13))->get(['nivel', 'created_at']);
        $serieAlertas = ['labels' => $serieAgua['labels'], 'critico' => [], 'alto' => [], 'medio' => [], 'info' => []];
        for ($i = 13; $i >= 0; $i--) {
            $f = $hoy->copy()->subDays($i);
            $delDia = $alertas14->filter(fn ($a) => $a->created_at->isSameDay($f));
            foreach (['critico', 'alto', 'medio', 'info'] as $nv) {
                $serieAlertas[$nv][] = $delDia->where('nivel', $nv)->count();
            }
        }

        $sensores = Dispositivo::where('user_id', $u->id)->get(['id', 'activo', 'ultima_conexion', 'intervalo_seg']);

        $metricas = [
            'salud' => $this->saludCampo($parcelas),
            'riegos30' => $eventos30->count(),
            'litros_m2' => round($eventos30->sum('cantidad_agua') / $area, 1),
            'agua30' => round($eventos30->sum('cantidad_agua')),
            'sensores' => $sensores->count(), 'sensores_linea' => $sensores->filter(fn ($d) => $d->en_linea)->count(),
            'proxima_cosecha' => $cosechas->first(),
            'con_gps' => $parcelas->filter(fn ($p) => $p->tiene_gps)->count(),
            'alertas14' => $alertas14->count(),
        ];

        return view('dashboard', [
            'parcelas' => $parcelas, 'registro' => $registro,
            'kpis' => [
                'parcelas' => $parcelas->count(), 'area' => (float) $parcelas->sum('area'),
                'riego_hoy' => $parcelas->filter(fn ($p) => $p->alertas->where('grupo', Alerta::GRUPO_RIEGO)->whereIn('nivel', ['critico', 'alto'])->isNotEmpty())->count(),
                'alertas' => Alerta::contarActivasPorUsuario($u->id), 'criticas' => Alerta::contarCriticasPorUsuario($u->id),
                'agua14' => $agua14, 'agua_cambio' => $aguaAnt > 0 ? round(($agua14 - $aguaAnt) / $aguaAnt * 100) : null,
            ],
            'serieAgua' => $serieAgua, 'distribucion' => $distribucion, 'alertas' => $alertas, 'actividad' => $actividad,
            'recomendaciones' => Recomendacion::where('user_id', $u->id)->activas()->with('parcela:id,nombre')->ordenarPorRelevancia()->limit(3)->get(),
            'parcelaClima' => $conClima,
            'metricas' => $metricas, 'aguaParcela' => $aguaParcela, 'cosechas' => $cosechas, 'serieAlertas' => $serieAlertas,
            'apis' => ApiMetricas::resumen(),
            'dispositivos' => Dispositivo::where('user_id', $u->id)->with(['ultimaLectura', 'parcela:id,nombre'])->latest('ultima_conexion')->limit(4)->get(),
            'saludo' => match (true) { now()->hour < 12 => 'Buenos días', now()->hour < 19 => 'Buenas tardes', default => 'Buenas noches' },
        ]);
    }

    /**
     * Indice 0-100 de como esta el campo: parte de 100 por parcela y resta por
     * alertas activas segun su nivel (la de riego pesa mas). Devuelve el promedio.
     */
    private function saludCampo($parcelas): array
    {
        if ($parcelas->isEmpty()) {
            return ['valor' => 0, 'texto' => 'Sin datos', 'color' => 'ink-3'];
        }

        $castigoRiego = ['critico' => 45, 'alto' => 25, 'medio' => 10, 'info' => 0];
        $castigoOtras = ['critico' => 22, 'alto' => 12, 'medio' => 5, 'info' => 1];

        $valor = (int) round($parcelas->avg(function (Parcela $p) use ($castigoRiego, $castigoOtras) {
            $puntos = 100;
            foreach ($p->alertas as $a) {
                $puntos -= $a->grupo === Alerta::GRUPO_RIEGO ? ($castigoRiego[$a->nivel] ?? 0) : ($castigoOtras[$a->nivel] ?? 0);
            }

            return max(0, $puntos);
        }));

        [$texto, $color] = match (true) {
            $valor >= 85 => ['Excelente', 'ok'],
            $valor >= 70 => ['Bueno', 'chart-1'],
            $valor >= 50 => ['Requiere atención', 'alto'],
            default => ['Crítico', 'critico'],
        };

        return ['valor' => $valor, 'texto' => $texto, 'color' => $color];
    }

    /** Pronostico de 48 horas de una parcela para el grafico del panel. */
    public function pronostico(Request $request)
    {
        $p = Parcela::where('user_id', $request->user()->id)->with('ubicacion')->find($request->parcela_id);

        if (!$p || !$p->tiene_gps) {
            return response()->json(['success' => false, 'message' => 'La parcela no tiene ubicación.']);
        }

        $d = $this->clima->paraCoordenadas($p->latitud_efectiva, $p->longitud_efectiva, $p->nombre, null, false);

        if (!$d) {
            return response()->json(['success' => false, 'message' => 'No se pudo obtener el pronóstico.']);
        }

        $h = array_slice($d['horas'], 0, 48);
        $z = $d['lugar']['zona'];

        // Mapa de calor: 7 dias x 24 horas de temperatura y probabilidad de lluvia
        $semana = ['dias' => [], 'temp' => [], 'prob' => []];
        foreach ($d['horas'] as $x) {
            $t = Carbon::createFromTimestamp($x['ts'], $z);
            $k = $t->toDateString();
            if (!isset($semana['temp'][$k])) {
                if (count($semana['temp']) >= 7) {
                    break;
                }
                $semana['dias'][$k] = ucfirst($t->translatedFormat('D j'));
                $semana['temp'][$k] = array_fill(0, 24, null);
                $semana['prob'][$k] = array_fill(0, 24, null);
            }
            $semana['temp'][$k][$t->hour] = isset($x['temperature_2m']) ? round($x['temperature_2m'], 1) : null;
            $semana['prob'][$k][$t->hour] = $x['precipitation_probability'] ?? null;
        }
        $semana = ['dias' => array_values($semana['dias']), 'temp' => array_values($semana['temp']), 'prob' => array_values($semana['prob'])];

        $hoy = collect($d['dias'])->firstWhere('es_hoy', true) ?? [];
        $suelo = collect($d['agro']['humedad_suelo'] ?? [])->take(3)->pluck('humedad')->filter(fn ($v) => $v !== null);

        $act = $d['actual'];
        $ag = $d['agro'];
        $h0 = $d['horas'][0] ?? [];
        $r1 = fn ($v, $n = 1) => $v === null ? null : round((float) $v, $n);

        return response()->json(['success' => true, 'parcela' => $p->nombre, 'consultado' => Carbon::parse($d['consultado_en'])->diffForHumans(),
            'desactualizado' => (bool) ($d['desactualizado'] ?? false), 'elevacion' => $d['lugar']['elevacion'] ?? null, 'agro' => [
            'et0' => $hoy['et0_fao_evapotranspiration'] ?? null,
            'suelo' => $suelo->count() ? round($suelo->avg(), 1) : null,
            'radiacion' => isset($hoy['shortwave_radiation_sum']) ? round($hoy['shortwave_radiation_sum'] / 3.6, 1) : null,
            'prob' => $ag['prob_lluvia_24h'] ?? null,
            'lluvia' => $ag['lluvia_24h'] ?? null,
            'temp' => $r1($act['temp'] ?? null), 'sensacion' => $r1($act['sensacion'] ?? null),
            'humedad' => $act['humedad'] ?? null, 'rocio' => $r1($act['punto_rocio'] ?? null),
            'viento' => isset($act['viento']) ? round($act['viento'] * 3.6) : null, 'rafaga' => isset($act['rafaga']) ? round($act['rafaga'] * 3.6) : null,
            'uv' => $r1($hoy['uv_index_max'] ?? ($act['uv'] ?? null)), 'vpd' => $r1($act['vpd'] ?? null, 2),
            'presion' => isset($act['presion']) ? round($act['presion']) : null, 'nubes' => $act['nubes'] ?? null,
            'suelo_temp' => $r1($h0['soil_temperature_6cm'] ?? null), 'horas_sol' => $d['sol']['horas_sol'] ?? null,
            'amanecer' => $d['sol']['amanecer'] ?? null, 'atardecer' => $d['sol']['atardecer'] ?? null,
            'tmin' => $r1($ag['min_24h']['valor'] ?? null), 'tmin_hora' => $ag['min_24h']['hora'] ?? null,
            'tmax' => $r1($ag['max_24h']['valor'] ?? null), 'tmax_hora' => $ag['max_24h']['hora'] ?? null,
            'lluvia72' => $ag['lluvia_72h'] ?? null, 'helada72' => $ag['horas_helada_72h'] ?? 0, 'frio72' => $ag['horas_frio_72h'] ?? 0,
            'isoterma' => isset($act['isoterma_0']) ? (int) round($act['isoterma_0']) : null,
            'ventana_riego' => $ag['ventanas_riego'][0] ?? null, 'ventana_fumigar' => $ag['ventanas_fumigar'][0] ?? null,
        ], 'semana' => $semana, 'data' => [
            'labels' => array_map(fn ($x) => Carbon::createFromTimestamp($x['ts'], $z)->format('H:i'), $h),
            'titulos' => array_map(fn ($x) => Carbon::createFromTimestamp($x['ts'], $z)->translatedFormat('D j, H:i'), $h),
            'temp' => array_column($h, 'temperature_2m'), 'lluvia' => array_column($h, 'precipitation'), 'prob' => array_column($h, 'precipitation_probability'),
            'humedad' => array_column($h, 'relative_humidity_2m'), 'viento' => array_map(fn ($v) => $v === null ? null : round($v * 3.6, 1), array_column($h, 'wind_speed_10m')),
            'vpd' => array_column($h, 'vapour_pressure_deficit'), 'uv' => array_column($h, 'uv_index'), 'et0' => array_column($h, 'et0_fao_evapotranspiration'),
        ]]);
    }
}
