<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        // sem páginas atribuídas, vai para o perfil (e não para um Dashboard que não pode abrir)
        $response->assertRedirect(route('profile.edit'));
    }

    /** Cada um entra directamente na sua página, mesmo que antes tenha tentado abrir outra. */
    public function test_entra_na_pagina_atribuida_e_nao_no_dashboard(): void
    {
        \Spatie\Permission\Models\Permission::findOrCreate('acesso combustivel', 'web');
        \Spatie\Permission\Models\Permission::findOrCreate('acesso dashboard', 'web');
        $user = User::factory()->create()->givePermissionTo('acesso combustivel');

        $this->get('/dashboard')->assertRedirect('/login');   // fica guardado como "para onde ia"
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('fuel.index'));
        $this->get('/')->assertRedirect(route('fuel.index'));
        $this->get('/combustivel')->assertOk()->assertDontSee('href="' . route('dashboard') . '"', false);

        $user->givePermissionTo('acesso dashboard');
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
