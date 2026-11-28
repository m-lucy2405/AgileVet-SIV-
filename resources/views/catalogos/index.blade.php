@extends('layouts.app')

@section('titulo', 'Catálogo sanitario')

@section('contenido')
    <p class="mb-4 text-sm text-gray-600">
        Vacunas y desparasitantes que aparecen en los formularios del expediente.
        El intervalo calcula la próxima fecha y la cita de refuerzo.
    </p>

    {{-- Pestañas --}}
    <div class="mb-6 flex gap-2 border-b border-gray-200">
        @foreach ($tipos as $clave => $opcion)
            <a href="{{ route('catalogos.index', $clave) }}"
                class="-mb-px border-b-2 px-4 py-2 text-sm font-medium transition {{ $clave === $tipo ? 'border-primario-500 text-primario-300' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
                {{ $opcion['titulo'] }}
            </a>
        @endforeach
    </div>

    @if (session('status'))
        <div role="status" class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-lg border border-red-500/30 bg-red-50 px-4 py-3 text-sm text-red-600">
            <p class="font-semibold">No se pudo guardar:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Agregar --}}
    <form method="POST" action="{{ route('catalogos.store', $tipo) }}"
        class="mb-6 grid gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:grid-cols-2 {{ $config['con_dosis'] ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
        @csrf
        <div class="lg:col-span-2">
            <label for="nuevo-nombre" class="etiqueta">Nombre <span class="text-red-500">*</span></label>
            <input id="nuevo-nombre" name="nombre" type="text" required maxlength="150" class="campo" value="{{ old('nombre') }}">
        </div>
        <div>
            <label for="nuevo-especie" class="etiqueta">Especie</label>
            <select id="nuevo-especie" name="especie" class="campo">
                <option value="">Todas</option>
                @foreach ($especies as $especie)
                    <option value="{{ $especie }}" @selected(old('especie') === $especie)>{{ $especie }}</option>
                @endforeach
            </select>
        </div>
        @if ($config['con_dosis'])
            <div>
                <label for="nuevo-dosis" class="etiqueta">Dosis sugerida</label>
                <input id="nuevo-dosis" name="dosis_sugerida" type="text" maxlength="100" class="campo" value="{{ old('dosis_sugerida') }}">
            </div>
        @endif
        <div>
            <label for="nuevo-intervalo" class="etiqueta">Cada cuántos días <span class="text-red-500">*</span></label>
            <input id="nuevo-intervalo" name="intervalo_dias" type="number" min="1" max="3650" required class="campo" value="{{ old('intervalo_dias') }}">
        </div>
        <div class="flex justify-end sm:col-span-2 {{ $config['con_dosis'] ? 'lg:col-span-5' : 'lg:col-span-4' }}">
            <button type="submit" class="btn-primario">+ Agregar</button>
        </div>
    </form>

    {{-- Lista con edición en la misma fila --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Nombre</th>
                        <th class="px-4 py-3 font-semibold">Especie</th>
                        @if ($config['con_dosis'])
                            <th class="px-4 py-3 font-semibold">Dosis sugerida</th>
                        @endif
                        <th class="px-4 py-3 font-semibold">Días</th>
                        <th class="px-4 py-3 text-right font-semibold">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($registros as $registro)
                        @php $formulario = "editar-{$registro->id}"; @endphp
                        <tr class="{{ $registro->activo ? '' : 'opacity-60' }}">
                            <td class="px-4 py-2">
                                <label for="nombre-{{ $registro->id }}" class="sr-only">Nombre</label>
                                <input id="nombre-{{ $registro->id }}" form="{{ $formulario }}" name="nombre" type="text" required maxlength="150"
                                    class="campo" value="{{ $registro->nombre }}">
                                @unless ($registro->activo)
                                    <span class="mt-1 inline-block rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Inactivo</span>
                                @endunless
                            </td>
                            <td class="px-4 py-2">
                                <label for="especie-{{ $registro->id }}" class="sr-only">Especie</label>
                                <select id="especie-{{ $registro->id }}" form="{{ $formulario }}" name="especie" class="campo">
                                    <option value="">Todas</option>
                                    @foreach ($especies as $especie)
                                        <option value="{{ $especie }}" @selected($registro->especie === $especie)>{{ $especie }}</option>
                                    @endforeach
                                </select>
                            </td>
                            @if ($config['con_dosis'])
                                <td class="px-4 py-2">
                                    <label for="dosis-{{ $registro->id }}" class="sr-only">Dosis sugerida</label>
                                    <input id="dosis-{{ $registro->id }}" form="{{ $formulario }}" name="dosis_sugerida" type="text" maxlength="100"
                                        class="campo" value="{{ $registro->dosis_sugerida }}">
                                </td>
                            @endif
                            <td class="px-4 py-2">
                                <label for="intervalo-{{ $registro->id }}" class="sr-only">Cada cuántos días</label>
                                <input id="intervalo-{{ $registro->id }}" form="{{ $formulario }}" name="intervalo_dias" type="number" min="1" max="3650" required
                                    class="campo max-w-[6rem]" value="{{ $registro->intervalo_dias }}">
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                <button type="submit" form="{{ $formulario }}"
                                    class="rounded-md px-2.5 py-1.5 text-xs font-medium text-primario-300 transition hover:bg-primario-500/10">
                                    Guardar
                                </button>
                                <form method="POST" action="{{ route('catalogos.estado', [$tipo, $registro->id]) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                        class="rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ $registro->activo ? 'text-red-600 hover:bg-red-50' : 'text-primario-300 hover:bg-primario-500/10' }}">
                                        {{ $registro->activo ? 'Desactivar' : 'Activar' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $config['con_dosis'] ? 5 : 4 }}" class="px-4 py-10 text-center text-gray-500">
                                Todavía no hay registros en el catálogo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Formularios de edición: van fuera de la tabla y los campos se conectan con form="..." --}}
    @foreach ($registros as $registro)
        <form id="editar-{{ $registro->id }}" method="POST" action="{{ route('catalogos.update', [$tipo, $registro->id]) }}" class="hidden">
            @csrf
            @method('PUT')
        </form>
    @endforeach
@endsection