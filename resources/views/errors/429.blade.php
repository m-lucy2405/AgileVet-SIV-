@extends('layouts.guest')

@section('titulo', 'Demasiados intentos')

@section('contenido')
    <div class="w-full max-w-md">
        <div class="rounded-2xl border border-primario-500/20 bg-white p-8 text-center shadow-sm">

            <div class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-2xl bg-primario-100 text-2xl font-bold tracking-wider text-primario-700">
                429
            </div>

            <h1 class="text-xl font-semibold text-gray-900">Demasiados intentos</h1>

            <p class="mt-3 text-sm text-gray-600">
                Por seguridad, el acceso se bloqueó por un momento luego de varios intentos
                fallidos de inicio de sesión. Espera un minuto y vuelve a intentarlo.
            </p>

            <a href="{{ route('login') }}" class="btn-primario mt-8 inline-block w-full py-2.5">
                Volver al inicio de sesión
            </a>
        </div>

        <p class="mt-6 text-center text-xs text-gray-500">
            &copy; {{ date('Y') }} Agro-Veterinaria La Mascota
        </p>
    </div>
@endsection
