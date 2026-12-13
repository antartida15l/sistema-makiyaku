<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Dispositivo;
use App\Models\LecturaSensor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\Support\CreaEscenarios;
use Tests\TestCase;

class SensoresYAsistenteTest extends TestCase
{
    use RefreshDatabase, CreaEscenarios;

    private function dispositivo(array $extra = []): Dispositivo
    {
        $p = $this->crearParcela(['humedad_minima' => 30, 'humedad_maxima' => 70]);

        return Dispositivo::create($extra + ['user_id' => $p->user_id, 'parcela_id' => $p->id, 'nombre' => 'ESP norte', 'token' => Dispositivo::nuevoToken()]);
    }

    public function test_esp32_rechaza_token_invalido(): void
    {
        $this->postJson('/api/esp32/lecturas', ['humedad_suelo' => 40], ['X-Device-Token' => 'mk_falso'])->assertStatus(401);
    }

    public function test_esp32_guarda_lectura_y_ordena_regar_con_suelo_seco(): void
    {
        $d = $this->dispositivo(['riego_automatico' => true]);

        $this->postJson('/api/esp32/lecturas', ['humedad_suelo' => 18, 'temperatura' => 21.5, 'hum' => 55, 'rssi' => -60, 'basura' => 'x', 'luz' => 999999], ['X-Device-Token' => $d->token])
            ->assertCreated()->assertJson(['ok' => true, 'guardadas' => 1, 'regar' => true]);

        $l = LecturaSensor::first();
        $this->assertSame(18.0, $l->humedad_suelo);
        $this->assertSame(55.0, $l->humedad_aire);   // alias "hum"
        $this->assertNull($l->luz);                   // fuera de rango
        $this->assertNotNull($d->fresh()->ultima_conexion);
        $this->assertTrue(Alerta::where('grupo', 'sensor')->where('parcela_id', $d->parcela_id)->exists());
    }

    public function test_esp32_no_riega_si_el_riego_automatico_esta_apagado_y_acepta_lotes(): void
    {
        $d = $this->dispositivo();

        $this->withToken($d->token)->postJson('/api/esp32/lecturas', ['lecturas' => [['humedad_suelo' => 10], ['humedad_suelo' => 12]]])
            ->assertCreated()->assertJson(['guardadas' => 2, 'regar' => false]);

        $this->getJson('/api/esp32/config?token=' . $d->token)->assertOk()
            ->assertJsonPath('parcela.humedad_minima', 30)->assertJsonPath('dispositivo.nombre', 'ESP norte');
    }

    public function test_pantallas_de_sensores_exportan_y_simulan(): void
    {
        $d = $this->dispositivo();
        $this->actingAs($d->user);

        $this->postJson(route('sensores.simular', $d), ['cuantas' => 5])->assertOk()->assertJson(['creadas' => 5]);
        $this->getJson(route('sensores.datos', $d))->assertOk()->assertJsonPath('total', 5);

        $csv = $this->get(route('sensores.exportar', $d));
        $csv->assertOk();
        $this->assertStringContainsString('humedad_suelo', $csv->streamedContent());
        $this->assertStringContainsString('"lecturas":[', $this->get(route('sensores.exportar', [$d, 'formato' => 'json']))->streamedContent());
        $this->assertStringContainsString($d->token, $this->get(route('sensores.codigo', $d))->getContent());

        $otro = User::factory()->create();
        $this->actingAs($otro)->get(route('sensores.show', $d))->assertNotFound();
    }

    public function test_crear_dispositivo(): void
    {
        $p = $this->crearParcela();
        $this->actingAs($p->user)->post(route('sensores.store'), ['nombre' => 'Mi ESP', 'parcela_id' => $p->id, 'intervalo_seg' => 30])->assertRedirect();
        $this->assertSame(30, Dispositivo::first()->intervalo_seg);
        $this->assertStringStartsWith('mk_', Dispositivo::first()->token);
    }

    public function test_asistente_usa_gemini_y_cae_a_respuesta_local(): void
    {
        $p = $this->crearParcela();
        config(['services.gemini.keys' => ['k1', 'k2']]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'cuota']], 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Riega **mañana** temprano.']]]]]])
            ->push([], 500)->push([], 500)]);

        $this->actingAs($p->user)->postJson(route('asistente.chat'), ['mensaje' => '¿Cuándo riego?'])
            ->assertOk()->assertJson(['fuente' => 'gemini', 'respuesta' => 'Riega **mañana** temprano.']);

        $this->postJson(route('asistente.chat'), ['mensaje' => 'como conecto mi esp32', 'historial' => [['role' => 'user', 'text' => 'hola']]])
            ->assertOk()->assertJson(['fuente' => 'local'])->assertJsonFragment(['fuente' => 'local']);
    }

    public function test_google_crea_cuenta_y_vincula_existente(): void
    {
        $g = (new GoogleUser)->map(['id' => 'g-123', 'name' => 'Rosa Quispe', 'email' => 'Rosa@Gmail.com', 'avatar' => 'https://x/a.jpg']);
        Socialite::shouldReceive('driver->user')->andReturn($g);

        $this->get('/auth/google/callback')->assertRedirect(route('dashboard', absolute: false));
        $u = User::where('email', 'rosa@gmail.com')->first();
        $this->assertNotNull($u->email_verified_at);
        $this->assertSame('google', $u->provider);
        $this->assertAuthenticatedAs($u);

        auth()->logout();
        $this->get('/auth/google/callback');
        $this->assertSame(1, User::count());
    }

    public function test_cuenta_de_google_crea_contrasena_y_se_elimina_con_su_correo(): void
    {
        $u = User::factory()->create(['provider' => 'google', 'password_definida' => false]);
        $this->actingAs($u)->get('/profile')->assertOk()->assertSee('Crear contraseña')->assertDontSee('Contraseña actual');

        $this->put('/password', ['password' => 'campo2026', 'password_confirmation' => 'campo2026'])->assertSessionHasNoErrors();
        $this->assertTrue($u->fresh()->tienePassword());

        $g = User::factory()->create(['provider' => 'google', 'password_definida' => false]);
        $this->actingAs($g)->delete('/profile', ['email_confirmacion' => 'otro@x.com'])->assertSessionHasErrorsIn('userDeletion', 'email_confirmacion');
        $this->actingAs($g)->delete('/profile', ['email_confirmacion' => $g->email])->assertRedirect('/');
        $this->assertNull(User::find($g->id));
    }

    public function test_revisar_sensores_avisa_desconexion_y_la_cierra_al_volver(): void
    {
        $d = $this->dispositivo(['ultima_conexion' => now()->subHours(2)]);
        $this->artisan('sensores:revisar')->assertSuccessful();
        $this->assertSame(1, Alerta::where('tipo', 'sensor_desconectado')->activas()->count());

        $this->postJson('/api/esp32/lecturas', ['humedad_suelo' => 50], ['X-Device-Token' => $d->token])->assertCreated();
        $this->artisan('sensores:revisar')->assertSuccessful();
        $this->assertSame(0, Alerta::where('tipo', 'sensor_desconectado')->activas()->count());
    }

    public function test_ficha_de_parcela_muestra_el_sensor(): void
    {
        $d = $this->dispositivo();
        $this->postJson('/api/esp32/lecturas', ['humedad_suelo' => 22], ['X-Device-Token' => $d->token]);
        $this->actingAs($d->user)->get(route('parcelas.show', $d->parcela_id))->assertOk()->assertSee('Sensor en el campo')->assertSee('El suelo está seco');
    }
}
