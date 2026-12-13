<?php

namespace App\Http\Controllers;

use App\Http\Requests\CultivoRequest;
use App\Models\Cultivo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CultivoController extends Controller
{
    /** Catalogo con busqueda y filtros por tipo y region. */
    public function index(Request $request)
    {
        $cultivos = Cultivo::query()
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombreCultivo', 'like', '%' . $request->q . '%')->orWhere('nombreCientifico', 'like', '%' . $request->q . '%')))
            ->when($request->filled('tipo'), fn ($q) => $q->where('tipo', $request->tipo))
            ->when($request->filled('region'), fn ($q) => $q->where('region', $request->region))
            ->when($request->filled('sequia'), fn ($q) => $q->where('sensibilidadSequia', $request->sequia))
            ->withCount(['parcelas as mis_parcelas' => fn ($q) => $q->where('user_id', Auth::id())])
            ->orderBy('nombreCultivo')
            ->paginate(18)
            ->withQueryString();

        return view('cultivos.index', [
            'cultivos' => $cultivos,
            'filtros' => $request->only(['q', 'tipo', 'region', 'sequia']),
            'total' => Cultivo::count(),
            'vista' => $request->query('vista') === 'tabla' ? 'tabla' : 'fotos',
        ]);
    }

    public function create()
    {
        return view('cultivos.create');
    }

    public function store(CultivoRequest $request)
    {
        $cultivo = Cultivo::create($this->datos($request));
        $this->guardarFoto($request, $cultivo);

        return redirect()->route('cultivos.show', $cultivo)->with('success', "Cultivo \"{$cultivo->nombreCultivo}\" creado.");
    }

    public function show(Cultivo $cultivo)
    {
        $cultivo->load(['parcelas' => fn ($q) => $q->where('user_id', Auth::id())->with('ubicacion')]);

        return view('cultivos.show', ['cultivo' => $cultivo, 'comparacion' => $this->comparar($cultivo)]);
    }

    public function edit(Cultivo $cultivo)
    {
        return view('cultivos.edit', compact('cultivo'));
    }

    public function update(CultivoRequest $request, Cultivo $cultivo)
    {
        $cultivo->update($this->datos($request));
        $this->guardarFoto($request, $cultivo);

        return redirect()->route('cultivos.show', $cultivo)->with('success', 'Cambios guardados.');
    }

    public function destroy(Cultivo $cultivo)
    {
        $enUso = $cultivo->parcelas()->count();

        if ($enUso > 0) {
            return redirect()->route('cultivos.show', $cultivo)
                ->with('error', "No se puede eliminar: {$enUso} parcela(s) usan este cultivo. Cámbialas de cultivo primero.");
        }

        $this->borrarFoto($cultivo);
        $cultivo->delete();

        return redirect()->route('cultivos.index')->with('success', 'Cultivo eliminado.');
    }

    /**
     * Compara el cultivo con el promedio del catalogo en agua, frecuencia,
     * tolerancia de temperatura y ciclo. Las barras usan el maximo del catalogo como 100%.
     */
    private function comparar(Cultivo $c): array
    {
        $todos = Cultivo::query()->get(['litrosPorM2Dia', 'frecuenciaRiegoMin', 'frecuenciaRiegoMax', 'tempCriticaMinima', 'tempCriticaMaxima', 'cicloProductivo', 'diasCriticosSinAgua']);
        $n = fn ($v, $d = 1) => $d ? rtrim(rtrim(number_format((float) $v, $d, ',', ''), '0'), ',') : number_format((float) $v, 0, ',', '.'); // sin decimales no se recortan ceros (180 no es 18)

        $metricas = [
            ['Consumo de agua', fn ($x) => (float) $x->litrosPorM2Dia, fn ($v) => $n($v, 2) . ' L/m²', 'más agua', 'menos agua'],
            ['Días entre riegos', fn ($x) => ($x->frecuenciaRiegoMin + $x->frecuenciaRiegoMax) / 2, fn ($v) => $n($v) . ' días', 'riegos más espaciados', 'riegos más seguidos'],
            ['Aguante sin agua', fn ($x) => (float) $x->diasCriticosSinAgua, fn ($v) => $n($v, 0) . ' días', 'más resistente a la sequía', 'menos resistente a la sequía'],
            ['Rango de temperatura', fn ($x) => (float) $x->tempCriticaMaxima - (float) $x->tempCriticaMinima, fn ($v) => $n($v) . ' °C', 'tolera más clima', 'tolera menos clima'],
            ['Ciclo', fn ($x) => (float) $x->cicloProductivo, fn ($v) => $n($v, 0) . ' días', 'ciclo más largo', 'ciclo más corto'],
        ];

        $filas = [];
        foreach ($metricas as [$nombre, $f, $fmt, $mas, $menos]) {
            $valores = $todos->map($f)->filter(fn ($v) => $v > 0);
            $v = $f($c);
            if ($valores->isEmpty() || $v <= 0) {
                continue;
            }
            $prom = $valores->avg();
            $max = max($valores->max(), $v);
            $dif = $prom > 0 ? round(($v - $prom) / $prom * 100) : 0;
            $filas[] = [
                'nombre' => $nombre, 'texto' => $fmt($v), 'prom_texto' => $fmt($prom),
                'pct' => round($v / $max * 100, 1), 'prom_pct' => round($prom / $max * 100, 1),
                'lectura' => abs($dif) < 8 ? 'Cerca del promedio' : abs($dif) . '% ' . ($dif > 0 ? 'por encima: ' . $mas : 'por debajo: ' . $menos),
            ];
        }

        return ['total' => $todos->count(), 'filas' => $filas];
    }

    /** Datos del formulario sin los campos de la foto. */
    private function datos(CultivoRequest $request): array
    {
        return collect($request->validated())->except(['foto', 'quitar_foto'])->all();
    }

    /**
     * Guarda la foto subida en public/img/cultivos/subidas (no necesita storage:link)
     * y la reduce a 1200 px de ancho si GD esta disponible.
     */
    private function guardarFoto(CultivoRequest $request, Cultivo $cultivo): void
    {
        if ($request->boolean('quitar_foto') && !$request->hasFile('foto')) {
            $this->borrarFoto($cultivo);
            $cultivo->update(['imagen' => null]);

            return;
        }

        if (!$request->hasFile('foto')) {
            return;
        }

        $dir = public_path('img/cultivos/subidas');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $archivo = $request->file('foto');
        $nombre = $cultivo->idCultivo . '-' . Str::random(8) . '.' . $archivo->extension();
        $archivo->move($dir, $nombre);
        $this->reducir($dir . DIRECTORY_SEPARATOR . $nombre);

        $this->borrarFoto($cultivo);
        $cultivo->update(['imagen' => 'img/cultivos/subidas/' . $nombre]);
    }

    private function reducir(string $ruta): void
    {
        if (!function_exists('imagecreatefromstring')) {
            return;
        }

        $img = @imagecreatefromstring((string) file_get_contents($ruta));
        if (!$img || imagesx($img) <= 1200) {
            return;
        }

        $nueva = imagescale($img, 1200);
        match (strtolower(pathinfo($ruta, PATHINFO_EXTENSION))) {
            'png' => imagepng($nueva, $ruta, 8),
            'webp' => imagewebp($nueva, $ruta, 82),
            default => imagejpeg($nueva, $ruta, 82),
        };
    }

    private function borrarFoto(Cultivo $cultivo): void
    {
        if ($cultivo->imagen && str_starts_with($cultivo->imagen, 'img/cultivos/subidas/') && is_file(public_path($cultivo->imagen))) {
            @unlink(public_path($cultivo->imagen));
        }
    }
}
