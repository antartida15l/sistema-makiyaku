<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Cultivo;
use App\Models\EventoRiego;
use App\Services\AlertaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\CreaEscenarios;
use Tests\TestCase;

class FotosMetricasAlertasTest extends TestCase
{
    use RefreshDatabase, CreaEscenarios;

    public function test_cada_cultivo_tiene_una_foto_real_del_catalogo(): void
    {
        $casos = [
            'Papa (Sierra)' => 'papa', 'Papaya' => 'papaya', 'Maíz Choclo' => 'choclo', 'Maíz Amiláceo' => 'maiz-amilaceo',
            'Maíz Amarillo Duro' => 'maiz', 'Caña de Azúcar' => 'cana-de-azucar', 'Cañihua' => 'canihua',
            'Habas' => 'habas', 'Arándanos' => 'arandanos', 'Banano Orgánico' => 'banano', 'Palma Aceitera' => 'palma-aceitera',
        ];

        foreach ($casos as $nombre => $clave) {
            $c = new Cultivo(['nombreCultivo' => $nombre, 'tipo' => 'Otros']);
            $this->assertSame($clave, $c->foto_clave, $nombre);
            $this->assertFileExists(public_path("img/cultivos/{$clave}.jpg"));
        }

        // Sin coincidencia por nombre se usa la foto de su tipo
        $raro = new Cultivo(['nombreCultivo' => 'Kiwicha experimental', 'tipo' => 'Hortalizas']);
        $this->assertSame('tipo-hortalizas', $raro->foto_clave);
        $this->assertNotNull($raro->foto_credito);
        $this->assertFileExists(public_path('img/cultivos/tipo-hortalizas.jpg'));
    }

    public function test_todas_las_fotos_del_catalogo_existen_y_tienen_credito(): void
    {
        $creditos = json_decode(file_get_contents(public_path('img/cultivos/creditos.json')), true);

        foreach (array_unique(array_merge(array_values(Cultivo::FOTOS), array_values(Cultivo::FOTOS_TIPO))) as $clave) {
            $this->assertFileExists(public_path("img/cultivos/{$clave}.jpg"), $clave);
            $this->assertArrayHasKey($clave, $creditos, $clave);
            $this->assertNotEmpty($creditos[$clave]['licencia'], $clave);
        }
    }

    public function test_catalogo_muestra_fotos_y_vista_tabla(): void
    {
        $p = $this->crearParcela();
        $this->actingAs($p->user);

        $this->get('/cultivos')->assertOk()->assertSee('crop-card', false)->assertSee('img/cultivos/papa.jpg', false);
        $this->get('/cultivos?vista=tabla')->assertOk()->assertSee('crop-mini', false)->assertDontSee('crop-card', false);
        $this->get(route('cultivos.show', $p->cultivo))->assertOk()->assertSee('crop-hero', false)->assertSee('Frente al promedio del catálogo')
            ->assertSee('60% a 80%')->assertSee('150 días')->assertDontSee('15 días a cosecha'); // los enteros no pierden su cero
    }

    public function test_subir_y_quitar_foto_propia_de_un_cultivo(): void
    {
        $p = $this->crearParcela();
        $this->actingAs($p->user);
        $cultivo = $p->cultivo;
        $datos = $cultivo->only(['nombreCultivo', 'tipo', 'region', 'frecuenciaRiegoMin', 'frecuenciaRiegoMax', 'litrosPorM2Dia', 'humedadOptimaMin', 'humedadOptimaMax', 'sensibilidadSequia', 'diasCriticosSinAgua', 'etapaMayorConsumo', 'tempCriticaMinima', 'tempCriticaMaxima', 'sensibilidadHeladas']);

        // Foto real (sin depender de la extension GD en las pruebas)
        $tmp = tempnam(sys_get_temp_dir(), 'mk') . '.jpg';
        copy(public_path('img/cultivos/papa.jpg'), $tmp);
        $this->put(route('cultivos.update', $cultivo), $datos + ['foto' => new UploadedFile($tmp, 'mi-papa.jpg', 'image/jpeg', null, true)])
            ->assertRedirect(route('cultivos.show', $cultivo));

        $cultivo->refresh();
        $this->assertStringStartsWith('img/cultivos/subidas/', $cultivo->imagen);
        $ruta = public_path($cultivo->imagen);
        $this->assertFileExists($ruta);
        $this->assertStringContainsString('subidas', $cultivo->foto);
        $this->assertNull($cultivo->foto_credito);

        $this->put(route('cultivos.update', $cultivo), $datos + ['quitar_foto' => 1])->assertRedirect();
        $this->assertNull($cultivo->fresh()->imagen);
        $this->assertFileDoesNotExist($ruta);

        $this->put(route('cultivos.update', $cultivo), $datos + ['foto' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('foto');
    }

    public function test_viento_fuerte_y_riesgo_de_hongos_generan_alertas_unicas(): void
    {
        $p = $this->crearParcela(['ultimo_riego' => now()->subDay()]);
        $this->crearClima($p, ['viento_velocidad' => 9, 'viento_rafaga' => 19, 'humedad' => 94, 'temperatura' => 18, 'lluvia_72h_mm' => 8]);

        app(AlertaService::class)->generarAlertasParcela($p->fresh());
        app(AlertaService::class)->generarAlertasParcela($p->fresh());

        $viento = Alerta::where('parcela_id', $p->id)->where('grupo', 'viento')->where('archivada', false)->get();
        $hongos = Alerta::where('parcela_id', $p->id)->where('grupo', 'hongos')->where('archivada', false)->get();
        $this->assertCount(1, $viento);
        $this->assertCount(1, $hongos);
        $this->assertSame('alto', $viento->first()->nivel);            // 68 km/h
        $this->assertSame('medio', $hongos->first()->nivel);
        $this->assertStringContainsString('No fumigues', $viento->first()->mensaje);

        // El clima mejora: ambas se cierran solas
        $this->crearClima($p, ['fecha_registro' => now()->addMinute(), 'viento_velocidad' => 2, 'viento_rafaga' => 4, 'humedad' => 50]);
        app(AlertaService::class)->generarAlertasParcela($p->fresh());
        $this->assertSame(0, Alerta::where('parcela_id', $p->id)->whereIn('grupo', ['viento', 'hongos'])->where('archivada', false)->count());
    }

    public function test_pagina_de_alertas_muestra_estadisticas_y_archiva_todo_de_una_vez(): void
    {
        $p = $this->crearParcela(['ultimo_riego' => now()->subDays(9)]);
        $this->crearClima($p, ['viento_rafaga' => 19, 'temp_min_suelo' => -4, 'temp_min_prevista' => -3]);
        app(AlertaService::class)->generarAlertasParcela($p->fresh());
        $this->actingAs($p->user);

        $this->assertGreaterThanOrEqual(3, Alerta::where('user_id', $p->user_id)->where('archivada', false)->count());

        $this->get('/alertas')->assertOk()->assertSee('Últimos 30 días')->assertSee('Urgencia')->assertSee('Por qué esta urgencia');

        $this->postJson(route('alertas.marcar-todas-leidas'))->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, Alerta::where('user_id', $p->user_id)->where('archivada', false)->count());
        $this->assertSame(Alerta::where('user_id', $p->user_id)->count(), Alerta::where('user_id', $p->user_id)->where('archivada_por', 'usuario')->count());
    }

    public function test_panel_muestra_salud_cosechas_y_agua_por_parcela(): void
    {
        $p = $this->crearParcela(['fecha_siembra' => now()->subDays(140)->toDateString()]);
        EventoRiego::create(['parcela_id' => $p->id, 'fecha_riego' => now()->subDays(2), 'cantidad_agua' => 300, 'tipo_riego' => 'manual']);
        $this->actingAs($p->user);

        $r = $this->get('/dashboard')->assertOk()
            ->assertSee('Salud del campo')->assertSee('Calendario de cosecha')->assertSee('Agua por parcela')
            ->assertSee('Riegos en 30 días')->assertSee('img/cultivos/papa.jpg', false);

        // Solo hay un aviso informativo (se acerca la cosecha): salud casi perfecta
        $this->assertGreaterThanOrEqual(95, $r->viewData('metricas')['salud']['valor']);
        $this->assertSame('Excelente', $r->viewData('metricas')['salud']['texto']);
        $this->assertSame(10, $r->viewData('cosechas')->first()['faltan']);
        $this->assertSame(300.0, (float) $r->viewData('aguaParcela')->first()['valor']);
    }
}
