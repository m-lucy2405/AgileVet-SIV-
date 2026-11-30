<?php

namespace Tests\Feature\NoFuncionales;

use App\Models\Cliente;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Protección de los datos y de la sesión.
 *
 * Comprueba que las pantallas con sesión no queden guardadas en el historial
 * del navegador, que el sistema no interprete el HTML escrito en los
 * formularios y que las contraseñas se guarden cifradas.
 */
class ProteccionDeSesionTest extends TestCase
{
    use RefreshDatabase;

    private User $recepcionista;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recepcionista = $this->crearUsuario('Recepcionista');
    }

    public function test_las_pantallas_con_sesion_no_se_guardan_en_el_navegador(): void
    {
        $cacheControl = $this->actingAs($this->recepcionista)
            ->get(route('clientes.index'))
            ->assertOk()
            ->headers->get('Cache-Control');

        // no-store es la directiva que impide que el botón «Atrás» vuelva a
        // mostrar la pantalla después de cerrar sesión.
        $this->assertStringContainsString('no-store', (string) $cacheControl);
        $this->assertStringContainsString('must-revalidate', (string) $cacheControl);
    }

    public function test_el_nombre_con_etiquetas_html_se_muestra_como_texto(): void
    {
        Cliente::query()->create([
            'nombre' => '<b>Prueba</b>',
            'telefono' => '70000000',
            'direccion' => 'San Miguel',
        ]);

        $respuesta = $this->actingAs($this->recepcionista)
            ->get(route('clientes.index'))
            ->assertOk();

        // Aparece el texto literal, no la etiqueta interpretada.
        $respuesta->assertSee('<b>Prueba</b>');
        $respuesta->assertDontSee('<b>Prueba</b>', false);
    }

    public function test_la_contrasena_se_guarda_cifrada(): void
    {
        $usuario = User::factory()->create([
            'rol_id' => $this->recepcionista->rol_id,
            'password_hash' => 'claveDePrueba123',
        ]);

        $guardada = $usuario->fresh()->password_hash;

        $this->assertNotSame('claveDePrueba123', $guardada);
        $this->assertStringStartsWith('$2y$', $guardada);
        $this->assertTrue(Hash::check('claveDePrueba123', $guardada));
    }

    public function test_la_contrasena_no_viaja_en_la_respuesta(): void
    {
        $this->actingAs($this->recepcionista)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee($this->recepcionista->password_hash, false);
    }

    private function crearUsuario(string $rol): User
    {
        $role = Role::query()->firstOrCreate(
            ['nombre' => $rol],
            ['descripcion' => "Rol {$rol} para pruebas."],
        );

        return User::factory()->create(['rol_id' => $role->id]);
    }
}
