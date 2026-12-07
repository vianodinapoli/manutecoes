<?php

namespace Tests\Feature;

use App\Models\DischargeOperation;
use App\Models\User;
use App\Support\HomeRedirect;
use App\Support\Paginas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Administrador: poderes do super-admin, mas só nas páginas atribuídas. */
class AdministradorTest extends TestCase
{
    use RefreshDatabase;

    private User $adm;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (array_keys(Paginas::todas()) as $p) {
            Permission::findOrCreate($p, 'web');
        }
        foreach (['super-admin', 'admin', 'gestor', 'visita', 'utilizador'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        $this->adm = User::factory()->create()->assignRole('admin');
        $this->adm->givePermissionTo('acesso discharges');
        config(['operacoes.codigo_apagar_hash' => \Illuminate\Support\Facades\Hash::make('codigo-teste')]);
    }

    private function operacao(): DischargeOperation
    {
        $this->actingAs($this->adm)->post('/operations', ['navio' => 'N', 'empresa' => 'E', 'locais' => [['nome' => 'Armazém A', 'tipo' => 'armazem']], 'local_principal' => 0,
            'items' => [['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1000, 'quantidade' => 10]]])->assertSessionHasNoErrors();

        return DischargeOperation::latest('id')->first();
    }

    public function test_so_abre_as_paginas_atribuidas(): void
    {
        $this->actingAs($this->adm);
        $this->get('/operations')->assertOk();
        $this->get('/dashboard')->assertForbidden();
        $this->assertFalse($this->adm->can('acesso combustivel'));
        $this->assertSame(route('operations.index'), HomeRedirect::para($this->adm));
    }

    public function test_nao_gere_utilizadores_nem_backups(): void
    {
        $this->actingAs($this->adm);
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/backup')->assertForbidden();
    }

    public function test_pode_apagar_operacao_como_o_super_admin_e_utilizador_normal_nao(): void
    {
        $op = $this->operacao();

        $normal = User::factory()->create()->assignRole('utilizador');
        $normal->givePermissionTo('acesso discharges');
        $this->actingAs($normal)->delete("/operations/{$op->id}")->assertForbidden();

        $this->actingAs($this->adm)->delete("/operations/{$op->id}", ['codigo' => 'codigo-teste'])->assertRedirect();
        $this->assertDatabaseMissing('discharge_operations', ['id' => $op->id]);
    }

    public function test_apagar_operacao_exige_o_codigo(): void
    {
        $op = $this->operacao();

        // sem código e com o código errado: não apaga e diz porquê
        $this->actingAs($this->adm)->from('/operations')->delete("/operations/{$op->id}")
            ->assertRedirect('/operations')->assertSessionHas('error', 'Escreva o código para apagar a operação.');
        $this->actingAs($this->adm)->from('/operations')->delete("/operations/{$op->id}", ['codigo' => 'errado'])
            ->assertRedirect('/operations')->assertSessionHas('error', 'Código errado. A operação não foi apagada.');
        $this->assertDatabaseHas('discharge_operations', ['id' => $op->id]);

        // com o código certo apaga
        $this->actingAs($this->adm)->delete("/operations/{$op->id}", ['codigo' => 'codigo-teste'])->assertRedirect();
        $this->assertDatabaseMissing('discharge_operations', ['id' => $op->id]);
    }

    public function test_codigo_errado_muitas_vezes_bloqueia_um_minuto(): void
    {
        $op = $this->operacao();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->adm)->delete("/operations/{$op->id}", ['codigo' => 'errado']);
        }
        // até o código certo é recusado durante o bloqueio
        $this->actingAs($this->adm)->from('/operations')->delete("/operations/{$op->id}", ['codigo' => 'codigo-teste'])
            ->assertSessionHas('error');
        $this->assertDatabaseHas('discharge_operations', ['id' => $op->id]);
    }

    public function test_sem_codigo_configurado_nao_apaga(): void
    {
        config(['operacoes.codigo_apagar_hash' => null]);
        $op = $this->operacao();
        $this->actingAs($this->adm)->from('/operations')->delete("/operations/{$op->id}", ['codigo' => 'codigo-teste'])
            ->assertSessionHas('error');
        $this->assertDatabaseHas('discharge_operations', ['id' => $op->id]);
    }

    public function test_sem_a_pagina_nao_pode_apagar(): void
    {
        $op = $this->operacao();
        $outro = User::factory()->create()->assignRole('admin');
        $outro->givePermissionTo('acesso combustivel');
        $this->actingAs($outro)->delete("/operations/{$op->id}")->assertForbidden();
        $this->assertDatabaseHas('discharge_operations', ['id' => $op->id]);
    }

    public function test_aprova_combustivel_so_com_a_pagina(): void
    {
        $this->assertFalse(Paginas::podeAprovar($this->adm));
        $this->adm->givePermissionTo(Paginas::APROVAR);
        $this->assertTrue(Paginas::podeAprovar($this->adm->fresh()));
    }

    public function test_tablet_recebe_so_as_paginas_atribuidas(): void
    {
        Sanctum::actingAs($this->adm);
        $perms = $this->getJson('/api/eu')->assertOk()->json('permissions');
        $this->assertSame(['acesso discharges'], $perms);
    }

    public function test_super_admin_cria_um_administrador_com_paginas(): void
    {
        $sa = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($sa)->post('/admin/users', [
            'name' => 'Adm', 'email' => 'adm@exemplo.test', 'password' => 'segredo123', 'password_confirmation' => 'segredo123',
            'role' => 'admin', 'permissoes' => ['acesso combustivel', 'acesso discharges'],
        ])->assertRedirect();
        $u = User::where('email', 'adm@exemplo.test')->first();
        $this->assertTrue($u->temPoderesTotais());
        $this->assertEqualsCanonicalizing(['acesso combustivel', 'acesso discharges'], $u->getDirectPermissions()->pluck('name')->all());
        $this->actingAs($sa)->get('/admin/users')->assertOk()->assertSee('Administrador');
    }

    public function test_operacao_em_curso_nao_se_apaga_so_depois_de_arquivada(): void
    {
        $op = $this->operacao();
        $op->update(['status' => 'active']);

        $this->actingAs($this->adm)->get('/operations')->assertOk()->assertDontSee('Apagar a operação N');
        $this->actingAs($this->adm)->from('/operations')->delete("/operations/{$op->id}")
            ->assertRedirect('/operations')->assertSessionHas('error');
        $this->assertDatabaseHas('discharge_operations', ['id' => $op->id]);

        $op->update(['status' => 'archived', 'archived_at' => now()]);
        $this->adm->givePermissionTo('acesso arquivo');
        $this->actingAs($this->adm)->get('/operations/archive')->assertOk()->assertSee('Apagar a operação N');
        $this->actingAs($this->adm)->delete("/operations/{$op->id}", ['codigo' => 'codigo-teste'])->assertRedirect(route('operations.archive'));
        $this->assertDatabaseMissing('discharge_operations', ['id' => $op->id]);
    }

    public function test_operacao_planeada_mostra_o_botao_apagar(): void
    {
        $this->operacao();
        $this->actingAs($this->adm)->get('/operations')->assertOk()->assertSee('Apagar a operação N');
    }
}
