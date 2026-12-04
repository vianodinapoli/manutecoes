<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');
    }

    public function test_erros_da_palavra_passe_em_portugues(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'errada', 'password' => 'curta', 'password_confirmation' => 'outra',
        ])->assertSessionHasErrorsIn('updatePassword', [
            'current_password' => 'A palavra-passe actual não está certa.',
        ]);
        $erros = session('errors')->getBag('updatePassword')->get('password');
        $this->assertContains('A nova palavra-passe tem de ter pelo menos 8 caracteres.', $erros);
        $this->assertContains('A confirmação não é igual à nova palavra-passe.', $erros);
    }

    public function test_perfil_tem_o_olhinho_e_esta_em_portugues(): void
    {
        $this->actingAs(User::factory()->create())->get('/profile')->assertOk()
            ->assertSee('Confirmar a nova palavra-passe')->assertSee('Mostrar a palavra-passe')
            ->assertDontSee('Update Password')->assertDontSee('Confirm Password');
    }
}
