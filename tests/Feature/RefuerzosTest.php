<?php

namespace Tests\Feature;

use App\Models\CatalogoDesparasitante;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Desparasitacion;
use App\Models\Mascota;
use App\Models\Role;
use App\Models\User;
use App\Models\Vacunacion;
use App\Services\AgendaRefuerzoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas de los refuerzos automáticos: servicio de agenda, formularios de
 * vacunas y desparasitaciones con catálogo, y pantalla del catálogo.
 *
 * @author Equipo de desarrollo AgileVet-SIV
 */
class RefuerzosTest extends TestCase
{
    use RefreshDatabase;

    private AgendaRefuerzoService $agenda;

    protected function setUp(): void
    {
        parent::setUp();

        // Lunes 16 de noviembre de 2026, 10:00.
        $this->travelTo(
            CarbonImmutable::parse('2026-11-16 10:00:00')
        );

        $this->agenda = app(AgendaRefuerzoService::class);
    }

    /* ------------------------------------------------------------------
     | Servicio de agenda
     * ------------------------------------------------------------------ */

    public function test_reprograma_refuerzo_del_domingo_al_sabado_a_primera_hora(): void
    {
        $cita = $this->agenda->agendar(
            $this->crearMascota(),
            $this->crearUsuario('Veterinario'),
            CarbonImmutable::parse('2026-12-06'),
            'Refuerzo'
        );

        // El refuerzo del domingo se traslada al sábado.
        $this->assertSame(
            '2026-12-05 07:00',
            $cita->fecha_cita->format('Y-m-d H:i')
        );

        $this->assertSame('pendiente', $cita->estado);
    }

    public function test_selecciona_siguiente_horario_libre_del_veterinario(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');

        $this->crearCita(
            $this->crearMascota('Michi'),
            $veterinario,
            '2026-12-05 07:00:00'
        );

        $cita = $this->agenda->agendar(
            $this->crearMascota(),
            $veterinario,
            CarbonImmutable::parse('2026-12-05'),
            'Refuerzo'
        );

        $this->assertSame(
            '2026-12-05 07:30',
            $cita->fecha_cita->format('Y-m-d H:i')
        );
    }

    public function test_selecciona_siguiente_horario_libre_de_la_mascota(): void
    {
        $mascota = $this->crearMascota();

        // La mascota tiene una cita con otro veterinario.
        $this->crearCita(
            $mascota,
            $this->crearUsuario('Veterinario'),
            '2026-12-05 07:00:00'
        );

        $cita = $this->agenda->agendar(
            $mascota,
            $this->crearUsuario('Veterinario'),
            CarbonImmutable::parse('2026-12-05'),
            'Refuerzo'
        );

        $this->assertSame(
            '2026-12-05 07:30',
            $cita->fecha_cita->format('Y-m-d H:i')
        );
    }

    public function test_reprograma_al_dia_habil_anterior_si_no_hay_disponibilidad(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');
        $otraMascota = $this->crearMascota('Michi');

        // Se ocupa todo el sábado 05/12 de 07:00 a 17:30.
        for (
            $hora = CarbonImmutable::parse('2026-12-05 07:00');
            $hora->lte(CarbonImmutable::parse('2026-12-05 17:30'));
            $hora = $hora->addMinutes(30)
        ) {
            $this->crearCita(
                $otraMascota,
                $veterinario,
                $hora->toDateTimeString()
            );
        }

        $cita = $this->agenda->agendar(
            $this->crearMascota(),
            $veterinario,
            CarbonImmutable::parse('2026-12-05'),
            'Refuerzo'
        );

        // El refuerzo se traslada al viernes.
        $this->assertSame(
            '2026-12-04 07:00',
            $cita->fecha_cita->format('Y-m-d H:i')
        );
    }

    public function test_las_citas_canceladas_no_bloquean_el_horario(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');

        $this->crearCita(
            $this->crearMascota('Michi'),
            $veterinario,
            '2026-12-05 07:00:00',
            'cancelada'
        );

        $cita = $this->agenda->agendar(
            $this->crearMascota(),
            $veterinario,
            CarbonImmutable::parse('2026-12-05'),
            'Refuerzo'
        );

        $this->assertSame(
            '2026-12-05 07:00',
            $cita->fecha_cita->format('Y-m-d H:i')
        );
    }

    public function test_no_crea_citas_para_fechas_pasadas_o_del_dia_actual(): void
    {
        $cita = $this->agenda->agendar(
            $this->crearMascota(),
            $this->crearUsuario('Veterinario'),
            CarbonImmutable::today(),
            'Refuerzo'
        );

        $this->assertNull($cita);
        $this->assertSame(0, Cita::query()->count());
    }

    /* ------------------------------------------------------------------
     | Formularios
     * ------------------------------------------------------------------ */

    public function test_vacuna_del_catalogo_calcula_fecha_y_agenda_refuerzo(): void
    {
        $veterinario = $this->crearUsuario('Veterinario');
        $mascota = $this->crearMascota();

        $vacuna = CatalogoVacuna::query()->create([
            'nombre' => 'Parvovirus (cachorro)',
            'especie' => 'Canino',
            'intervalo_dias' => 21,
            'activo' => true,
        ]);

        $this->actingAs($veterinario)
            ->post(route('vacunaciones.store', $mascota), [
                'catalogo_vacuna_id' => $vacuna->id,
                'fecha_aplicacion' => '2026-11-16',
                'agendar_refuerzo' => '1',
            ])
            ->assertRedirect(route('expedientes.show', $mascota))
            ->assertSessionHas(
                'status',
                'La vacuna se registró correctamente. Se agendó el refuerzo para el lunes 07/12/2026 a las 07:00.'
            );

        $registro = Vacunacion::query()->firstOrFail();

        // Nombre copiado del catálogo.
        $this->assertSame(
            'Parvovirus (cachorro)',
            $registro->nombre_vacuna
        );

        // Fecha de aplicación más 21 días.
        $this->assertSame(
            '2026-12-07',
            $registro->proxima_dosis->toDateString()
        );

        $cita = $registro->citaRefuerzo;

        $this->assertNotNull($cita);

        $this->assertSame(
            'Refuerzo de Parvovirus (cachorro)',
            $cita->motivo
        );

        $this->assertSame(
            $veterinario->id,
            $cita->veterinario_id
        );

        $this->assertSame(
            '2026-12-07 07:00',
            $cita->fecha_cita->format('Y-m-d H:i')
        );
    }

    public function test_no_crea_cita_si_no_se_selecciona_agendar_refuerzo(): void
    {
        $mascota = $this->crearMascota();

        $vacuna = CatalogoVacuna::query()->create([
            'nombre' => 'Antirrábica',
            'intervalo_dias' => 365,
            'activo' => true,
        ]);

        $this->actingAs($this->crearUsuario('Veterinario'))
            ->post(route('vacunaciones.store', $mascota), [
                'catalogo_vacuna_id' => $vacuna->id,
                'fecha_aplicacion' => '2026-11-16',
                'agendar_refuerzo' => '0',
            ])
            ->assertSessionHas(
                'status',
                'La vacuna se registró correctamente.'
            );

        $this->assertSame(
            '2027-11-16',
            Vacunacion::query()->first()->proxima_dosis->toDateString()
        );

        $this->assertSame(0, Cita::query()->count());
    }

    public function test_desparasitacion_utiliza_dosis_sugerida_y_reprograma_domingo_al_sabado(): void
    {
        $mascota = $this->crearMascota();

        $producto = CatalogoDesparasitante::query()->create([
            'nombre' => 'Albendazol (interno)',
            'dosis_sugerida' => '1 tableta por cada 10 kg',
            'intervalo_dias' => 90,
            'activo' => true,
        ]);

        // 16/11/2026 + 90 días = domingo 14/02/2027.
        // La cita se traslada al sábado 13/02/2027.
        $this->actingAs($this->crearUsuario('Veterinario'))
            ->post(route('desparasitaciones.store', $mascota), [
                'catalogo_desparasitante_id' => $producto->id,
                'fecha_aplicacion' => '2026-11-16',
                'agendar_refuerzo' => '1',
            ])
            ->assertSessionHas(
                'status',
                'La desparasitación se registró correctamente. Se agendó la próxima aplicación para el sábado 13/02/2027 a las 07:00.'
            );

        $registro = Desparasitacion::query()->firstOrFail();

        $this->assertSame(
            '1 tableta por cada 10 kg',
            $registro->dosis
        );

        $this->assertSame(
            '2027-02-14',
            $registro->proxima_aplicacion->toDateString()
        );

        $this->assertSame(
            '2027-02-13 07:00',
            $registro->citaRefuerzo->fecha_cita->format('Y-m-d H:i')
        );
    }

    public function test_formulario_muestra_solo_catalogo_activo_para_la_especie_de_la_mascota(): void
    {
        CatalogoVacuna::query()->create([
            'nombre' => 'Antirrábica',
            'intervalo_dias' => 365,
            'activo' => true,
        ]);

        CatalogoVacuna::query()->create([
            'nombre' => 'Séxtuple canina',
            'especie' => 'Canino',
            'intervalo_dias' => 365,
            'activo' => true,
        ]);

        CatalogoVacuna::query()->create([
            'nombre' => 'Triple felina',
            'especie' => 'Felino',
            'intervalo_dias' => 365,
            'activo' => true,
        ]);

        CatalogoVacuna::query()->create([
            'nombre' => 'Vacuna retirada',
            'intervalo_dias' => 365,
            'activo' => false,
        ]);

        $this->actingAs($this->crearUsuario('Veterinario'))
            ->get(route('vacunaciones.create', $this->crearMascota()))
            ->assertOk()
            ->assertViewHas(
                'catalogo',
                fn ($catalogo): bool =>
                    $catalogo->pluck('nombre')->all()
                    === ['Antirrábica', 'Séxtuple canina']
            );
    }

    public function test_rechaza_vacunas_inactivas_del_catalogo(): void
    {
        $vacuna = CatalogoVacuna::query()->create([
            'nombre' => 'Vacuna retirada',
            'intervalo_dias' => 365,
            'activo' => false,
        ]);

        $this->actingAs($this->crearUsuario('Veterinario'))
            ->post(route('vacunaciones.store', $this->crearMascota()), [
                'catalogo_vacuna_id' => $vacuna->id,
                'fecha_aplicacion' => '2026-11-16',
            ])
            ->assertSessionHasErrors([
                'catalogo_vacuna_id' => 'Elige una vacuna válida del catálogo.',
            ]);

        $this->assertSame(0, Vacunacion::query()->count());
    }

    /* ------------------------------------------------------------------
     | Pantalla del catálogo
     * ------------------------------------------------------------------ */

    public function test_administrador_actualiza_intervalo_y_rechaza_nombres_duplicados(): void
    {
        $vacuna = CatalogoVacuna::query()->create([
            'nombre' => 'Antirrábica',
            'intervalo_dias' => 365,
            'activo' => true,
        ]);

        CatalogoVacuna::query()->create([
            'nombre' => 'Leptospirosis',
            'intervalo_dias' => 180,
            'activo' => true,
        ]);

        $this->actingAs($this->crearUsuario('Administrador'));

        $this->put(
            route('catalogos.update', ['vacunas', $vacuna->id]),
            [
                'nombre' => 'Antirrábica',
                'intervalo_dias' => 360,
            ]
        )->assertRedirect(route('catalogos.index', 'vacunas'));

        $this->assertSame(
            360,
            $vacuna->fresh()->intervalo_dias
        );

        $this->put(
            route('catalogos.update', ['vacunas', $vacuna->id]),
            [
                'nombre' => 'Leptospirosis',
                'intervalo_dias' => 360,
            ]
        )->assertSessionHasErrors([
            'nombre' => 'Ya existe un registro con ese nombre en el catálogo.',
        ]);
    }

    public function test_solo_el_administrador_puede_gestionar_el_catalogo(): void
    {
        $vacuna = CatalogoVacuna::query()->create([
            'nombre' => 'Antirrábica',
            'intervalo_dias' => 365,
            'activo' => true,
        ]);

        foreach (['Recepcionista', 'Veterinario'] as $rol) {
            $this->actingAs($this->crearUsuario($rol));

            $this->get(route('catalogos.index', 'vacunas'))
                ->assertForbidden();

            $this->patch(
                route('catalogos.estado', ['vacunas', $vacuna->id])
            )->assertForbidden();
        }

        $this->assertTrue($vacuna->fresh()->activo);
    }

    /* ------------------------------------------------------------------
     | Métodos auxiliares
     * ------------------------------------------------------------------ */

    private function crearUsuario(string $rol): User
    {
        $registroRol = Role::query()->firstOrCreate(
            ['nombre' => $rol],
            ['descripcion' => "Rol {$rol} para pruebas."]
        );

        return User::factory()->create([
            'rol_id' => $registroRol->id,
        ]);
    }

    private function crearMascota(string $nombre = 'Firulais'): Mascota
    {
        $cliente = Cliente::query()->create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
            'direccion' => 'San Miguel',
        ]);

        return Mascota::query()->create([
            'cliente_id' => $cliente->id,
            'nombre' => $nombre,
            'especie' => 'Canino',
            'sexo' => 'macho',
            'esterilizado' => false,
        ]);
    }

    private function crearCita(
        Mascota $mascota,
        User $veterinario,
        string $fecha,
        string $estado = 'pendiente'
    ): Cita {
        return Cita::query()->create([
            'mascota_id' => $mascota->id,
            'veterinario_id' => $veterinario->id,
            'fecha_cita' => $fecha,
            'estado' => $estado,
            'motivo' => 'Control',
        ]);
    }
}
