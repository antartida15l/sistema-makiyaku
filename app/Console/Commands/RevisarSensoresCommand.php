<?php

namespace App\Console\Commands;

use App\Models\Alerta;
use App\Models\Dispositivo;
use App\Models\LecturaSensor;
use Illuminate\Console\Command;

/**
 * Revisa los ESP32: crea un aviso si un sensor activo dejo de enviar datos
 * (y lo cierra cuando vuelve) y borra lecturas mas antiguas que el limite.
 */
class RevisarSensoresCommand extends Command
{
    protected $signature = 'sensores:revisar {--dias=365 : Dias de lecturas que se conservan}';

    protected $description = 'Avisa de sensores ESP32 desconectados y limpia lecturas antiguas';

    public function handle(): int
    {
        $avisos = 0;
        $cerrados = 0;

        Dispositivo::where('activo', true)->whereNotNull('parcela_id')->whereNotNull('ultima_conexion')->with('parcela')
            ->each(function (Dispositivo $d) use (&$avisos, &$cerrados) {
                if (!$d->parcela) {
                    return;
                }
                $activa = Alerta::where('parcela_id', $d->parcela_id)->where('tipo', 'sensor_desconectado')->activas()->first();

                // Mas de 30 minutos (o 10 intervalos) sin datos: algo paso con la placa, el WiFi o la energia.
                $limite = now()->subSeconds(max(1800, $d->intervalo_seg * 10));
                if ($d->ultima_conexion->lt($limite)) {
                    if (!$activa) {
                        Alerta::create([
                            'user_id' => $d->user_id, 'parcela_id' => $d->parcela_id, 'grupo' => 'sensor', 'tipo' => 'sensor_desconectado',
                            'nivel' => 'medio', 'prioridad' => 'media', 'icono' => 'gps',
                            'titulo' => 'Sensor sin conexión',
                            'mensaje' => "\"{$d->nombre}\" no envía datos desde " . $d->ultima_conexion->diffForHumans() . '. Revisa la energía, el WiFi y que el servidor esté encendido.',
                            'accion_url' => route('sensores.show', $d, false), 'accion_texto' => 'Ver sensor', 'actualizada_en' => now(),
                        ]);
                        $avisos++;
                    }
                } elseif ($activa) {
                    $activa->update(['archivada' => true, 'archivada_en' => now(), 'archivada_por' => Alerta::POR_SISTEMA]);
                    $cerrados++;
                }
            });

        $borradas = LecturaSensor::where('leido_en', '<', now()->subDays(max(30, (int) $this->option('dias'))))->delete();

        $this->info("Sensores: {$avisos} avisos de desconexión, {$cerrados} cerrados, {$borradas} lecturas antiguas eliminadas.");

        return self::SUCCESS;
    }
}
