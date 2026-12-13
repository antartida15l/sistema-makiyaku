<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Dispositivo;
use App\Models\LecturaSensor;
use App\Services\ApiMetricas;
use App\Services\SensorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API para placas ESP32. Autenticacion por token del dispositivo:
 *   cabecera  "X-Device-Token: mk_..."  o  "Authorization: Bearer mk_..."  o  ?token=mk_...
 *
 * POST /api/esp32/lecturas  -> guarda una lectura y responde si hay que regar (para el rele)
 * GET  /api/esp32/config    -> el ESP32 jala toda su configuracion, clima, alertas y orden de riego
 * GET  /api/esp32/ping      -> prueba de conexion
 */
class Esp32Controller extends Controller
{
    public function __construct(private SensorService $sensores)
    {
    }

    public function ping(Request $request): JsonResponse
    {
        $d = $this->dispositivo($request);

        return $d ? response()->json(['ok' => true, 'dispositivo' => $d->nombre, 'hora_servidor' => now()->toIso8601String()])
            : $this->noAutorizado();
    }

    public function lecturas(Request $request): JsonResponse
    {
        $t0 = microtime(true);
        $d = $this->dispositivo($request);
        if (!$d) {
            ApiMetricas::registrar('esp32', (microtime(true) - $t0) * 1000, false, 401);

            return $this->noAutorizado();
        }
        if (!$d->activo) {
            return response()->json(['ok' => false, 'error' => 'Dispositivo pausado desde Makiyaku.'], 423);
        }

        // Acepta una lectura o un lote {"lecturas":[...]} (util si el ESP32 estuvo sin WiFi).
        $lote = $request->has('lecturas') && is_array($request->input('lecturas'))
            ? array_slice($request->input('lecturas'), 0, 200)
            : [$request->all()];

        $guardadas = 0;
        foreach ($lote as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $datos = $this->limpiar($fila);
            if (count(array_filter($datos, fn ($v) => $v !== null)) === 0) {
                continue;
            }
            $ts = isset($fila['ts']) && is_numeric($fila['ts']) && $fila['ts'] > 1600000000 && $fila['ts'] <= now()->timestamp + 60
                ? \Carbon\Carbon::createFromTimestamp((int) $fila['ts']) : now();

            LecturaSensor::create($datos + [
                'dispositivo_id' => $d->id,
                'parcela_id' => $d->parcela_id,
                'bomba' => isset($fila['bomba']) ? filter_var($fila['bomba'], FILTER_VALIDATE_BOOLEAN) : null,
                'extra' => is_array($fila['extra'] ?? null) ? array_slice($fila['extra'], 0, 20) : null,
                'leido_en' => $ts,
            ]);
            $guardadas++;
        }

        $d->forceFill([
            'ultima_conexion' => now(),
            'ip' => $request->ip(),
            'firmware' => mb_substr((string) $request->input('firmware', $d->firmware), 0, 30) ?: null,
        ])->save();

        if ($guardadas === 0) {
            ApiMetricas::registrar('esp32', (microtime(true) - $t0) * 1000, false, 422);

            return response()->json(['ok' => false, 'error' => 'No llegó ningún valor válido. Campos: ' . implode(', ', array_keys(LecturaSensor::CAMPOS))], 422);
        }

        $this->sensores->evaluarAlertas($d->fresh(['parcela', 'ultimaLectura']));
        ApiMetricas::registrar('esp32', (microtime(true) - $t0) * 1000, true, 201);

        return response()->json(['ok' => true, 'guardadas' => $guardadas] + $this->sensores->orden($d), 201);
    }

    public function config(Request $request): JsonResponse
    {
        $d = $this->dispositivo($request);
        if (!$d) {
            return $this->noAutorizado();
        }
        $d->forceFill(['ultima_conexion' => now(), 'ip' => $request->ip()])->save();
        $d->load(['parcela.cultivo', 'parcela.climaActual', 'ultimaLectura']);
        $p = $d->parcela;

        return response()->json([
            'ok' => true,
            'dispositivo' => ['id' => $d->id, 'nombre' => $d->nombre, 'intervalo_seg' => $d->intervalo_seg, 'riego_automatico' => $d->riego_automatico, 'activo' => $d->activo],
            'parcela' => $p ? [
                'id' => $p->id, 'nombre' => $p->nombre, 'cultivo' => $p->cultivo?->nombreCultivo, 'area_m2' => (float) $p->area,
                'humedad_minima' => $p->humedad_minima !== null ? (float) $p->humedad_minima : SensorService::HUMEDAD_MIN,
                'humedad_maxima' => $p->humedad_maxima !== null ? (float) $p->humedad_maxima : SensorService::HUMEDAD_MAX,
                'litros_por_riego' => $p->litros_por_riego !== null ? (float) $p->litros_por_riego : null,
                'nivel_agua' => $p->nivel_agua, 'estado_riego' => $p->estado_riego,
            ] : null,
            'clima' => $p?->climaActual ? [
                'temperatura' => (float) $p->climaActual->temperatura, 'humedad' => (float) $p->climaActual->humedad,
                'descripcion' => $p->climaActual->descripcion, 'temp_min_prevista' => $p->climaActual->temp_min_prevista,
            ] : null,
            'alertas' => $p ? Alerta::where('parcela_id', $p->id)->activas()->limit(5)->get()
                ->map(fn ($a) => ['nivel' => $a->nivel, 'titulo' => $a->titulo])->values() : [],
            'ultima_lectura' => $d->ultimaLectura?->only(array_merge(array_keys(LecturaSensor::CAMPOS), ['bomba', 'leido_en'])),
        ] + $this->sensores->orden($d));
    }

    private function limpiar(array $f): array
    {
        // Alias habituales en sketches de Arduino.
        $alias = ['soil' => 'humedad_suelo', 'humedad' => 'humedad_suelo', 'temp' => 'temperatura', 'hum' => 'humedad_aire',
            'humidity' => 'humedad_aire', 'light' => 'luz', 'rain' => 'lluvia', 'battery' => 'bateria', 'soil_temp' => 'temperatura_suelo'];
        foreach ($alias as $a => $c) {
            if (!isset($f[$c]) && isset($f[$a])) {
                $f[$c] = $f[$a];
            }
        }

        $out = [];
        foreach (LecturaSensor::CAMPOS as $c => [$min, $max]) {
            $v = $f[$c] ?? null;
            $out[$c] = is_numeric($v) && (float) $v >= $min && (float) $v <= $max ? round((float) $v, 2) : null;
        }

        return $out;
    }

    private function dispositivo(Request $request): ?Dispositivo
    {
        $t = $request->header('X-Device-Token') ?: $request->bearerToken() ?: $request->query('token');
        if (!is_string($t) || !str_starts_with($t, 'mk_') || strlen($t) > 64) {
            return null;
        }

        return Dispositivo::where('token', $t)->first();
    }

    private function noAutorizado(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'Token de dispositivo inválido. Cópialo desde Makiyaku → Sensores.'], 401);
    }
}
