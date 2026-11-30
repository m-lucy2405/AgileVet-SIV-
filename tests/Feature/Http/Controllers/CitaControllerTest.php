<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Mascota;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitaControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Rechaza una reserva que se cruza con otra cita del mismo veterinario.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_citas_superpuestas_para_el_mismo_veterinario(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $datos = $this->datosCita($veterinario, $mascota, '2026-10-22T10:00');

        $this->actingAs($veterinario)
            ->post(route('citas.store'), $datos)
            ->assertRedirect(route('citas.index'));

        $respuesta = $this->post(route('citas.store'), $datos);

        $respuesta->assertSessionHasErrors([
            'fecha_cita' => 'El veterinario ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseCount('citas', 1);
    }

    /**
     * Rechaza una cita que comienza antes del fin de una cita existente.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_superposicion_cuando_la_cita_existente_comienza_primero(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $this->crearCita($veterinario, $mascota, '2026-10-22 09:45:00');

        $respuesta = $this->actingAs($veterinario)
            ->post(
                route('citas.store'),
                $this->datosCita(
                    $veterinario,
                    $mascota,
                    '2026-10-22T10:00',
                ),
            );

        $respuesta->assertSessionHasErrors([
            'fecha_cita' => 'El veterinario ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseCount('citas', 1);
    }

    /**
     * Rechaza una cita que comienza dentro del intervalo de una cita existente.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_superposicion_cuando_la_nueva_cita_comienza_primero(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $this->crearCita($veterinario, $mascota, '2026-10-22 10:15:00');

        $respuesta = $this->actingAs($veterinario)
            ->post(
                route('citas.store'),
                $this->datosCita(
                    $veterinario,
                    $mascota,
                    '2026-10-22T10:00',
                ),
            );

        $respuesta->assertSessionHasErrors([
            'fecha_cita' => 'El veterinario ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseCount('citas', 1);
    }

    /**
     * Permite reservar la misma hora para veterinarios diferentes con mascotas diferentes.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_permite_citas_simultaneas_con_diferentes_veterinarios(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $primerVeterinario = $this->crearVeterinario();
        $segundoVeterinario = $this->crearVeterinario();
        $primeraMascota = $this->crearMascota();
        $segundaMascota = $this->crearMascota('Michi');

        $this->actingAs($primerVeterinario)
            ->post(
                route('citas.store'),
                $this->datosCita($primerVeterinario, $primeraMascota, '2026-10-22T10:00'),
            )
            ->assertRedirect(route('citas.index'));

        $respuesta = $this->post(
            route('citas.store'),
            $this->datosCita($segundoVeterinario, $segundaMascota, '2026-10-22T10:00'),
        );

        $respuesta->assertRedirect(route('citas.index'));
        $this->assertDatabaseCount('citas', 2);
    }

    /**
     * Rechaza que la misma mascota tenga dos citas a la misma hora con veterinarios distintos.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_citas_simultaneas_para_la_misma_mascota(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $primerVeterinario = $this->crearVeterinario();
        $segundoVeterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $this->crearCita($primerVeterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($segundoVeterinario)
            ->post(
                route('citas.store'),
                $this->datosCita($segundoVeterinario, $mascota, '2026-10-22T10:00'),
            );

        $respuesta->assertSessionHasErrors([
            'mascota_id' => 'La mascota ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseCount('citas', 1);
    }

    /**
     * Permite reservar turnos contiguos de 30 minutos para el mismo veterinario.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_permite_citas_consecutivas_de_treinta_minutos(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $datos = $this->datosCita($veterinario, $mascota, '2026-10-22T10:00');

        $this->actingAs($veterinario)
            ->post(route('citas.store'), $datos)
            ->assertRedirect(route('citas.index'));

        $datos['fecha_cita'] = '2026-10-22T10:30';
        $respuesta = $this->post(route('citas.store'), $datos);

        $respuesta->assertRedirect(route('citas.index'));
        $this->assertDatabaseCount('citas', 2);
    }

    /**
     * Actualiza los datos de una cita cuando el nuevo horario está disponible.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_actualiza_cita_cuando_el_nuevo_horario_esta_disponible(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');
        $datos = $this->datosCita(
            $veterinario,
            $mascota,
            '2026-10-22T11:00',
        );
        $datos['motivo'] = 'Consulta de seguimiento';

        $respuesta = $this->actingAs($veterinario)
            ->put(route('citas.update', $cita), $datos);

        $respuesta->assertRedirect(route('citas.index'));
        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'fecha_cita' => '2026-10-22 11:00:00',
            'motivo' => 'Consulta de seguimiento',
        ]);
    }

    /**
     * Rechaza la actualización si el nuevo horario se cruza con otra cita.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_actualizacion_con_conflicto_y_conserva_datos(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');
        $this->crearCita($veterinario, $mascota, '2026-10-22 10:30:00');
        $datos = $this->datosCita(
            $veterinario,
            $mascota,
            '2026-10-22T10:30',
        );

        $respuesta = $this->actingAs($veterinario)
            ->put(route('citas.update', $cita), $datos);

        $respuesta->assertSessionHasErrors([
            'fecha_cita' => 'El veterinario ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'fecha_cita' => '2026-10-22 10:00:00',
        ]);
    }

    /**
     * Rechaza mover una cita de una mascota encima de otra cita suya con otro veterinario.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_reprogramar_mascota_en_horario_de_otra_cita_suya(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $primerVeterinario = $this->crearVeterinario();
        $segundoVeterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $this->crearCita($primerVeterinario, $mascota, '2026-10-22 10:00:00');
        $cita = $this->crearCita($segundoVeterinario, $mascota, '2026-10-22 11:00:00');

        $respuesta = $this->actingAs($segundoVeterinario)
            ->put(
                route('citas.update', $cita),
                $this->datosCita($segundoVeterinario, $mascota, '2026-10-22T10:00'),
            );

        $respuesta->assertSessionHasErrors([
            'mascota_id' => 'La mascota ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'fecha_cita' => '2026-10-22 11:00:00',
        ]);
    }

    /**
     * Cancela sin eliminar la cita y permite reservar nuevamente su horario.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_cancela_cita_y_libera_su_horario(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $this->actingAs($veterinario)
            ->delete(route('citas.destroy', $cita))
            ->assertRedirect(route('citas.index'));

        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'estado' => 'cancelada',
        ]);

        $respuesta = $this->post(
            route('citas.store'),
            $this->datosCita($veterinario, $mascota, '2026-10-22T10:00'),
        );

        $respuesta->assertRedirect(route('citas.index'));
        $this->assertDatabaseCount('citas', 2);
    }

    /**
     * Permite cancelar una cita aunque el veterinario asignado esté desactivado.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_permite_cancelar_cita_de_veterinario_inactivo(): void
    {
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');
        $veterinario->update(['estado' => false]);

        $respuesta = $this->actingAs($veterinario)
            ->delete(route('citas.destroy', $cita));

        $respuesta->assertRedirect(route('citas.index'));
        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'estado' => 'cancelada',
        ]);
    }

    /**
     * Cambia el estado de una cita a uno de los estados dinámicos permitidos.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_actualiza_estado_de_la_cita(): void
    {
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->patch(route('citas.estado', $cita), ['estado' => 'no_asistio']);

        $respuesta->assertRedirect(route('citas.index'));
        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'estado' => 'no_asistio',
        ]);
    }

    /**
     * No permite reactivar una cita cancelada sobre un horario ya reservado.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_reactivar_cita_si_el_horario_esta_ocupado(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $citaCancelada = $this->crearCita(
            $veterinario,
            $mascota,
            '2026-10-22 10:00:00',
            'cancelada',
        );
        $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->patch(
                route('citas.estado', $citaCancelada),
                ['estado' => 'pendiente'],
            );

        $respuesta->assertSessionHasErrors([
            'fecha_cita' => 'El veterinario ya tiene una cita en ese horario.',
        ]);
        $this->assertDatabaseHas('citas', [
            'id' => $citaCancelada->id,
            'estado' => 'cancelada',
        ]);
    }

    /**
     * Rechaza estados que no pertenecen al catálogo del ciclo de vida de la cita.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_estado_desconocido(): void
    {
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->patch(route('citas.estado', $cita), ['estado' => 'desconocida']);

        $respuesta->assertSessionHasErrors('estado');
        $this->assertDatabaseHas('citas', [
            'id' => $cita->id,
            'estado' => 'pendiente',
        ]);
    }

    /**
     * Rechaza una cita fuera del horario de atención configurado.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_citas_fuera_del_horario_laboral(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();

        $respuesta = $this->actingAs($veterinario)
            ->post(
                route('citas.store'),
                $this->datosCita(
                    $veterinario,
                    $mascota,
                    '2026-10-22T18:00',
                ),
            );

        $respuesta->assertSessionHasErrors([
            'fecha_cita' => 'La cita debe ser futura, de lunes a sábado, entre las 07:00 y las 17:30, en bloques de 30 minutos.',
        ]);
        $this->assertDatabaseCount('citas', 0);
    }

    /**
     * Devuelve eventos del calendario con campos y fechas ISO 8601.
     *
     * Las fechas esperadas se calculan con la zona horaria de la aplicación,
     * para que la prueba no dependa de que esté configurada en UTC.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_devuelve_eventos_del_calendario_en_formato_json_de_fullcalendar(): void
    {
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->getJson(route('citas.calendario.eventos'));

        $respuesta->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $cita->id)
            ->assertJsonPath('0.title', 'Luna - Consulta de prueba')
            ->assertJsonPath('0.start', CarbonImmutable::parse('2026-10-22 10:00:00')->toIso8601String())
            ->assertJsonPath('0.end', CarbonImmutable::parse('2026-10-22 10:30:00')->toIso8601String())
            ->assertJsonPath('0.status', 'pendiente');
    }

    /**
     * Devuelve únicamente recordatorios pendientes del día consultado.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_filtra_recordatorios_por_fecha_y_estado_pendiente(): void
    {
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $cita = $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');
        $this->crearCita(
            $veterinario,
            $mascota,
            '2026-10-22 11:00:00',
            'cancelada',
        );
        $this->crearCita($veterinario, $mascota, '2026-10-23 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->getJson(route('citas.recordatorios.datos', ['fecha' => '2026-10-22']));

        $respuesta->assertOk()
            ->assertJsonPath('fecha', '2026-10-22')
            ->assertJsonCount(1, 'recordatorios')
            ->assertJsonPath('recordatorios.0.id', $cita->id)
            ->assertJsonPath('recordatorios.0.fecha_hora', '2026-10-22 10:00:00')
            ->assertJsonPath('recordatorios.0.hora', '10:00')
            ->assertJsonPath('recordatorios.0.cliente', 'Cliente de prueba')
            ->assertJsonPath('recordatorios.0.telefono', '70000000');
    }

    /**
     * Usa el día siguiente como fecha predeterminada para los recordatorios.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_utiliza_el_dia_siguiente_para_recordatorios_por_defecto(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 06:00:00'));
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $this->crearCita($veterinario, $mascota, '2026-10-21 10:00:00');
        $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->getJson(route('citas.recordatorios.datos'));

        $respuesta->assertOk()
            ->assertJsonPath('fecha', '2026-10-21')
            ->assertJsonCount(1, 'recordatorios');
    }

    /**
     * Rechaza fechas de recordatorios con un formato distinto a Y-m-d.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_rechaza_formato_de_fecha_invalido_en_recordatorios(): void
    {
        $veterinario = $this->crearVeterinario();

        $respuesta = $this->actingAs($veterinario)
            ->getJson(route('citas.recordatorios.datos', ['fecha' => '22-10-2026']));

        $respuesta->assertUnprocessable()
            ->assertJsonValidationErrors('fecha');
    }

    /**
     * Requiere autenticación para consultar los endpoints JSON de citas.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_requiere_autenticacion_para_consultar_citas_en_json(): void
    {
        $this->getJson(route('citas.calendario.eventos'))->assertUnauthorized();
        $this->getJson(route('citas.recordatorios.datos'))->assertUnauthorized();
    }

    /**
     * Renderiza la página con las citas pendientes de la fecha seleccionada.
     *
     * @return void No retorna un valor.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    public function test_muestra_citas_pendientes_de_la_fecha_seleccionada(): void
    {
        $veterinario = $this->crearVeterinario();
        $mascota = $this->crearMascota();
        $this->crearCita($veterinario, $mascota, '2026-10-22 10:00:00');

        $respuesta = $this->actingAs($veterinario)
            ->get(route('citas.recordatorios', ['fecha' => '2026-10-22']));

        $respuesta->assertOk()
            ->assertSee('Luna')
            ->assertSee('Cliente de prueba')
            ->assertSee('70000000');
    }

    /**
     * Crea un usuario activo con el rol de veterinario para la prueba actual.
     *
     * @return User Veterinario autenticable persistido en la base de pruebas.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    private function crearVeterinario(): User
    {
        $rol = Role::query()->firstOrCreate(
            ['nombre' => 'Veterinario'],
            ['descripcion' => 'Usuario veterinario para pruebas.'],
        );

        return User::factory()->create(['rol_id' => $rol->id]);
    }

    /**
     * Crea una mascota con su cliente propietario para la prueba actual.
     *
     * @param  string  $nombre  Nombre de la mascota; permite crear varias en una misma prueba.
     * @return Mascota Mascota persistida en la base de pruebas.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    private function crearMascota(string $nombre = 'Luna'): Mascota
    {
        $cliente = Cliente::query()->create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
            'direccion' => 'San Salvador',
            'email' => 'cliente@example.com',
        ]);

        return Mascota::query()->create([
            'cliente_id' => $cliente->id,
            'nombre' => $nombre,
            'especie' => 'Canino',
            'sexo' => 'Hembra',
            'esterilizado' => false,
        ]);
    }

    /**
     * Crea una cita existente para preparar escenarios de actualización o cancelación.
     *
     * @param  User  $veterinario  Veterinario asignado a la cita.
     * @param  Mascota  $mascota  Mascota atendida en la cita.
     * @param  string  $fechaHora  Fecha y hora persistidas en formato SQL.
     * @param  string  $estado  Estado inicial de la cita.
     * @return Cita Cita persistida en la base de pruebas.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    private function crearCita(
        User $veterinario,
        Mascota $mascota,
        string $fechaHora,
        string $estado = 'pendiente',
    ): Cita {
        return Cita::query()->create([
            'mascota_id' => $mascota->id,
            'veterinario_id' => $veterinario->id,
            'fecha_cita' => $fechaHora,
            'estado' => $estado,
            'motivo' => 'Consulta de prueba',
        ]);
    }

    /**
     * Prepara los datos comunes de una solicitud de creación o actualización.
     *
     * @param  User  $veterinario  Veterinario seleccionado para la cita.
     * @param  Mascota  $mascota  Mascota seleccionada para la cita.
     * @param  string  $fechaHora  Fecha y hora en formato de datetime-local.
     * @return array<string, int|string> Datos de cita aceptados por el controlador.
     *
     * @author Equipo de desarrollo AgileVet-SIV
     */
    private function datosCita(
        User $veterinario,
        Mascota $mascota,
        string $fechaHora,
    ): array {
        return [
            'mascota_id' => $mascota->id,
            'veterinario_id' => $veterinario->id,
            'fecha_cita' => $fechaHora,
            'motivo' => 'Consulta general',
            'observaciones' => '',
        ];
    }
}