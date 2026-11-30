<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\CategoriaProducto;
use App\Models\Cliente;
use App\Models\LoteProducto;
use App\Models\Mascota;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use App\Models\Venta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pruebas de auditoría extendida para clientes,
 * mascotas, ventas y lotes de productos.
 *
 * Caso de prueba: CP-U-10
 * Historia de usuario: US-SIV-10
 * @author Diego José Morataya Chávez
 */
class AuditoriaExtendidaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(
            CarbonImmutable::parse('2026-11-16 10:00:00')
        );
    }

    /**
     * Comprueba el registro de creación y modificación
     * de un cliente.
     */
    public function test_registra_creacion_y_modificacion_de_cliente(): void
    {
        $administrador = $this->crearUsuario('Administrador');

        $this->actingAs($administrador);

        $cliente = Cliente::query()->create([
            'nombre' => 'Carlos Pruebas',
            'telefono' => '7000-0001',
            'direccion' => 'San Salvador',
            'email' => 'cliente@example.com',
        ]);

        $cliente->update([
            'nombre' => 'Carlos Pruebas',
            'telefono' => '7000-0002',
        ]);

        $this->verificarAuditoria(
            'clientes',
            $cliente->id,
            $administrador,
            'telefono',
            '7000-0001',
            '7000-0002'
        );
    }

    /**
     * Comprueba el registro de creación y modificación
     * de una mascota.
     */
    public function test_registra_creacion_y_modificacion_de_mascota(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $cliente = $this->crearCliente();

        $this->actingAs($administrador);

        $mascota = Mascota::query()->create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Firulais',
            'especie' => 'Canino',
            'sexo' => 'macho',
            'esterilizado' => false,
        ]);

        $mascota->update([
            'nombre' => 'Max',
            'especie' => 'Canino',
        ]);

        $this->verificarAuditoria(
            'mascotas',
            $mascota->id,
            $administrador,
            'nombre',
            'Firulais',
            'Max'
        );
    }

    /**
     * Comprueba el registro de creación y modificación
     * de una venta.
     */
    public function test_registra_creacion_y_modificacion_de_venta(): void
    {
        $administrador = $this->crearUsuario('Administrador');

        $this->actingAs($administrador);

        $venta = Venta::query()->create([
            'folio' => 'SIV-20261116-'.(string) Str::ulid(),
            'usuario_id' => $administrador->id,
            'metodo_pago' => Venta::EFECTIVO,
            'fecha_venta' => now(),
            'total' => '25.00',
        ]);

        $venta->update([
            'metodo_pago' => Venta::TARJETA,
            'total' => '25.00',
        ]);

        $this->verificarAuditoria(
            'ventas',
            $venta->id,
            $administrador,
            'metodo_pago',
            Venta::EFECTIVO,
            Venta::TARJETA
        );
    }

    /**
     * Comprueba el registro de creación y modificación
     * de un lote de producto.
     */
    public function test_registra_creacion_y_modificacion_de_lote(): void
    {
        $administrador = $this->crearUsuario('Administrador');
        $producto = $this->crearProducto();

        $this->actingAs($administrador);

        $lote = LoteProducto::query()->create([
            'producto_id' => $producto->id,
            'codigo_lote' => 'L-001',
            'fecha_caducidad' => '2027-06-01',
            'cantidad_disponible' => 10,
            'costo_compra' => '4.50',
        ]);

        $lote->update([
            'codigo_lote' => 'L-001',
            'cantidad_disponible' => 7,
        ]);

        $this->verificarAuditoria(
            'lotes_producto',
            $lote->id,
            $administrador,
            'cantidad_disponible',
            10,
            7
        );
    }

    /* ------------------------------------------------------------------
     | Métodos auxiliares
     * ------------------------------------------------------------------ */

    /**
     * Verifica los registros de creación y modificación
     * de un modelo en la tabla de auditoría.
     */
    private function verificarAuditoria(
        string $tabla,
        int $registroId,
        User $usuario,
        string $campo,
        mixed $valorAnterior,
        mixed $valorNuevo
    ): void {
        $registros = Auditoria::query()
            ->where('tabla_afectada', $tabla)
            ->where('registro_id', $registroId)
            ->orderBy('id')
            ->get();

        // Debe existir un registro por cada operación.
        $this->assertCount(
            2,
            $registros,
            "Deben existir dos registros de auditoría para la tabla {$tabla}."
        );

        $creacion = $registros[0];
        $modificacion = $registros[1];

        // Verificar la auditoría de creación.
        $this->assertSame(
            Auditoria::CREAR,
            $creacion->accion
        );

        $this->assertSame(
            $usuario->id,
            $creacion->usuario_id
        );

        $this->assertSame(
            $tabla,
            $creacion->tabla_afectada
        );

        $this->assertSame(
            $registroId,
            $creacion->registro_id
        );

        $this->assertNull(
            $creacion->valores_anteriores
        );

        $this->assertSame(
            $valorAnterior,
            $creacion->valores_nuevos[$campo]
        );

        // Verificar la auditoría de modificación.
        $this->assertSame(
            Auditoria::MODIFICAR,
            $modificacion->accion
        );

        $this->assertSame(
            $usuario->id,
            $modificacion->usuario_id
        );

        $this->assertSame(
            $tabla,
            $modificacion->tabla_afectada
        );

        $this->assertSame(
            $registroId,
            $modificacion->registro_id
        );

        // Solo debe aparecer el campo que cambió.
        $this->assertSame(
            [$campo => $valorAnterior],
            $modificacion->valores_anteriores
        );

        $this->assertSame(
            [$campo => $valorNuevo],
            $modificacion->valores_nuevos
        );
    }

    /**
     * Crea un usuario con el rol indicado.
     */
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

    /**
     * Crea un cliente para utilizarlo
     * como propietario de una mascota.
     */
    private function crearCliente(): Cliente
    {
        return Cliente::query()->create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
            'direccion' => 'San Salvador',
            'email' => 'cliente@example.com',
        ]);
    }

    /**
     * Crea un producto para realizar
     * las pruebas de auditoría de lotes.
     */
    private function crearProducto(): Producto
    {
        $categoria = CategoriaProducto::query()->firstOrCreate([
            'nombre' => 'Medicamentos',
        ]);

        return Producto::query()->create([
            'categoria_id' => $categoria->id,
            'codigo' => 'MED-001',
            'nombre' => 'Amoxicilina 250 mg',
            'unidad' => 'caja',
            'precio_compra' => '4.50',
            'precio_venta' => '7.25',
            'stock' => 10,
            'stock_minimo' => 2,
            'activo' => true,
        ]);
    }
}
