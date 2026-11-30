<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Consulta;
use App\Models\Expediente;
use App\Models\Mascota;
use App\Models\Role;
use App\Models\Tratamiento;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas del módulo de auditoría: registro automático de cambios (trait Auditable),
 * registro de sesiones y pantalla del administrador.
 *
 * @author Equipo de desarrollo AgileVet-SIV
 */
class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00'));
    }

    /* ------------------------------------------------------------------
     | Trait Auditable
     * ------------------------------------------------------------------ */

    public function test_creacion_de_un_modelo_registra_sus_valores(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');
        $mascota = $this->crearMascota();

        $this->actingAs($veterinario);

        $expediente = $mascota->expediente()->create([
            'fecha_apertura' => now(),
            'alergias' => 'Polen',
        ]);

        $registro = $this->ultimoRegistro('expedientes');

        $this->assertSame(Auditoria::CREAR, $registro->accion);
        $this->assertSame($veterinario->id, $registro->usuario_id);
        $this->assertSame($expediente->id, $registro->registro_id);
        $this->assertNull($registro->valores_anteriores);
        $this->assertSame('Polen', $registro->valores_nuevos['alergias']);
    }

    public function test_registra_solo_campos_modificados_con_valores_anteriores_y_nuevos(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');

        $expediente = $this->crearExpediente([
            'alergias' => 'Ninguna',
            'antecedentes' => 'Sin antecedentes',
        ]);

        $this->actingAs($veterinario);

        $expediente->update([
            'alergias' => 'Penicilina',
            'antecedentes' => 'Sin antecedentes',
        ]);

        $registro = $this->ultimoRegistro('expedientes');

        $this->assertSame(Auditoria::MODIFICAR, $registro->accion);

        // Solo las alergias cambiaron: los antecedentes no deben aparecer.
        $this->assertSame(
            ['alergias' => 'Ninguna'],
            $registro->valores_anteriores
        );

        $this->assertSame(
            ['alergias' => 'Penicilina'],
            $registro->valores_nuevos
        );
    }

    public function test_no_registra_cambios_exclusivos_de_marcas_de_tiempo(): void
    {
        $expediente = $this->crearExpediente();

        $this->actingAs($this->crearUsuario('Veterinario'));

        $this->travel(1)->hours();

        $expediente->touch();

        $this->assertSame(
            0,
            Auditoria::query()
                ->where('tabla_afectada', 'expedientes')
                ->count()
        );
    }

    public function test_eliminacion_de_un_modelo_registra_sus_valores_anteriores(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');
        $expediente = $this->crearExpediente();

        $consulta = Consulta::query()->create([
            'expediente_id' => $expediente->id,
            'veterinario_id' => $veterinario->id,
            'fecha_consulta' => now(),
            'motivo' => 'Control',
            'diagnostico' => 'Sano',
        ]);

        $tratamiento = Tratamiento::query()->create([
            'consulta_id' => $consulta->id,
            'medicamento' => 'Amoxicilina',
            'dosis' => '1 tableta',
            'frecuencia' => 'cada 8 horas',
            'duracion' => '7 días',
        ]);

        $this->actingAs($veterinario);

        $tratamiento->delete();

        $registro = $this->ultimoRegistro('tratamientos');

        $this->assertSame(Auditoria::ELIMINAR, $registro->accion);

        $this->assertSame(
            'Amoxicilina',
            $registro->valores_anteriores['medicamento']
        );

        $this->assertNull($registro->valores_nuevos);
    }

    public function test_las_contrasenas_nunca_se_almacenan_en_la_auditoria(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $usuario = $this->crearUsuario('Recepcionista');

        $this->actingAs($administrador);

        // Si solo cambia la contraseña, no se registra nada.
        $usuario->update([
            'password_hash' => 'otra-contraseña-segura',
        ]);

        $this->assertSame(
            0,
            Auditoria::query()
                ->where('tabla_afectada', 'users')
                ->where('accion', Auditoria::MODIFICAR)
                ->count()
        );

        // Se registra el nombre, pero nunca la contraseña.
        $usuario->update([
            'nombre' => 'Nuevo nombre',
            'password_hash' => 'otra-contraseña-mas',
        ]);

        $registro = $this->ultimoRegistro('users');

        $this->assertSame(
            ['nombre' => 'Nuevo nombre'],
            $registro->valores_nuevos
        );

        $this->assertArrayNotHasKey(
            'password_hash',
            $registro->valores_anteriores
        );

        // Ningún registro de auditoría contiene la contraseña.
        Auditoria::query()->get()->each(
            function (Auditoria $auditoria): void {
                $this->assertArrayNotHasKey(
                    'password_hash',
                    $auditoria->valores_nuevos ?? []
                );

                $this->assertArrayNotHasKey(
                    'password_hash',
                    $auditoria->valores_anteriores ?? []
                );
            }
        );
    }

    public function test_no_registra_cambios_sin_un_usuario_autenticado(): void
    {
        // Sin actingAs(): como en los seeders o en la consola.
        $this->crearExpediente([
            'alergias' => 'Polen',
        ]);

        $this->assertSame(
            0,
            Auditoria::query()->count()
        );
    }

    /* ------------------------------------------------------------------
     | Sesiones
     * ------------------------------------------------------------------ */

    public function test_registra_el_inicio_y_cierre_de_sesion(): void
    {
        $usuario = $this->crearUsuario('Recepcionista');

        event(new Login('web', $usuario, false));
        event(new Logout('web', $usuario));

        $this->assertDatabaseHas('auditoria', [
            'usuario_id' => $usuario->id,
            'accion' => Auditoria::INICIO_SESION,
            'tabla_afectada' => 'users',
        ]);

        $this->assertDatabaseHas('auditoria', [
            'usuario_id' => $usuario->id,
            'accion' => Auditoria::CIERRE_SESION,
            'tabla_afectada' => 'users',
        ]);
    }

    /* ------------------------------------------------------------------
     | Pantalla del administrador
     * ------------------------------------------------------------------ */

    public function test_administrador_visualiza_registros_y_filtra_por_accion(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $veterinario = $this->crearUsuario('Veterinario');

        event(new Login('web', $veterinario, false));

        $this->actingAs($veterinario);

        $this->crearExpediente([
            'alergias' => 'Polen',
        ]);

        // Sin filtros: aparecen el inicio de sesión y la creación del expediente.
        $this->actingAs($administrador)
            ->get(route('auditoria.index'))
            ->assertOk()
            ->assertViewHas('registros', function ($registros): bool {
                $acciones = collect($registros->items())->pluck('accion');

                return $registros->total() === 2
                    && $acciones->contains(Auditoria::INICIO_SESION)
                    && $acciones->contains(Auditoria::CREAR);
            });

        // Filtrando por inicio de sesión: solo queda ese registro.
        $this->get(route('auditoria.index', [
            'accion' => Auditoria::INICIO_SESION,
        ]))
            ->assertOk()
            ->assertViewHas('registros', function ($registros): bool {
                return $registros->total() === 1
                    && $registros->first()->accion === Auditoria::INICIO_SESION;
            });
    }

    public function test_administrador_visualiza_valores_anteriores_y_nuevos(): void
    {
        $administrador = $this->crearUsuario('Administrador');

        $expediente = $this->crearExpediente([
            'alergias' => 'Ninguna',
        ]);

        $this->actingAs($this->crearUsuario('Veterinario'));

        $expediente->update([
            'alergias' => 'Penicilina',
        ]);

        $registro = $this->ultimoRegistro('expedientes');

        $this->actingAs($administrador)
            ->get(route('auditoria.show', $registro))
            ->assertOk()
            ->assertSee('Modificación')
            ->assertSee('Alergias')
            ->assertSee('Ninguna')
            ->assertSee('Penicilina');
    }

    public function test_recepcionista_no_puede_acceder_a_la_auditoria(): void
    {
        $recepcionista = $this->crearUsuario('Recepcionista');

        $registro = Auditoria::query()->create([
            'usuario_id' => $recepcionista->id,
            'accion' => Auditoria::INICIO_SESION,
            'tabla_afectada' => 'users',
            'registro_id' => $recepcionista->id,
            'fecha_accion' => now(),
        ]);

        $this->actingAs($recepcionista);

        $this->get(route('auditoria.index'))
            ->assertForbidden();

        $this->get(route('auditoria.show', $registro))
            ->assertForbidden();
    }

    public function test_auditoria_requiere_autenticacion(): void
    {
        $this->get(route('auditoria.index'))
            ->assertRedirect(route('login'));
    }

    public function test_filtro_de_fechas_rechaza_un_rango_invertido(): void
    {
        $this->actingAs($this->crearUsuario('Administrador'))
            ->get(route('auditoria.index', [
                'desde' => '2026-10-20',
                'hasta' => '2026-10-10',
            ]))
            ->assertSessionHasErrors([
                'hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
    }

    /* ------------------------------------------------------------------
     | Métodos auxiliares
     * ------------------------------------------------------------------ */

    /**
     * Crea un usuario activo con el rol indicado
     * (sin sesión, no queda en la auditoría).
     */
    private function crearUsuario(string $rol): User
    {
        $registroRol = Role::query()->firstOrCreate(
            ['nombre' => $rol],
            ['descripcion' => "Rol {$rol} para pruebas."],
        );

        return User::factory()->create([
            'rol_id' => $registroRol->id,
        ]);
    }

    /**
     * Crea una mascota con su propietario.
     */
    private function crearMascota(): Mascota
    {
        $cliente = Cliente::query()->create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
            'direccion' => 'San Miguel',
        ]);

        return Mascota::query()->create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Firulais',
            'especie' => 'Canino',
            'sexo' => 'macho',
            'esterilizado' => false,
        ]);
    }

    /**
     * Crea un expediente con los datos indicados.
     *
     * @param array<string, mixed> $datos Datos adicionales del expediente.
     */
    private function crearExpediente(array $datos = []): Expediente
    {
        return $this->crearMascota()
            ->expediente()
            ->create([
                'fecha_apertura' => now(),
                ...$datos,
            ]);
    }

    /**
     * Devuelve el registro de auditoría más reciente de una tabla.
     */
    private function ultimoRegistro(string $tabla): Auditoria
    {
        return Auditoria::query()
            ->where('tabla_afectada', $tabla)
            ->latest('id')
            ->firstOrFail();
    }
}
