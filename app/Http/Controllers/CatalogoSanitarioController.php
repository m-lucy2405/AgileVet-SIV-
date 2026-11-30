<?php

namespace App\Http\Controllers;

use App\Models\CatalogoDesparasitante;
use App\Models\CatalogoVacuna;
use App\Models\Mascota;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Catálogo de vacunas y desparasitantes que usan los formularios clínicos.
 * Solo el administrador puede verlo y editarlo (lo controlan las rutas).
 *
 * @author Equipo de desarrollo AgileVet-SIV
 */
class CatalogoSanitarioController extends Controller
{
    /**
     * Configuración de cada pestaña del catálogo.
     *
     * @var array<string, array{modelo: class-string<Model>, tabla: string, titulo: string, singular: string, con_dosis: bool}>
     */
    private const TIPOS = [
        'vacunas' => [
            'modelo' => CatalogoVacuna::class,
            'tabla' => 'catalogo_vacunas',
            'titulo' => 'Vacunas',
            'singular' => 'La vacuna',
            'con_dosis' => false,
        ],
        'desparasitantes' => [
            'modelo' => CatalogoDesparasitante::class,
            'tabla' => 'catalogo_desparasitantes',
            'titulo' => 'Desparasitantes',
            'singular' => 'El desparasitante',
            'con_dosis' => true,
        ],
    ];

    /**
     * Lista el catálogo de la pestaña elegida.
     */
    public function index(string $tipo): View
    {
        $config = self::TIPOS[$tipo];

        return view('catalogos.index', [
            'tipo' => $tipo,
            'tipos' => self::TIPOS,
            'config' => $config,
            'registros' => $config['modelo']::query()->orderByDesc('activo')->orderBy('nombre')->get(),
            'especies' => $this->especies(),
        ]);
    }

    /**
     * Agrega una vacuna o un desparasitante.
     */
    public function store(Request $request, string $tipo): RedirectResponse
    {
        $config = self::TIPOS[$tipo];
        $registro = $config['modelo']::query()->create([
            ...$this->validar($request, $config),
            'activo' => true,
        ]);

        return redirect()
            ->route('catalogos.index', $tipo)
            ->with('status', "{$config['singular']} «{$registro->nombre}» se agregó al catálogo.");
    }

    /**
     * Actualiza una vacuna o un desparasitante.
     */
    public function update(Request $request, string $tipo, int $id): RedirectResponse
    {
        $config = self::TIPOS[$tipo];
        $registro = $config['modelo']::query()->findOrFail($id);
        $registro->update($this->validar($request, $config, $registro->id));

        return redirect()
            ->route('catalogos.index', $tipo)
            ->with('status', "{$config['singular']} «{$registro->nombre}» se actualizó.");
    }

    /**
     * Activa o desactiva (no se borran, para conservar el historial clínico).
     */
    public function cambiarEstado(string $tipo, int $id): RedirectResponse
    {
        $config = self::TIPOS[$tipo];
        $registro = $config['modelo']::query()->findOrFail($id);
        $registro->update(['activo' => ! $registro->activo]);

        return redirect()
            ->route('catalogos.index', $tipo)
            ->with('status', "{$config['singular']} «{$registro->nombre}» se ".($registro->activo ? 'activó.' : 'desactivó.'));
    }

    /**
     * Reglas comunes de agregar y editar.
     */
    private function validar(Request $request, array $config, ?int $ignorarId = null): array
    {
        $reglas = [
            'nombre' => ['required', 'string', 'max:150', Rule::unique($config['tabla'], 'nombre')->ignore($ignorarId)],
            'especie' => ['nullable', 'string', 'max:50'],
            'intervalo_dias' => ['required', 'integer', 'min:1', 'max:3650'],
        ];

        if ($config['con_dosis']) {
            $reglas['dosis_sugerida'] = ['nullable', 'string', 'max:100'];
        }

        return $request->validate($reglas, [
            'nombre.required' => 'Escribe el nombre.',
            'nombre.unique' => 'Ya existe un registro con ese nombre en el catálogo.',
            'intervalo_dias.required' => 'Escribe cada cuántos días se repite.',
            'intervalo_dias.min' => 'El intervalo debe ser de al menos 1 día.',
            'intervalo_dias.max' => 'El intervalo no puede ser mayor a 3650 días (10 años).',
        ]);
    }

    /**
     * Especies para elegir: las de las mascotas registradas, más Canino y Felino.
     *
     * @return array<int, string>
     */
    private function especies(): array
    {
        return Mascota::query()
            ->distinct()
            ->pluck('especie')
            ->merge(['Canino', 'Felino'])
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }
}
