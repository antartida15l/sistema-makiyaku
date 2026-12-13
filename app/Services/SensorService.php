<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\Dispositivo;
use App\Models\LecturaSensor;
use Illuminate\Support\Collection;
use Throwable;

/** Logica de los sensores ESP32: orden de riego para el rele, alertas y series para graficos. */
class SensorService
{
    public const HUMEDAD_MIN = 30.0;
    public const HUMEDAD_MAX = 70.0;
    public const GRUPO_ALERTA = 'sensor';

    /** Umbrales de humedad del suelo: los de la parcela o los de por defecto. */
    public function umbrales(Dispositivo $d): array
    {
        $p = $d->parcela;

        return [
            'min' => $p && $p->humedad_minima !== null ? (float) $p->humedad_minima : self::HUMEDAD_MIN,
            'max' => $p && $p->humedad_maxima !== null ? (float) $p->humedad_maxima : self::HUMEDAD_MAX,
        ];
    }

    /**
     * Lo que el ESP32 debe hacer ahora. Con histeresis: enciende bajo el minimo y
     * solo apaga al llegar al maximo, para que el rele no se active y desactive cada minuto.
     */
    public function orden(Dispositivo $d): array
    {
        $d->loadMissing(['parcela.climaActual', 'ultimaLectura']);
        $u = $this->umbrales($d);
        $r = $d->ultimaLectura;
        $h = $r?->humedad_suelo;
        $bombaEncendida = (bool) $r?->bomba;
        $clima = $d->parcela?->climaActual;

        [$regar, $motivo] = match (true) {
            !$d->riego_automatico => [false, 'Riego automático desactivado en Makiyaku.'],
            $h === null => [false, 'Sin lectura de humedad del suelo.'],
            $clima && (float) ($clima->probabilidad_lluvia_24h ?? 0) >= 70 && $h > $u['min'] - 10 => [false, 'Se espera lluvia: se pospone el riego.'],
            $h < $u['min'] => [true, "Suelo seco ({$h}% < {$u['min']}%)."],
            $bombaEncendida && $h < $u['max'] => [true, "Regando hasta llegar a {$u['max']}%."],
            default => [false, "Humedad correcta ({$h}%)."],
        };

        return [
            'regar' => $regar,
            'motivo' => $motivo,
            'umbral_min' => $u['min'],
            'umbral_max' => $u['max'],
            'intervalo_seg' => $d->intervalo_seg,
            'hora_servidor' => now()->toIso8601String(),
        ];
    }

    /** Crea o archiva la alerta de "suelo seco" segun la ultima lectura. */
    public function evaluarAlertas(Dispositivo $d): void
    {
        $p = $d->parcela;
        $h = $d->ultimaLectura?->humedad_suelo;
        if (!$p || $h === null) {
            return;
        }

        try {
            $u = $this->umbrales($d);
            $activa = Alerta::where('parcela_id', $p->id)->where('grupo', self::GRUPO_ALERTA)->activas()->first();

            if ($h < $u['min']) {
                $nivel = $h < $u['min'] - 10 ? 'critico' : 'alto';
                $datos = [
                    'nivel' => $nivel, 'prioridad' => $nivel === 'critico' ? 'critica' : 'alta',
                    'titulo' => 'Suelo seco según el sensor',
                    'mensaje' => "El sensor \"{$d->nombre}\" mide {$h}% de humedad en {$p->nombre} (mínimo {$u['min']}%). Conviene regar.",
                    'actualizada_en' => now(),
                ];
                $activa ? $activa->update($datos) : Alerta::create($datos + [
                    'user_id' => $d->user_id, 'parcela_id' => $p->id, 'grupo' => self::GRUPO_ALERTA,
                    'tipo' => 'sensor_suelo_seco', 'icono' => 'agua',
                    'accion_url' => route('sensores.show', $d, false), 'accion_texto' => 'Ver sensor',
                ]);
            } elseif ($activa && $h >= $u['min'] + 5) {
                $activa->update(['archivada' => true, 'archivada_en' => now(), 'archivada_por' => Alerta::POR_SISTEMA]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Serie para graficos: promedio por intervalo. */
    public function serie(Dispositivo $d, int $horas): array
    {
        $lecturas = LecturaSensor::where('dispositivo_id', $d->id)
            ->where('leido_en', '>=', now()->subHours($horas))->orderBy('leido_en')->get();

        $paso = match (true) { $horas <= 6 => 300, $horas <= 24 => 900, $horas <= 72 => 3600, default => 3 * 3600 };
        $grupos = $lecturas->groupBy(fn ($l) => intdiv($l->leido_en->timestamp, $paso) * $paso);
        $prom = fn (Collection $g, string $c) => ($v = $g->pluck($c)->filter(fn ($x) => $x !== null))->count() ? round($v->avg(), 1) : null;

        $out = ['labels' => [], 'titulos' => [], 'humedad_suelo' => [], 'temperatura' => [], 'humedad_aire' => [], 'luz' => [], 'lluvia' => []];
        foreach ($grupos as $ts => $g) {
            $f = \Carbon\Carbon::createFromTimestamp($ts, config('app.timezone'));
            $out['labels'][] = $f->format($horas > 48 ? 'd/m H' : 'H:i');
            $out['titulos'][] = $f->translatedFormat('D j, H:i');
            foreach (['humedad_suelo', 'temperatura', 'humedad_aire', 'luz', 'lluvia'] as $c) {
                $out[$c][] = $prom($g, $c);
            }
        }
        $out['total'] = $lecturas->count();

        return $out;
    }

    /** Estadisticas de las ultimas 24 horas. */
    public function resumen24(Dispositivo $d): array
    {
        $l = LecturaSensor::where('dispositivo_id', $d->id)->where('leido_en', '>=', now()->subDay())->get();
        $st = function (string $c) use ($l) {
            $v = $l->pluck($c)->filter(fn ($x) => $x !== null);

            return $v->count() ? ['min' => round($v->min(), 1), 'max' => round($v->max(), 1), 'prom' => round($v->avg(), 1)] : null;
        };

        return [
            'lecturas' => $l->count(),
            'humedad_suelo' => $st('humedad_suelo'),
            'temperatura' => $st('temperatura'),
            'humedad_aire' => $st('humedad_aire'),
            'minutos_bomba' => (int) round($l->where('bomba', true)->count() * $d->intervalo_seg / 60),
        ];
    }

    /** Lectura simulada realista para probar sin hardware. */
    public function simular(Dispositivo $d): LecturaSensor
    {
        $prev = $d->ultimaLectura;
        $hora = (int) now()->format('G');
        $dia = $hora >= 6 && $hora <= 18;
        $hs = $prev?->humedad_suelo ?? 48.0;
        $bomba = $prev?->bomba ?? false;
        $hs = $bomba ? $hs + mt_rand(30, 60) / 10 : $hs - mt_rand(2, 12) / 10;
        $u = $this->umbrales($d);
        if ($hs < $u['min']) {
            $bomba = true;
        } elseif ($hs >= $u['max']) {
            $bomba = false;
        }

        $l = LecturaSensor::create([
            'dispositivo_id' => $d->id,
            'parcela_id' => $d->parcela_id,
            'humedad_suelo' => round(max(5, min(95, $hs)), 1),
            'temperatura' => round(($dia ? 18 : 8) + mt_rand(-20, 40) / 10, 1),
            'humedad_aire' => round(($dia ? 45 : 75) + mt_rand(-80, 80) / 10, 1),
            'temperatura_suelo' => round(($dia ? 16 : 11) + mt_rand(-10, 10) / 10, 1),
            'luz' => $dia ? round(mt_rand(400, 1000) / 10, 1) : round(mt_rand(0, 30) / 10, 1),
            'lluvia' => round(mt_rand(0, 60) / 10, 1),
            'bateria' => round(mt_rand(370, 420) / 100, 2),
            'rssi' => mt_rand(-78, -48),
            'bomba' => $d->riego_automatico ? $bomba : false,
            'extra' => ['simulada' => true],
            'leido_en' => now(),
        ]);
        $d->forceFill(['ultima_conexion' => now(), 'firmware' => $d->firmware ?: 'simulador'])->save();

        return $l;
    }
}
