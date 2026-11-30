<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicio_de_sesion_con_credenciales_correctas(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('users', 3);

        $respuesta = $this->post(route('login.post'), [
            'email' => 'admin@agilevet.com',
            'password' => 'password123',
            'remember' => true,
        ]);

        $respuesta->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_pagina_de_inicio_de_sesion_utiliza_https(): void
    {
        $this->app['env'] = 'production';
        (new AppServiceProvider($this->app))->boot();

        $respuesta = $this->get('/login');

        $respuesta->assertOk();
        $respuesta->assertSee('href="https://localhost:8000/build/assets/', false);
        $respuesta->assertSee('action="https://localhost:8000/login"', false);
    }

    public function test_rechaza_el_inicio_de_sesion_con_contrasena_incorrecta(): void
    {
        $this->seed();

        $respuesta = $this->post(route('login.post'), [
            'email' => 'admin@agilevet.com',
            'password' => 'incorrect-password',
        ]);

        $respuesta->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_usuario_inactivo_no_puede_iniciar_sesion(): void
    {
        $this->seed();

        User::query()
            ->where('email', 'admin@agilevet.com')
            ->update(['estado' => false]);

        $respuesta = $this->post(route('login.post'), [
            'email' => 'admin@agilevet.com',
            'password' => 'password123',
        ]);

        $respuesta->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_bloquea_el_inicio_de_sesion_despues_de_cinco_intentos(): void
    {
        foreach (range(1, 5) as $intento) {
            $this->post(route('login.post'), [
                'email' => 'test@example.com',
                'password' => 'incorrect-password',
            ]);
        }

        $respuesta = $this->post(route('login.post'), [
            'email' => 'test@example.com',
            'password' => 'incorrect-password',
        ]);

        $respuesta->assertTooManyRequests();
    }

    public function test_usuario_autenticado_puede_cerrar_sesion(): void
    {
        $this->seed();

        $this->post(route('login.post'), [
            'email' => 'admin@agilevet.com',
            'password' => 'password123',
        ]);

        $respuesta = $this->post(route('logout'));

        $respuesta->assertRedirect(route('login'));
        $this->assertGuest();
    }
}

