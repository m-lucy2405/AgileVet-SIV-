<?php

namespace Tests\Feature\NoFuncionales;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Límite de intentos de inicio de sesión.
 *
 * Comprueba que el sistema permita cinco intentos fallidos y bloquee a partir
 * del sexto, que el bloqueo se aplique al correo y no a toda la aplicación, y
 * que la pantalla de bloqueo se presente en español y con el diseño del
 * sistema, tal como exige la incidencia IN-CP-N-02-01.
 */
class LimiteDeIntentosTest extends TestCase
{
    use RefreshDatabase;

    private const CORREO = 'prueba.bloqueo@agilevet.com';

    private const CLAVE_INCORRECTA = 'claveIncorrecta';

    public function test_los_primeros_cinco_intentos_fallidos_no_bloquean(): void
    {
        foreach (range(1, 5) as $intento) {
            $this->intentarEntrar(self::CORREO)
                ->assertStatus(302);
        }
    }

    public function test_el_sexto_intento_devuelve_el_codigo_429(): void
    {
        $this->agotarIntentos(self::CORREO);

        $this->intentarEntrar(self::CORREO)
            ->assertTooManyRequests();
    }

    public function test_la_pantalla_de_bloqueo_esta_en_espanol_y_con_el_diseno_del_sistema(): void
    {
        $this->agotarIntentos(self::CORREO);

        $respuesta = $this->intentarEntrar(self::CORREO)
            ->assertTooManyRequests();

        $respuesta->assertSee('Demasiados intentos');
        $respuesta->assertSee('Volver al inicio de sesión');
        $respuesta->assertDontSee('Too Many Requests');
    }

    public function test_el_bloqueo_se_aplica_al_correo_y_no_a_toda_la_aplicacion(): void
    {
        $this->agotarIntentos(self::CORREO);

        $this->intentarEntrar(self::CORREO)
            ->assertTooManyRequests();

        // Otro correo conserva sus propios intentos disponibles.
        $this->intentarEntrar('otro.correo@agilevet.com')
            ->assertStatus(302);
    }

    /* ------------------------------------------------------------------
     | Apoyo
     * ------------------------------------------------------------------ */

    /**
     * Envía un intento de inicio de sesión con una contraseña incorrecta.
     */
    private function intentarEntrar(string $correo): TestResponse
    {
        return $this->post(route('login.post'), [
            'email' => $correo,
            'password' => self::CLAVE_INCORRECTA,
        ]);
    }

    /**
     * Consume los cinco intentos permitidos para un correo.
     */
    private function agotarIntentos(string $correo): void
    {
        foreach (range(1, 5) as $intento) {
            $this->intentarEntrar($correo);
        }
    }
}
