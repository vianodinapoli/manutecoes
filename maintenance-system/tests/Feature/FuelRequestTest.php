<?php

namespace Tests\Feature;

use App\Models\FuelLog;
use App\Models\FuelRequest;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FuelRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $campo;
    private User $bomba;
    private Tank $tank;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        $this->campo = User::factory()->create(['name' => 'Campo']);
        $this->bomba = User::factory()->create(['name' => 'Bomba']);
        $this->campo->givePermissionTo('combustivel pedir');
        $this->bomba->givePermissionTo('acesso combustivel', 'combustivel lista');
        $this->tank = Tank::create(['nome' => 'A', 'owner' => 'Bymoze', 'capacidade' => 1000, 'stock_atual' => 500]);
    }

    private function dados(array $extra = []): array
    {
        return $extra + ['matricula' => ' abc-123-mc ', 'leitura_tipo' => 'km', 'leitura' => 15200, 'operador' => 'Zito',
            'referencia' => 'OT-9', 'quantidade' => 50, 'local' => 'Portocargas', 'local_tipo' => 'empresa'];
    }

    private function pedir(array $extra = []): FuelRequest
    {
        Sanctum::actingAs($this->campo);

        return FuelRequest::findOrFail($this->postJson('/api/fuel/pedidos', $this->dados($extra))->assertCreated()->json('pedido.id'));
    }

    private function atender(FuelRequest $p, array $extra = [])
    {
        $this->aprovado($p);

        return $this->postJson("/api/fuel/pedidos/{$p->id}/atender", $extra + ['tank_id' => $this->tank->id, 'start_counter' => 100, 'end_counter' => 140, 'company' => 'Portocargas']);
    }

    /** Como se o gestor já o tivesse aprovado. */
    private function aprovado(FuelRequest $p): FuelRequest
    {
        FuelRequest::whereKey($p->id)->where('estado', 'pendente')->update(['estado' => 'aprovado', 'aprovado_em' => now(), 'aprovado_por_nome' => 'Gestor']);

        return $p->fresh();
    }

    private function outro(string ...$perms): User
    {
        return User::factory()->create()->givePermissionTo(...($perms ?: ['combustivel pedir']));
    }

    public function test_qualquer_utilizador_pede_e_ve_so_os_seus(): void
    {
        $p = $this->pedir();
        $this->assertSame(['ABC-123-MC', 'pendente', 'Campo'], [$p->matricula, $p->estado, $p->pedido_por_nome]);
        $this->getJson('/api/fuel/pedidos')->assertOk()->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.leitura_texto', '15.200 km');

        Sanctum::actingAs($this->outro());
        $this->getJson('/api/fuel/pedidos')->assertJsonCount(0, 'pedidos');
        $this->postJson("/api/fuel/pedidos/{$p->id}/cancelar")->assertForbidden();
    }

    public function test_campos_obrigatorios(): void
    {
        Sanctum::actingAs($this->campo);
        $this->postJson('/api/fuel/pedidos', [])->assertJsonValidationErrors(['matricula', 'leitura_tipo', 'leitura', 'operador', 'quantidade', 'local', 'local_tipo'])
            ->assertJsonMissingValidationErrors('referencia');
        $this->postJson('/api/fuel/pedidos', $this->dados(['quantidade' => 0]))->assertJsonValidationErrors('quantidade');
    }

    public function test_reenvio_offline_nao_duplica_nem_da_acesso_ao_pedido_de_outro(): void
    {
        $u = '11111111-1111-4111-8111-111111111111';
        $p = $this->pedir(['client_uuid' => $u]);
        $this->postJson('/api/fuel/pedidos', $this->dados(['client_uuid' => strtoupper($u)]))->assertOk()->assertJson(['duplicado' => true, 'pedido' => ['id' => $p->id]]);
        $this->assertSame(1, FuelRequest::count());

        Sanctum::actingAs($this->outro());
        $this->postJson('/api/fuel/pedidos', $this->dados(['client_uuid' => $u]))->assertStatus(422)->assertJsonMissingPath('pedido');
    }

    public function test_mesma_matricula_so_um_pedido_aberto(): void
    {
        $p = $this->pedir();
        $this->postJson('/api/fuel/pedidos', $this->dados(['matricula' => 'ABC-123-MC']))->assertJsonValidationErrors('matricula');
        $this->postJson("/api/fuel/pedidos/{$p->id}/cancelar")->assertOk();
        $this->pedir();
    }

    public function test_so_quem_tem_combustivel_ve_e_trata_pedidos(): void
    {
        $p = $this->pedir();
        $this->getJson('/api/fuel/pedidos/pendentes')->assertForbidden();
        $this->atender($p)->assertForbidden();
        $this->postJson("/api/fuel/pedidos/{$p->id}/recusar", ['motivo' => 'qualquer'])->assertForbidden();
        $this->actingAs($this->campo, 'web');
        $this->get('/combustivel/pedidos')->assertForbidden();
    }

    public function test_atender_cria_a_saida_desce_o_stock_e_gera_divida(): void
    {
        $p = $this->pedir();
        Sanctum::actingAs($this->bomba);
        $this->aprovado($p);
        $this->getJson('/api/fuel/pedidos/pendentes')->assertJsonCount(1, 'pedidos');
        $this->atender($p)->assertOk();

        $l = FuelLog::sole();
        $this->assertSame(['ABC-123-MC', 40, 15200, 'Zito', 'Bomba', 'Portocargas', 'Ref: OT-9'],
            [$l->plate, (int) $l->quantity, (int) $l->km, $l->driver, $l->operator, $l->company, $l->notes]);
        $this->assertSame(460.0, $this->tank->fresh()->stock_atual);
        $p->refresh();
        $this->assertSame(['atendido', 'Bomba', $l->id], [$p->estado, $p->tratado_por_nome, $p->fuel_log_id]);

        $this->actingAs($this->bomba, 'web');
        $this->assertSame(40.0, $this->get('/combustivel')->viewData('saldosEmpresas')['portocargas']['divida']);
        Sanctum::actingAs($this->campo);
        $this->getJson('/api/fuel/pedidos')->assertJsonPath('pedidos.0.estado', 'atendido')->assertJsonPath('pedidos.0.litros_dados', 40);
    }

    public function test_horimetro_vai_para_a_nota_e_nao_para_o_km(): void
    {
        $p = $this->pedir(['leitura_tipo' => 'horimetro', 'leitura' => 1520.5, 'referencia' => null]);
        Sanctum::actingAs($this->bomba);
        $this->atender($p, ['company' => 'FEM', 'notes' => 'Cheio'])->assertOk();
        $l = FuelLog::sole();
        $this->assertNull($l->km);
        $this->assertSame('Horímetro: 1.520,5 h · Local: Portocargas · Cheio', $l->notes);
    }

    public function test_localizacao_nao_vira_empresa_nem_divida_sozinha(): void
    {
        $p = $this->pedir(['local' => 'Pátio Norte', 'local_tipo' => 'localizacao']);
        $this->actingAs($this->bomba, 'web');
        $this->aprovado($p);
        $this->get('/combustivel/pedidos')->assertSee('Pátio Norte')->assertDontSee('value="Pátio Norte"', false);
        Sanctum::actingAs($this->bomba);
        $this->atender($p, ['company' => ''])->assertJsonValidationErrors('company');
        $this->atender($p, ['company' => 'Bymoze'])->assertOk();
        $this->assertSame('Ref: OT-9 · Local: Pátio Norte', FuelLog::sole()->notes);
        $this->actingAs($this->bomba, 'web');
        $this->assertSame([], $this->get('/combustivel')->viewData('saldosEmpresas'));
    }

    public function test_dar_mais_do_que_o_pedido_exige_motivo(): void
    {
        $p = $this->pedir();
        Sanctum::actingAs($this->bomba);
        $this->atender($p, ['end_counter' => 160])->assertJsonValidationErrors('motivo');
        $this->assertSame([500.0, 0], [$this->tank->fresh()->stock_atual, FuelLog::count()]);
        $this->atender($p, ['end_counter' => 160, 'motivo' => 'Viagem mais longa'])->assertOk();
        $this->assertSame('Viagem mais longa', $p->fresh()->motivo);
    }

    public function test_falha_de_stock_ou_contador_deixa_o_pedido_por_atender(): void
    {
        $p = $this->pedir(['quantidade' => 5000]);
        Sanctum::actingAs($this->bomba);
        $this->atender($p, ['end_counter' => 900])->assertJsonValidationErrors('end_counter');
        $this->atender($p, ['end_counter' => 50])->assertJsonValidationErrors('end_counter');
        $this->assertSame('aprovado', $p->fresh()->estado);
    }

    public function test_pedido_tratado_nao_se_trata_duas_vezes(): void
    {
        $p = $this->pedir();
        Sanctum::actingAs($this->bomba);
        $this->atender($p)->assertOk();
        $this->atender($p)->assertJsonValidationErrors('pedido');
        $this->postJson("/api/fuel/pedidos/{$p->id}/recusar", ['motivo' => 'tarde demais'])->assertStatus(422);
        $this->assertSame(1, FuelLog::count());
        Sanctum::actingAs($this->campo);
        $this->postJson("/api/fuel/pedidos/{$p->id}/cancelar")->assertStatus(422);
    }

    public function test_recusar_exige_motivo_e_o_tablet_ve_o_motivo(): void
    {
        $p = $this->aprovado($this->pedir());
        Sanctum::actingAs($this->bomba);
        $this->postJson("/api/fuel/pedidos/{$p->id}/recusar", ['motivo' => 'x'])->assertJsonValidationErrors('motivo');
        $this->postJson("/api/fuel/pedidos/{$p->id}/recusar", ['motivo' => 'Sem autorização'])->assertOk();
        Sanctum::actingAs($this->campo);
        $this->getJson('/api/fuel/pedidos')->assertJsonPath('pedidos.0.motivo', 'Sem autorização');
    }

    public function test_eliminar_a_saida_reabre_o_pedido(): void
    {
        $p = $this->pedir();
        Sanctum::actingAs($this->bomba);
        $this->atender($p);
        $this->actingAs($this->bomba, 'web');
        $this->deleteJson('/fuel-log/' . FuelLog::sole()->id)->assertOk();
        $this->assertSame(['aprovado', null], [$p->fresh()->estado, $p->fresh()->fuel_log_id]); // já estava aprovado
    }

    public function test_central_mostra_contador_lista_e_atende(): void
    {
        FuelLog::create(['tank_id' => $this->tank->id, 'date' => '2026-11-01', 'plate' => 'abc-123-mc', 'company' => 'X', 'start_counter' => 0, 'end_counter' => 1, 'quantity' => 1, 'operator' => 'o', 'driver' => 'd', 'km' => 20000]);
        $p = $this->aprovado($this->pedir(['local' => '<b>X</b>']));
        $this->actingAs($this->bomba, 'web');
        $this->getJson('/combustivel/pedidos/contagem')->assertJson(['n' => 1]);
        $this->get('/combustivel')->assertOk()->assertViewHas('pedidosPendentes', 1)->assertSee('pedidosBadge', false);
        $this->get('/combustivel/pedidos')->assertOk()->assertSee('ABC-123-MC')->assertSee('20.000')->assertDontSee('<b>X</b>', false);
        $this->postJson("/combustivel/pedidos/{$p->id}/atender", ['tank_id' => $this->tank->id, 'start_counter' => 0, 'end_counter' => 10, 'company' => '<b>X</b>'])->assertOk();
        $this->getJson('/combustivel/pedidos/contagem')->assertJson(['n' => 0]);
        $this->assertSame('<b>X</b>', FuelLog::latest('id')->first()->company);
    }

    public function test_login_do_tablet_devolve_permissoes(): void
    {
        Role::findOrCreate('utilizador', 'web');
        $this->bomba->assignRole('utilizador');
        $this->postJson('/api/login', ['email' => $this->bomba->email, 'password' => 'password'])->assertOk()
            ->assertJsonPath('user.roles', ['utilizador'])->assertJsonPath('user.paginas', true)->assertJsonPath('user.aprova_combustivel', false)->assertJsonPath('user.permissions', ['acesso combustivel', 'combustivel lista'])
            ->assertJsonPath('user.visita', false)->assertJsonPath('user.name', 'Bomba')->assertJsonMissingPath('user.password');

        // O gestor recebe todas as páginas e aprova
        $this->bomba->syncRoles(['gestor']);
        $this->postJson('/api/login', ['email' => $this->bomba->email, 'password' => 'password'])->assertOk()
            ->assertJsonPath('user.aprova_combustivel', true)->assertJsonCount(count(\App\Support\Paginas::todas()), 'user.permissions');
    }

    public function test_historico_mostra_todos_os_pedidos_e_todos_os_passos(): void
    {
        $a = $this->pedir();
        Sanctum::actingAs($this->bomba);
        $this->atender($a)->assertOk();
        $this->actingAs($this->bomba, 'web');
        $this->deleteJson('/fuel-log/' . FuelLog::sole()->id)->assertOk();   // reabre, mas não apaga o que já aconteceu
        Sanctum::actingAs($this->bomba);
        $this->postJson("/api/fuel/pedidos/{$a->id}/recusar", ['motivo' => 'Sem autorização'])->assertOk();
        $b = $this->pedir(['matricula' => 'GER-01', 'local' => '<b>X</b>']);
        $c = $this->pedir(['matricula' => 'ESC-7']);
        $this->postJson("/api/fuel/pedidos/{$c->id}/cancelar")->assertOk();

        $this->assertSame(['pedido', 'atendido', 'reaberto', 'recusado'], array_column($a->fresh()->eventos, 'acao'));
        $e = $a->fresh()->eventos[1];
        $this->assertSame(['Bomba', 'A', 'Portocargas', '100 → 140'], [$e['quem'], $e['tanque'], $e['empresa'], $e['contadores']]);

        $this->actingAs($this->bomba, 'web');
        $h = fn ($q = '') => $this->get("/combustivel/pedidos/historico$q")->assertOk();
        $h()->assertSee(['ABC-123-MC', 'GER-01', 'ESC-7', 'Reaberto', 'Sem autorização', '3 pedidos'])->assertDontSee('<b>X</b>', false);
        $h('?estado=cancelado')->assertSee('ESC-7')->assertDontSee('GER-01');
        $h('?q=ger')->assertSee('GER-01')->assertDontSee('ESC-7');
        $h('?de=2030-01-01')->assertSee('Sem pedidos');
        $h('?estado=lixo&de=xx')->assertSee('3 pedidos');

        $this->actingAs($this->campo, 'web');
        $this->get('/combustivel/pedidos/historico')->assertForbidden();
    }

    public function test_historico_de_pedidos_antigos_sem_passos_e_paginacao(): void
    {
        $p = $this->pedir();
        FuelRequest::query()->update(['eventos' => null]);
        $this->assertSame(['pedido'], array_column($p->fresh()->passos(), 'acao'));

        for ($i = 0; $i < 25; $i++) {
            FuelRequest::create(['matricula' => "M$i", 'leitura_tipo' => 'km', 'leitura' => 1, 'operador' => 'o', 'quantidade' => 1, 'local' => 'L', 'estado' => 'cancelado']);
        }
        $this->actingAs($this->bomba, 'web');
        $this->get('/combustivel/pedidos/historico')->assertSee('1–20 de 26');
        $this->get('/combustivel/pedidos/historico?page=2')->assertSee('21–26 de 26')->assertSee('ABC-123-MC');
    }

    public function test_lista_do_tablet_todos_para_combustivel_e_so_os_seus_para_os_outros(): void
    {
        $a = $this->pedir();
        $b = $this->pedir(['matricula' => 'XYZ-9', 'operador' => 'Rui']);
        $outro = User::factory()->create(['name' => 'Outro']);
        FuelRequest::whereKey($b->id)->update(['pedido_por' => $outro->id, 'pedido_por_nome' => 'Outro']);

        // sem acesso ao combustível: só os seus, mesmo a procurar pelos dos outros
        $this->getJson('/api/fuel/pedidos/lista')->assertOk()->assertJsonCount(1, 'pedidos')
            ->assertJsonPath('todos', false)->assertJsonPath('pedidos.0.id', $a->id)->assertJsonPath('pedidos.0.meu', true);
        $this->getJson('/api/fuel/pedidos/lista?q=XYZ&meus=0')->assertJsonCount(0, 'pedidos')->assertJsonPath('contagens', []);

        Sanctum::actingAs($this->bomba);
        $this->getJson('/api/fuel/pedidos/lista')->assertJsonCount(2, 'pedidos')->assertJsonPath('todos', true)
            ->assertJsonPath('pedidos.0.meu', false)->assertJsonPath('pedidos.0.passos.0.acao', 'pedido');
        $this->getJson('/api/fuel/pedidos/lista?meus=1')->assertJsonCount(0, 'pedidos');

        $this->atender($a)->assertOk();
        $this->getJson('/api/fuel/pedidos/lista?estado=atendido')->assertJsonCount(1, 'pedidos')
            ->assertJsonPath('pedidos.0.litros_dados', 40)->assertJsonPath('contagens.pendente', 1)->assertJsonPath('contagens.atendido', 1);
        $this->getJson('/api/fuel/pedidos/lista?q=rui')->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.id', $b->id);
        // valores inválidos são ignorados
        $this->getJson('/api/fuel/pedidos/lista?estado=xpto&de=ontem')->assertOk()->assertJsonCount(2, 'pedidos');
    }

    public function test_lista_do_tablet_datas_de_maputo_e_paginas(): void
    {
        $p = $this->pedir();
        // 23:30 UTC de 10/11 já é dia 11 em Maputo
        FuelRequest::whereKey($p->id)->update(['created_at' => \Carbon\Carbon::parse('2026-11-10 23:30:00', 'UTC')->setTimezone(config('app.timezone'))]);
        $this->getJson('/api/fuel/pedidos/lista?de=2026-11-11&ate=2026-11-11')->assertJsonCount(1, 'pedidos');
        $this->getJson('/api/fuel/pedidos/lista?ate=2026-11-10')->assertJsonCount(0, 'pedidos');

        for ($i = 0; $i < 21; $i++) {
            $this->pedir(['matricula' => "M-{$i}"]);
        }
        $this->getJson('/api/fuel/pedidos/lista')->assertJsonCount(20, 'pedidos')->assertJsonPath('paginas', 2)->assertJsonPath('total', 22);
        $this->getJson('/api/fuel/pedidos/lista?page=2')->assertJsonCount(2, 'pedidos');
    }
}
