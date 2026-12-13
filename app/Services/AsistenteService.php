<?php

namespace App\Services;

use App\Models\Alerta;
use App\Models\Dispositivo;
use App\Models\Parcela;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Yaku: asistente agricola de Makiyaku.
 * Usa Gemini (rotando claves si una se queda sin cuota) con el contexto real del usuario
 * (parcelas, cultivos, clima, alertas y sensores). Si Gemini no responde, contesta con reglas locales.
 */
class AsistenteService
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function responder(User $u, string $mensaje, array $historial = []): array
    {
        $contexto = $this->contexto($u);
        $texto = $this->gemini($mensaje, $historial, $contexto);

        if ($texto) {
            return ['respuesta' => $texto, 'fuente' => 'gemini'];
        }

        return ['respuesta' => $this->respuestaLocal($u, $mensaje), 'fuente' => 'local'];
    }

    public function disponible(): bool
    {
        return count(config('services.gemini.keys', [])) > 0;
    }

    // ---------------------------------------------------------------------
    // Contexto del usuario
    // ---------------------------------------------------------------------

    public function contexto(User $u): string
    {
        $parcelas = Parcela::where('user_id', $u->id)->activas()
            ->with(['cultivo', 'ubicacion', 'climaActual'])->limit(12)->get();

        $lineas = ["Usuario: {$u->name}. Fecha y hora: " . now()->translatedFormat('l j \d\e F Y, H:i') . ' (Perú).'];

        if ($parcelas->isEmpty()) {
            $lineas[] = 'El usuario todavía no tiene parcelas registradas.';
        }

        foreach ($parcelas as $p) {
            $c = $p->climaActual;
            $l = "- Parcela \"{$p->nombre}\": cultivo " . ($p->cultivo?->nombreCultivo ?? 'sin cultivo')
                . ', ' . number_format((float) $p->area, 0, ',', '.') . ' m²'
                . ', ubicación ' . ($p->ubicacion_completa ?: 'sin ubicación')
                . ', estado de riego: ' . $p->estado_riego
                . ', nivel de agua estimado ' . $p->nivel_agua . '%';
            if ($p->ultimo_riego) {
                $l .= ', último riego ' . $p->ultimo_riego->diffForHumans();
            }
            if ($p->proximo_riego_estimado) {
                $l .= ', próximo riego ' . $p->proximo_riego_estimado->translatedFormat('j M');
            }
            if ($p->tieneHidrogelAplicado) {
                $l .= ', con hidrogel';
            }
            if ($c) {
                $l .= ". Clima: {$c->temperatura} °C, {$c->descripcion}, humedad {$c->humedad}%";
                if ($c->temp_min_prevista !== null) {
                    $l .= ", mínima prevista {$c->temp_min_prevista} °C";
                }
            }
            $lineas[] = $l . '.';
        }

        $alertas = Alerta::porUsuario($u->id)->activas()->with('parcela:id,nombre')->ordenarPorUrgencia()->limit(6)->get();
        if ($alertas->isNotEmpty()) {
            $lineas[] = 'Alertas activas:';
            foreach ($alertas as $a) {
                $lineas[] = "- [{$a->nivel}] {$a->titulo} en " . ($a->parcela->nombre ?? 'parcela');
            }
        }

        $disp = Dispositivo::where('user_id', $u->id)->with(['ultimaLectura', 'parcela:id,nombre'])->get();
        foreach ($disp as $d) {
            $r = $d->ultimaLectura;
            $l = "- Sensor ESP32 \"{$d->nombre}\" (" . ($d->parcela->nombre ?? 'sin parcela') . "), estado {$d->estado}";
            if ($r) {
                $l .= ', última lectura ' . $r->leido_en->diffForHumans()
                    . ': humedad del suelo ' . ($r->humedad_suelo ?? '?') . '%, temperatura ' . ($r->temperatura ?? '?') . ' °C, humedad del aire ' . ($r->humedad_aire ?? '?') . '%';
            }
            $lineas[] = $l . '.';
        }

        return implode("\n", $lineas);
    }

    // ---------------------------------------------------------------------
    // Gemini
    // ---------------------------------------------------------------------

    private function gemini(string $mensaje, array $historial, string $contexto): ?string
    {
        $claves = config('services.gemini.keys', []);
        if (!$claves) {
            return null;
        }

        $contents = [];
        foreach (array_slice($historial, -12) as $m) {
            $t = trim((string) ($m['text'] ?? ''));
            if ($t === '') {
                continue;
            }
            $contents[] = ['role' => ($m['role'] ?? 'user') === 'user' ? 'user' : 'model', 'parts' => [['text' => mb_substr($t, 0, 2000)]]];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $mensaje]]];

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $this->prompt() . "\n\nDATOS ACTUALES DEL USUARIO:\n" . $contexto]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 1500],
        ];

        $url = sprintf(self::URL, config('services.gemini.modelo', 'gemini-3.6-flash'));

        foreach ($claves as $i => $clave) {
            try {
                $r = ApiMetricas::medir('gemini', fn () => Http::withHeaders(['x-goog-api-key' => $clave])
                    ->timeout(25)->acceptJson()->post($url, $payload));

                if ($r->successful()) {
                    $texto = collect($r->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode('');
                    if (trim($texto) !== '') {
                        return trim($texto);
                    }
                }

                Log::warning("Yaku: clave Gemini #{$i} respondió {$r->status()}", ['error' => $r->json('error.message')]);
            } catch (Throwable $e) {
                Log::warning("Yaku: clave Gemini #{$i} falló", ['error' => $e->getMessage()]);
            }
        }

        return null;
    }

    private function prompt(): string
    {
        return <<<'PROMPT'
Eres Yaku, el asistente agrícola de MAKIYAKU, un sistema web peruano de riego inteligente.
"Yaku" significa agua en quechua. Ayudas a agricultores de costa, sierra y selva del Perú.

QUÉ HACE MAKIYAKU (usa estos nombres exactos al explicar pasos):
- Panel: resumen del día, parcelas que necesitan riego, alertas, agua usada, pronóstico 48 h y métricas en vivo de Open-Meteo.
- Parcelas: crear parcela (nombre, área en m², cultivo, distrito, coordenadas GPS, frecuencia y litros de riego, fecha de siembra, hidrogel). Botón "Registrar riego". Papelera para restaurar.
- Cultivos: catálogo con temperaturas críticas, necesidades de agua y etapas.
- Clima: pronóstico de 14 días, 72 horas, suelo, UV, viento, calidad del aire, historial de 60 días, mejores horas para regar y fumigar.
- Alertas: riego, helada, calor, lluvia, ciclo y hidrogel, por nivel (crítico, alto, medio, info).
- Recomendaciones: sugerencias que se pueden aplicar o descartar.
- Reportes: reportes de agua, clima y alertas; exportar CSV o imprimir.
- Sensores ESP32: registrar un dispositivo, copiar su token, descargar el código Arduino, ver lecturas en vivo (humedad del suelo, temperatura, humedad del aire, luz, lluvia), riego automático con relé y descargar toda la data en CSV o JSON.
- Acceso: crear cuenta con correo o con Google.

CONOCIMIENTO AGRONÓMICO:
- ET0 (evapotranspiración de referencia, mm/día) × Kc del cultivo = agua que pierde el cultivo. 1 mm sobre 1 m² = 1 litro.
- Regar temprano (antes de las 10:00) o al atardecer (después de las 16:00); evitar regar con viento fuerte o si se espera lluvia.
- Helada: protege cuando la mínima baje de 2 °C (riego ligero la tarde anterior, cobertura, humo, mallas). En sierra son comunes en junio a agosto.
- Déficit de presión de vapor (VPD) mayor a 1,5 kPa: la planta pierde mucha agua.
- Humedad del suelo con sensor capacitivo: menos de 30 % suele indicar regar; más de 70 % es exceso (riesgo de hongos).
- Hidrogel: retiene agua, reduce la frecuencia de riego en suelos arenosos.
- Fumigar con Delta T entre 2 y 8, poco viento y sin lluvia.

ESP32 (si preguntan por hardware):
- Sensor de humedad de suelo capacitivo v1.2 en GPIO34, DHT22 en GPIO4, LDR en GPIO35, sensor de lluvia en GPIO32, relé de bomba en GPIO26.
- El servidor debe correr con "php artisan serve --host=0.0.0.0" y el ESP32 debe usar la IP local de la PC, no "localhost".

REGLAS:
1. Responde siempre en español, cálido y práctico. Máximo 3 párrafos cortos o una lista de pasos.
2. Usa los DATOS ACTUALES DEL USUARIO para responder sobre sus parcelas (nombres, cultivo, clima, alertas, sensores). No inventes datos que no estén ahí.
3. Solo temas de agricultura, riego, clima, cultivos, sensores y el uso de Makiyaku. Si preguntan otra cosa, di amablemente que solo ayudas con eso.
4. Puedes usar **negritas** y listas con "-" o "1.". No uses emojis.
5. Ante plagas o enfermedades graves, recomienda también consultar a un ingeniero agrónomo o a la agencia agraria local (SENASA, INIA).
PROMPT;
    }

    // ---------------------------------------------------------------------
    // Respaldo sin IA
    // ---------------------------------------------------------------------

    private function respuestaLocal(User $u, string $mensaje): string
    {
        $m = mb_strtolower($mensaje);
        $tiene = fn (array $claves) => collect($claves)->contains(fn ($c) => str_contains($m, $c));

        if ($tiene(['regar', 'riego', 'agua'])) {
            $p = Parcela::where('user_id', $u->id)->activas()->get();
            $urg = $p->filter(fn ($x) => $x->necesita_riego);
            if ($p->isEmpty()) {
                return "Todavía no tienes parcelas. Ve a **Parcelas → Nueva parcela**, agrega el cultivo y las coordenadas GPS, y te diré cuándo regar según el clima real.";
            }
            if ($urg->isEmpty()) {
                return 'Ahora mismo **ninguna parcela necesita riego**. Revisa el **Panel** para ver el próximo riego estimado de cada una. Si tienes un sensor ESP32, su humedad del suelo te confirmará el momento exacto.';
            }

            return "Estas parcelas necesitan riego:\n" . $urg->map(fn ($x) => "- **{$x->nombre}** ({$x->estado_riego})")->implode("\n")
                . "\n\nRiega temprano (antes de las 10:00) o al atardecer, y luego usa **Registrar riego** en la parcela para que Makiyaku recalcule.";
        }
        if ($tiene(['helada', 'frío', 'frio', 'hielo'])) {
            return "Para proteger de la **helada**:\n1. Riega ligeramente la tarde anterior: el suelo húmedo guarda más calor.\n2. Cubre los cultivos sensibles con mantas o mallas antes del anochecer.\n3. Revisa en **Clima → Agro** las horas bajo 0 °C de las próximas 72 horas.\n\nMakiyaku te enviará una alerta cuando la mínima baje de 2 °C.";
        }
        if ($tiene(['esp32', 'sensor', 'arduino', 'relé', 'rele'])) {
            return "Para conectar tu **ESP32**:\n1. Ve a **Sensores → Nuevo dispositivo** y elige la parcela.\n2. Descarga el código Arduino (ya trae tu token) y pon tu WiFi.\n3. Corre el servidor con `php artisan serve --host=0.0.0.0` y usa la IP local de tu PC.\n4. Verás las lecturas en vivo y podrás descargar toda la data en CSV o JSON.";
        }
        if ($tiene(['parcela', 'crear', 'registrar'])) {
            return "Para crear una parcela: **Parcelas → Nueva parcela**. Completa nombre, área (m²), cultivo, distrito y, de preferencia, las coordenadas GPS (botón \"Usar mi ubicación\"). Con eso Makiyaku trae el clima y calcula el riego.";
        }
        if ($tiene(['fumig', 'plaga', 'insect'])) {
            return 'Para fumigar busca horas **sin lluvia, con viento menor a 12 km/h y Delta T entre 2 y 8**. En **Clima → Agro** verás las mejores ventanas. Ante una plaga grave consulta a SENASA o a un ingeniero agrónomo.';
        }

        return "Hola, soy **Yaku**, tu asistente de Makiyaku. Puedo ayudarte con:\n- Cuándo y cuánto regar cada parcela\n- Heladas, calor y lluvia\n- Cultivos, hidrogel y fumigación\n- Conectar tu sensor ESP32\n\n¿Sobre qué quieres saber?";
    }
}
