<?php

namespace Tests\Feature\NoFuncionales;

use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Mascota;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Agendamiento de dos citas en el mismo horario.
 *
 * Comprueba que la agenda no acepte dos citas a la misma hora para el mismo
 * veterinario ni para la misma mascota, que el horario siga disponible para
 * cualquier otra combinación y que una cita cancelada lo vuelva a liberar.
 */
class ConcurrenciaDeCitasTest extends TestCase
{
    use RefreshDatabase;

    private User $recepcionista;

    private User $veterinario;

    private User $otroVeterinario;

    private Mascota $mascota;

    private Mascota $otraMascota;

    private CarbonImmutable $horario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recepcionista = $this->crearUsuario('Recepcionista');
        $this->veterinario = $this->crearUsuario('Veterinario');
        $this->otroVeterinario = $this->crearUsuario('Veterinario');

        $cliente = Cliente::query()->create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
            'direccion' => 'San Miguel',
        ]);

        $this->mascota = $this->crearMascota($cliente->id, 'Mascota de prueba');
        $this->otraMascota = $this->crearMascota($cliente->id, 'Segunda mascota');

        // Lunes de la próxima semana a las 09:00: día hábil, dentro del horario
        // de atención y en bloque de 30 minutos.
        $this->horario = CarbonImmutable::now()->addWeek()->startOfWeek()->setTime(9, 0);
    }

    public function test_el_mismo_veterinario_no_acepta_dos_citas_en_el_mismo_horario(): void
    {
        $this->agendar($this->mascota, $this->veterinario, $this->horario)
            ->assertSessionHasNoErrors();

        $this->agendar($this->otraMascota, $this->veterinario, $this->horario)
            ->assertSessionHasErrors([
                'fecha_cita' => 'El veterinario ya tiene una cita en ese horario.',
            ]);

        $this->assertSame(1, Cita::query()->count());
    }

    public function test_la_misma_mascota_no_acepta_dos_citas_en_el_mismo_horario(): void
    {
        $this->agendar($this->mascota, $this->veterinario, $this->horario)
            ->assertSessionHasNoErrors();

        $this->agendar($this->mascota, $this->otroVeterinario, $this->horario)
            ->assertSessionHasErrors([
                'mascota_id' => 'La mascota ya tiene una cita en ese horario.',
            ]);

        $this->assertSame(1, Cita::query()->count());
    }

    public function test_el_mismo_veterinario_si_atiende_en_otro_horario(): void
    {
        $this->agendar($this->mascota, $this->veterinario, $this->horario)
            ->assertSessionHasNoErrors();

        $this->agendar($this->otraMascota, $this->veterinario, $this->horario->addHour())
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Cita::query()->count());
    }

    public function test_una_cita_cancelada_deja_el_horario_libre(): void
    {
        $this->agendar($this->mascota, $this->veterinario, $this->horario)
            ->assertSessionHasNoErrors();

        Cita::query()->firstOrFail()->update(['estado' => 'cancelada']);

        $this->agendar($this->otraMascota, $this->veterinario, $this->horario)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Cita::query()->where('estado', 'pendiente')->count());
    }

    /* ------------------------------------------------------------------
     | Apoyo
     * ------------------------------------------------------------------ */

    /**
     * Envía una solicitud de nueva cita con la sesión de la recepcionista.
     */
    private function agendar(
        Mascota $mascota,
        User $veterinario,
        CarbonImmutable $horario,
    ): TestResponse {
        return $this->actingAs($this->recepcionista)->post(route('citas.store'), [
            'mascota_id' => $mascota->id,
            'veterinario_id' => $veterinario->id,
            'fecha_cita' => $horario->format('Y-m-d\TH:i'),
            'motivo' => 'Consulta general',
        ]);
    }

    private function crearUsuario(string $rol): User
    {
        $role = Role::query()->firstOrCreate(
            ['nombre' => $rol],
            ['descripcion' => "Rol {$rol} para pruebas."],
        );

        return User::factory()->create(['rol_id' => $role->id]);
    }

    private function crearMascota(int $clienteId, string $nombre): Mascota
    {
        return Mascota::query()->create([
            'cliente_id' => $clienteId,
            'nombre' => $nombre,
            'especie' => 'Canino',
            'sexo' => 'macho',
            'esterilizado' => false,
        ]);
    }
}
