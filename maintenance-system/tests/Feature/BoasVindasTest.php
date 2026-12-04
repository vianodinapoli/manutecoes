<?php

namespace Tests\Feature;

use App\Mail\BoasVindas;
use App\Models\User;
use App\Support\Paginas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Email de boas-vindas ao criar um utilizador: dados, link para criar a palavra-passe e QR da app. */
class BoasVindasTest extends TestCase
{
    use RefreshDatabase;

    private User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (array_keys(Paginas::todas()) as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (['super-admin', 'utilizador', 'gestor', 'admin', 'visita'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        $this->sa = User::factory()->create(['name' => 'Chefe'])->assignRole('super-admin');
    }

    public function test_criar_com_email_sem_palavra_passe_poe_o_email_na_fila(): void
    {
        Mail::fake();
        $this->actingAs($this->sa)->post('/admin/users', [
            'name' => 'Ana', 'email' => 'ana@exemplo.test', 'role' => 'utilizador',
            'permissoes' => ['acesso discharges'], 'enviar_email' => '1',
        ])->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'Email de boas-vindas enviado'));

        $ana = User::where('email', 'ana@exemplo.test')->firstOrFail();
        Mail::assertQueued(BoasVindas::class, fn ($m) => $m->hasTo('ana@exemplo.test') && $m->user->is($ana) && $m->quemCriou === 'Chefe');
    }

    public function test_sem_email_a_palavra_passe_continua_obrigatoria(): void
    {
        Mail::fake();
        $this->actingAs($this->sa)->post('/admin/users', ['name' => 'Rui', 'email' => 'rui@exemplo.test', 'role' => 'utilizador'])
            ->assertSessionHasErrors('password');
        Mail::assertNothingQueued();
    }

    public function test_o_email_tem_os_dados_o_link_e_o_qr(): void
    {
        $u = User::factory()->create(['name' => 'Ana', 'email' => 'ana@exemplo.test'])->assignRole('utilizador');
        $u->givePermissionTo('acesso discharges');

        $html = (new BoasVindas($u, 'Chefe'))->render();
        $this->assertStringContainsString('Olá, Ana', $html);
        $this->assertStringContainsString('ana@exemplo.test', $html);
        $this->assertStringContainsString('Criar a minha palavra-passe', $html);
        $this->assertStringContainsString('novo=1', $html);
        $this->assertStringContainsString('app.femoperacoes.com', $html);
        $this->assertStringContainsString('QR code da app', $html);
        $this->assertStringContainsString(Paginas::todas()['acesso discharges']['label'], $html);
    }

    public function test_link_de_boas_vindas_dura_48_horas_e_cria_a_palavra_passe(): void
    {
        $u = User::factory()->create(['email' => 'ana@exemplo.test']);
        $token = Password::broker('boas_vindas')->createToken($u);
        $this->travel(47)->hours();

        $this->post('/reset-password', ['token' => $token, 'email' => $u->email, 'novo' => 1,
            'password' => 'NovaSenha123', 'password_confirmation' => 'NovaSenha123'])
            ->assertRedirect(route('login'))->assertSessionHas('status', 'Palavra-passe criada. Já pode entrar.');
        $this->assertTrue(Hash::check('NovaSenha123', $u->fresh()->password));
    }

    public function test_link_normal_de_recuperar_continua_a_durar_uma_hora(): void
    {
        $u = User::factory()->create(['email' => 'ana@exemplo.test']);
        $token = Password::broker()->createToken($u);
        $this->travel(2)->hours();

        $this->post('/reset-password', ['token' => $token, 'email' => $u->email,
            'password' => 'NovaSenha123', 'password_confirmation' => 'NovaSenha123'])
            ->assertSessionHasErrors(['email' => 'Este link já não é válido (expirou ou já foi usado). Peça um novo ao responsável.']);
    }

    public function test_reenviar_email_e_pagina_em_portugues(): void
    {
        Mail::fake();
        $u = User::factory()->create()->assignRole('utilizador');
        $this->actingAs($this->sa)->post("/admin/users/{$u->id}/boas-vindas")->assertRedirect()->assertSessionHas('success');
        Mail::assertQueued(BoasVindas::class, fn ($m) => $m->hasTo($u->email));

        auth()->logout();
        $this->get('/reset-password/abc?email=x@y.test&novo=1')->assertOk()
            ->assertSee('Criar a sua palavra-passe')->assertSee('Confirmar a palavra-passe')->assertDontSee('Reset Password');
    }
}
