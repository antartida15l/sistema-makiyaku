<?php

namespace App\Http\Controllers;

use App\Models\Dispositivo;
use App\Models\LecturaSensor;
use App\Models\Parcela;
use App\Services\SensorService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pantallas de Sensores ESP32: alta de dispositivos, lecturas en vivo, codigo Arduino y descarga de datos. */
class SensorController extends Controller
{
    public function __construct(private SensorService $sensores)
    {
    }

    public function index(Request $request)
    {
        $u = $request->user();

        return view('sensores.index', [
            'dispositivos' => Dispositivo::where('user_id', $u->id)->with(['parcela:id,nombre', 'ultimaLectura'])->latest()->get(),
            'parcelas' => Parcela::where('user_id', $u->id)->activas()->orderBy('nombre')->get(['id', 'nombre']),
            'totalLecturas' => LecturaSensor::whereIn('dispositivo_id', Dispositivo::where('user_id', $u->id)->select('id'))->count(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $d = Dispositivo::create($datos + ['user_id' => $request->user()->id, 'token' => Dispositivo::nuevoToken()]);

        return redirect()->route('sensores.show', $d)->with('success', 'Dispositivo creado. Copia el token o descarga el código para tu ESP32.')->with('token_nuevo', true);
    }

    public function show(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $dispositivo->load(['parcela:id,nombre,humedad_minima,humedad_maxima', 'ultimaLectura']);

        return view('sensores.show', [
            'd' => $dispositivo,
            'resumen' => $this->sensores->resumen24($dispositivo),
            'orden' => $this->sensores->orden($dispositivo),
            'umbrales' => $this->sensores->umbrales($dispositivo),
            'parcelas' => Parcela::where('user_id', $request->user()->id)->activas()->orderBy('nombre')->get(['id', 'nombre']),
            'recientes' => $dispositivo->lecturas()->latest('leido_en')->limit(15)->get(),
            'total' => $dispositivo->lecturas()->count(),
            'urlApi' => url('/api/esp32'),
        ]);
    }

    public function update(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $dispositivo->update($this->validar($request) + [
            'riego_automatico' => $request->boolean('riego_automatico'),
            'activo' => $request->boolean('activo'),
        ]);

        return back()->with('success', 'Cambios guardados.');
    }

    public function destroy(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $dispositivo->delete();

        return redirect()->route('sensores.index')->with('success', 'Dispositivo y sus lecturas eliminados.');
    }

    public function regenerarToken(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $dispositivo->update(['token' => Dispositivo::nuevoToken()]);

        return back()->with('success', 'Token nuevo generado. Actualiza el código de tu ESP32: el token anterior ya no funciona.')->with('token_nuevo', true);
    }

    /** JSON para el panel en vivo (se consulta cada pocos segundos). */
    public function datos(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $horas = in_array((int) $request->query('horas'), [6, 24, 72, 168], true) ? (int) $request->query('horas') : 24;
        $dispositivo->load(['parcela', 'ultimaLectura']);
        $r = $dispositivo->ultimaLectura;

        return response()->json([
            'success' => true,
            'estado' => $dispositivo->estado,
            'ultima_conexion' => $dispositivo->ultima_conexion?->diffForHumans(),
            'ultima' => $r ? $r->only(array_merge(array_keys(LecturaSensor::CAMPOS), ['bomba'])) + ['hace' => $r->leido_en->diffForHumans(), 'ts' => $r->leido_en->timestamp] : null,
            'orden' => $this->sensores->orden($dispositivo),
            'resumen' => $this->sensores->resumen24($dispositivo),
            'serie' => $this->sensores->serie($dispositivo, $horas),
            'total' => $dispositivo->lecturas()->count(),
        ]);
    }

    public function simular(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $cuantas = min(60, max(1, (int) $request->input('cuantas', 1)));
        for ($i = 0; $i < $cuantas; $i++) {
            $this->sensores->simular($dispositivo->fresh('ultimaLectura'));
        }
        $this->sensores->evaluarAlertas($dispositivo->fresh(['parcela', 'ultimaLectura']));

        return $request->expectsJson()
            ? response()->json(['success' => true, 'creadas' => $cuantas])
            : back()->with('success', "Se agregaron {$cuantas} lecturas de prueba.");
    }

    /** Descarga toda la data: de un dispositivo o de todos los del usuario. CSV o JSON. */
    public function exportar(Request $request, ?Dispositivo $dispositivo = null)
    {
        if ($dispositivo) {
            $this->autorizar($request, $dispositivo);
        }
        $ids = $dispositivo ? [$dispositivo->id] : Dispositivo::where('user_id', $request->user()->id)->pluck('id')->all();
        $q = LecturaSensor::whereIn('dispositivo_id', $ids)->with(['dispositivo:id,nombre', 'parcela:id,nombre'])->orderBy('leido_en');
        if ($request->filled('desde')) {
            $q->where('leido_en', '>=', $request->date('desde')->startOfDay());
        }
        if ($request->filled('hasta')) {
            $q->where('leido_en', '<=', $request->date('hasta')->endOfDay());
        }
        $base = 'makiyaku-sensores-' . ($dispositivo ? str($dispositivo->nombre)->slug() : 'todos') . '-' . now()->format('Ymd-His');
        $cols = array_merge(['leido_en', 'dispositivo', 'parcela'], array_keys(LecturaSensor::CAMPOS), ['bomba']);
        $fila = fn (LecturaSensor $l) => array_merge(
            ['leido_en' => $l->leido_en->format('Y-m-d H:i:s'), 'dispositivo' => $l->dispositivo?->nombre, 'parcela' => $l->parcela?->nombre],
            $l->only(array_keys(LecturaSensor::CAMPOS)),
            ['bomba' => $l->bomba === null ? null : (int) $l->bomba],
        );

        if ($request->query('formato') === 'json') {
            return new StreamedResponse(function () use ($q, $fila) {
                echo '{"generado":"' . now()->toIso8601String() . '","lecturas":[';
                $primero = true;
                foreach ($q->lazy(500) as $l) {
                    echo ($primero ? '' : ',') . json_encode($fila($l), JSON_UNESCAPED_UNICODE);
                    $primero = false;
                }
                echo ']}';
            }, 200, ['Content-Type' => 'application/json; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$base}.json\""]);
        }

        return new StreamedResponse(function () use ($q, $fila, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $cols);
            foreach ($q->lazy(500) as $l) {
                fputcsv($out, array_values($fila($l)));
            }
            fclose($out);
        }, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$base}.csv\""]);
    }

    /** Sketch de Arduino listo para subir, con el token y la URL del servidor. */
    public function codigo(Request $request, Dispositivo $dispositivo)
    {
        $this->autorizar($request, $dispositivo);
        $ino = view('sensores.sketch', ['d' => $dispositivo, 'urlApi' => $request->query('url') ?: url('/api/esp32')])->render();

        return response($ino, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="makiyaku_' . str($dispositivo->nombre)->slug('_') . '.ino"',
        ]);
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'parcela_id' => ['nullable', Rule::exists('parcelas', 'id')->where('user_id', $request->user()->id)],
            'modelo' => ['nullable', 'string', 'max:40'],
            'intervalo_seg' => ['nullable', 'integer', 'min:10', 'max:3600'],
        ], [
            'nombre.required' => 'Ponle un nombre al dispositivo, por ejemplo "Sensor parcela norte".',
            'parcela_id.exists' => 'Elige una de tus parcelas.',
            'intervalo_seg.min' => 'El intervalo mínimo es de 10 segundos.',
        ]) + ['modelo' => $request->input('modelo') ?: 'ESP32', 'intervalo_seg' => (int) ($request->input('intervalo_seg') ?: 60)];
    }

    private function autorizar(Request $request, Dispositivo $d): void
    {
        abort_unless($d->user_id === $request->user()->id, 404);
    }
}
