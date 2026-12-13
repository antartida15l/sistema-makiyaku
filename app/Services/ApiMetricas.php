<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Metricas ligeras de las APIs externas e internas (llamadas, errores, latencia), guardadas en cache por dia.
 * No usa tablas: si la cache se borra, solo se pierden los contadores.
 */
class ApiMetricas
{
    public const SERVICIOS = [
        'open_meteo' => 'Open-Meteo pronóstico',
        'open_meteo_aire' => 'Open-Meteo calidad del aire',
        'open_meteo_archivo' => 'Open-Meteo historial',
        'gemini' => 'Gemini (asistente Yaku)',
        'esp32' => 'API ESP32 (lecturas)',
    ];

    public static function registrar(string $servicio, float $ms, bool $ok, ?int $status = null): void
    {
        try {
            $clave = self::clave($servicio);
            $m = Cache::get($clave, ['llamadas' => 0, 'errores' => 0, 'ms_total' => 0, 'ms_max' => 0, 'ultima' => null, 'ultimo_status' => null, 'ultimo_error' => null]);
            $m['llamadas']++;
            $m['errores'] += $ok ? 0 : 1;
            $m['ms_total'] += $ms;
            $m['ms_max'] = max($m['ms_max'], $ms);
            $m['ultima'] = now()->toIso8601String();
            $m['ultimo_status'] = $status;
            if (!$ok) {
                $m['ultimo_error'] = now()->toIso8601String();
            }
            Cache::put($clave, $m, now()->addDays(2));
        } catch (Throwable) {
            // Las metricas nunca deben romper una peticion.
        }
    }

    /** Mide una llamada: $fn devuelve la respuesta HTTP (o null si fallo). */
    public static function medir(string $servicio, callable $fn)
    {
        $t = microtime(true);
        try {
            $r = $fn();
            $ok = $r && method_exists($r, 'successful') ? $r->successful() : (bool) $r;
            self::registrar($servicio, (microtime(true) - $t) * 1000, $ok, $r && method_exists($r, 'status') ? $r->status() : null);

            return $r;
        } catch (Throwable $e) {
            self::registrar($servicio, (microtime(true) - $t) * 1000, false);
            throw $e;
        }
    }

    /** Resumen de hoy para la pantalla. */
    public static function resumen(): array
    {
        $out = [];
        foreach (self::SERVICIOS as $k => $nombre) {
            $m = Cache::get(self::clave($k));
            $ll = $m['llamadas'] ?? 0;
            $out[] = [
                'clave' => $k,
                'nombre' => $nombre,
                'llamadas' => $ll,
                'errores' => $m['errores'] ?? 0,
                'exito' => $ll ? round(($ll - $m['errores']) / $ll * 100) : null,
                'latencia' => $ll ? (int) round($m['ms_total'] / $ll) : null,
                'latencia_max' => $ll ? (int) round($m['ms_max']) : null,
                'ultima' => $m['ultima'] ?? null,
                'estado' => !$ll ? 'sin_uso' : (($m['errores'] ?? 0) / $ll > .3 ? 'falla' : 'ok'),
            ];
        }

        return $out;
    }

    private static function clave(string $servicio): string
    {
        return 'mk:api:' . $servicio . ':' . now()->format('Ymd');
    }
}
