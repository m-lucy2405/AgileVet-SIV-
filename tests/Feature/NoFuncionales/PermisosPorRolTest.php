<?php

namespace Tests\Feature\NoFuncionales;

use App\Models\Auditoria;
use App\Models\CategoriaProducto;
use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\Mascota;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Matriz de permisos por rol y protección del catálogo sanitario.
 *
 * Recorre todas las pantallas protegidas del sistema con cada uno de los tres
 * roles y comprueba que devuelvan el código esperado: 200 cuando el rol tiene
 * acceso y 403 cuando no. También comprueba que sin sesión toda ruta protegida
 * redirija al inicio de sesión y que el catálogo sanitario, incorporado después
 * de la versión 1.0, solo lo alcance el administrador.
 *
 *
 */
class PermisosPorRolTest extends TestCase
{
    use RefreshDatabase;

    /** Posición de cada rol dentro de la matriz. */
    private const ADMINISTRADOR = 0;

    private const VETERINARIO = 1;

    private const RECEPCIONISTA = 2;

    private Mascota $mascota;

    private Producto $producto;

    private Venta $venta;

    private Auditoria $registro;

    private User $usuarioConsultado;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararDatos();
    }

    /* ------------------------------------------------------------------
     | Matriz por rol
     * ------------------------------------------------------------------ */

    public function test_el_administrador_solo_entra_a_las_pantallas_que_le_corresponden(): void
    {
        $this->verificarMatriz('Administrador', self::ADMINISTRADOR);
    }

    public function test_el_veterinario_solo_entra_a_las_pantallas_que_le_corresponden(): void
    {
        $this->verificarMatriz('Veterinario', self::VETERINARIO);
    }

    public function test_la_recepcionista_solo_entra_a_las_pantallas_que_le_corresponden(): void
    {
        $this->verificarMatriz('Recepcionista', self::RECEPCIONISTA);
    }

    /* ------------------------------------------------------------------
     | Sin sesión
     * ------------------------------------------------------------------ */

    public function test_sin_sesion_toda_ruta_protegida_redirige_al_inicio_de_sesion(): void
    {
        foreach (array_keys($this->matriz()) as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
    }

    /* ------------------------------------------------------------------
     | Catálogo sanitario
     * ------------------------------------------------------------------ */

    /**
     * El catálogo sanitario no existía en la versión 1.0. Desde que se incorporó,
     * la comprobación deja de ser que no haya rutas y pasa a ser que esas rutas
     * queden reservadas al administrador.
     */
    public function test_el_catalogo_sanitario_solo_lo_alcanza_el_administrador(): void
    {
        $rutas = collect(Route::getRoutes())
            ->map(fn ($ruta): string => $ruta->uri())
            ->filter(fn (string $uri): bool => str_contains(mb_strtolower($uri), 'catalogo'))
            ->values();

        $this->assertNotEmpty(
            $rutas,
            'El catálogo sanitario debe tener sus rutas registradas.',
        );

        $pantalla = route('catalogos.index', ['tipo' => 'vacunas']);

        $this->get($pantalla)->assertRedirect(route('login'));
        $this->actingAs($this->createUser('Veterinario'))->get($pantalla)->assertForbidden();
        $this->actingAs($this->createUser('Recepcionista'))->get($pantalla)->assertForbidden();
        $this->actingAs($this->createUser('Administrador'))->get($pantalla)->assertOk();
    }

    /* ------------------------------------------------------------------
     | Matriz
     * ------------------------------------------------------------------ */

    /**
     * Pantallas protegidas y el código esperado para cada rol, en el orden
     * Administrador · Veterinario · Recepcionista.
     *
     * @return array<string, array{int, int, int}>
     */
    private function matriz(): array
    {
        $mascota = $this->mascota->id;
        $producto = $this->producto->id;

        return [
            // Abiertas para cualquier usuario con sesión
            '/dashboard' => [200, 200, 200],
            '/clientes' => [200, 200, 200],
            '/citas' => [200, 200, 200],
            '/expedientes' => [200, 200, 200],
            '/inventario' => [200, 200, 200],
            '/reportes' => [200, 200, 200],

            // Solo Administrador (middleware role:Administrador)
            '/usuarios' => [200, 403, 403],
            '/usuarios/create' => [200, 403, 403],
            "/usuarios/{$this->usuarioConsultado->id}/edit" => [200, 403, 403],
            '/auditoria' => [200, 403, 403],
            "/auditoria/{$this->registro->id}" => [200, 403, 403],
            '/inventario/productos/crear' => [200, 403, 403],
            "/inventario/productos/{$producto}/editar" => [200, 403, 403],
            "/inventario/productos/{$producto}/movimientos/crear" => [200, 403, 403],

            // Administrador y Recepcionista (middleware role:Administrador,Recepcionista)
            '/ventas' => [200, 403, 200],
            '/ventas/crear' => [200, 403, 200],
            "/ventas/{$this->venta->id}/comprobante" => [200, 403, 200],

            // Solo Veterinario (lo verifica el trait RequiereVeterinario)
            "/expedientes/{$mascota}/editar" => [403, 200, 403],
            "/expedientes/{$mascota}/consultas/crear" => [403, 200, 403],
            "/expedientes/{$mascota}/vacunas/crear" => [403, 200, 403],
            "/expedientes/{$mascota}/desparasitaciones/crear" => [403, 200, 403],

            // Reportes (lo verifica ReporteController)
            '/reportes/citas' => [200, 200, 403],
            '/reportes/consultas' => [200, 200, 403],
            '/reportes/diagnosticos' => [200, 200, 403],
            '/reportes/dosis' => [200, 200, 200],
            '/reportes/ventas' => [200, 403, 403],
            '/reportes/inventario' => [200, 403, 403],
        ];
    }

    /**
     * Pide cada ruta de la matriz con el rol indicado y compara el código obtenido
     * contra el esperado.
     *
     * @param  string  $rol  Nombre del rol con el que se inicia la sesión.
     * @param  int  $columna  Columna de la matriz que le corresponde a ese rol.
     */
    private function verificarMatriz(string $rol, int $columna): void
    {
        $usuario = $this->createUser($rol);

        foreach ($this->matriz() as $ruta => $esperados) {
            $obtenido = $this->actingAs($usuario)->get($ruta)->getStatusCode();

            $this->assertSame(
                $esperados[$columna],
                $obtenido,
                "La ruta {$ruta} devolvió {$obtenido} para el rol {$rol}.",
            );
        }
    }

    /* ------------------------------------------------------------------
     | Ayudantes
     * ------------------------------------------------------------------ */

    /**
     * Crea un usuario activo con el rol indicado.
     */
    private function createUser(string $rol): User
    {
        $role = Role::query()->firstOrCreate(
            ['nombre' => $rol],
            ['descripcion' => "Rol {$rol} para pruebas."],
        );

        return User::factory()->create(['rol_id' => $role->id]);
    }

    /**
     * Registra los datos mínimos que necesitan las rutas con identificador:
     * una mascota con expediente, un producto con lote, una venta y un registro
     * de auditoría.
     */
    private function prepararDatos(): void
    {
        $this->usuarioConsultado = $this->createUser('Recepcionista');

        $cliente = Cliente::query()->create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
            'direccion' => 'San Miguel',
        ]);

        $this->mascota = Mascota::query()->create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Mascota de prueba',
            'especie' => 'Canino',
            'sexo' => 'macho',
            'esterilizado' => false,
        ]);

        $this->mascota->expediente()->create(['fecha_apertura' => now()]);

        $categoria = CategoriaProducto::query()->firstOrCreate(['nombre' => 'Medicamentos']);

        $this->producto = Producto::query()->create([
            'categoria_id' => $categoria->id,
            'codigo' => 'MED-001',
            'nombre' => 'Producto de prueba',
            'unidad' => 'caja',
            'precio_compra' => 8,
            'precio_venta' => 12,
            'stock' => 10,
            'stock_minimo' => 5,
            'activo' => true,
        ]);

        $lote = $this->producto->lotes()->create([
            'codigo_lote' => 'L-001',
            'fecha_caducidad' => now()->addMonths(6)->toDateString(),
            'cantidad_disponible' => $this->producto->stock,
            'costo_compra' => $this->producto->precio_compra,
        ]);

        $this->venta = Venta::query()->create([
            'folio' => 'V-001',
            'usuario_id' => $this->usuarioConsultado->id,
            'metodo_pago' => 'efectivo',
            'fecha_venta' => now(),
            'total' => 24,
        ]);

        DetalleVenta::query()->create([
            'venta_id' => $this->venta->id,
            'producto_id' => $this->producto->id,
            'lote_producto_id' => $lote->id,
            'codigo_producto' => $this->producto->codigo,
            'nombre_producto' => $this->producto->nombre,
            'codigo_lote' => $lote->codigo_lote,
            'cantidad' => 2,
            'precio_unitario' => 12,
            'subtotal' => 24,
        ]);

        $this->registro = Auditoria::query()->create([
            'usuario_id' => $this->usuarioConsultado->id,
            'accion' => Auditoria::INICIO_SESION,
            'tabla_afectada' => 'users',
            'registro_id' => $this->usuarioConsultado->id,
            'fecha_accion' => now(),
        ]);
    }
}
