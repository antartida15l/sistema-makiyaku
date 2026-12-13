<?php

namespace App\Http\Controllers;

use App\Services\AsistenteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AsistenteController extends Controller
{
    private const MAX_DIA = 80;

    public function __construct(private AsistenteService $yaku)
    {
    }

    public function index()
    {
        return view('asistente.index', ['conIa' => $this->yaku->disponible()]);
    }

    public function chat(Request $request)
    {
        $datos = $request->validate([
            'mensaje' => ['required', 'string', 'max:800'],
            'historial' => ['nullable', 'array', 'max:24'],
            'historial.*.role' => ['nullable', 'string', 'in:user,model,assistant'],
            'historial.*.text' => ['nullable', 'string', 'max:4000'],
        ]);

        $clave = 'yaku:' . $request->user()->id . ':' . now()->format('Ymd');
        if (RateLimiter::tooManyAttempts($clave, self::MAX_DIA)) {
            return response()->json([
                'respuesta' => 'Llegaste al límite de mensajes de hoy. Vuelve mañana para seguir conversando con Yaku.',
                'fuente' => 'limite',
            ], 429);
        }
        RateLimiter::hit($clave, 86400);

        $r = $this->yaku->responder($request->user(), trim($datos['mensaje']), $datos['historial'] ?? []);

        return response()->json($r + ['restantes' => RateLimiter::remaining($clave, self::MAX_DIA)]);
    }
}
