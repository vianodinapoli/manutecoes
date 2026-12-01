<?php

namespace Tests\Feature;

use App\Models\FuelEntry;
use App\Models\FuelLog;
use App\Models\Tank;
use App\Models\TankHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FuelTankTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private const PORQUE = 'Tanque avariado, retirado do local';

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        Role::findOrCreate('gestor', 'web');
        Role::findOrCreate('super-admin', 'web');
        $this->user = User::factory()->create(['name' => 'Ana']);
        $this->user->givePermissionTo('acesso combustivel');
        $this->user->assignRole('gestor');
        $this->actingAs($this->user);
    }

    private function tanque(string $nome, float $stock, ?string $owner = 'FEM', float $cap = 1000): Tank
    {
        return Tank::create(['nome' => $nome, 'owner' => $owner, 'capacidade' => $cap, 'stock_atual' => $stock]);
    }

    private function apagar(Tank $t, array $d = [])
    {
        return $this->deleteJson("/combustivel/tanks/{$t->id}", $d + ['stock_visto' => $t->fresh()->stock_atual]);
    }

    public function test_tanque_vazio_apaga_sem_justificar_e_fica_registado(): void
    {
        $t = $this->tanque('A', 0);
        $this->tanque('B', 0);
        $this->apagar($t)->assertOk();

        $this->assertSoftDeleted($t);
        $h = TankHistory::sole();
        $this->assertSame(['apagado', 'A', 'Ana', $this->user->id], [$h->acao, $h->tank_nome, $h->user_nome, $h->user_id]);
        $this->get('/combustivel')->assertOk()->assertSee('(apagado)');
        $this->get('/combustivel/tanks/historico')->assertOk()->assertSee('Reactivar')->assertSee('Ana');
    }

    public function test_tanque_com_combustivel_exige_justificacao_e_destino(): void
    {
        $t = $this->tanque('A', 300);
        $this->apagar($t)->assertJsonValidationErrors('justificacao');
        $this->apagar($t, ['justificacao' => 'curto'])->assertJsonValidationErrors('justificacao');
        $this->apagar($t, ['justificacao' => '              '])->assertJsonValidationErrors('justificacao');
        $this->apagar($t, ['justificacao' => self::PORQUE])->assertJsonValidationErrors('destino');
        $this->assertNotSoftDeleted($t);
        $this->assertSame(0, TankHistory::count());

        $this->apagar($t, ['justificacao' => self::PORQUE, 'destino' => 'baixa'])->assertOk();
        $h = TankHistory::sole();
        $this->assertSame([300.0, self::PORQUE, 'baixa', 300], [$h->stock, $h->justificacao, $h->detalhes['destino'], $h->detalhes['litros']]);
        $this->assertSame(0, FuelLog::count());
    }

    public function test_tanque_negativo_tambem_exige_justificacao(): void
    {
        $t = $this->tanque('A', -10);
        $this->apagar($t)->assertJsonValidationErrors('justificacao');
        $this->apagar($t, ['justificacao' => self::PORQUE])->assertOk();
    }

    public function test_transferir_passa_o_combustivel_e_regista_os_movimentos(): void
    {
        $a = $this->tanque('A', 300, 'Bymoze');
        $b = $this->tanque('B', 100, 'FEM');
        $this->apagar($a, ['justificacao' => self::PORQUE, 'destino' => 'transferir', 'destino_id' => $b->id])->assertOk();

        $this->assertSame(400.0, $b->fresh()->stock_atual);
        $this->assertSame(0.0, Tank::withTrashed()->find($a->id)->stock_atual);
        $this->assertSame(300.0, TankHistory::sole()->stock);
        $this->assertSame([300, 300], [(int) FuelLog::sole()->quantity, (int) FuelEntry::sole()->quantity]);
        // dono diferente: a FEM fica a dever à Bymoze
        $this->assertSame(300.0, $this->get('/combustivel')->viewData('saldosEmpresas')['fem']['credores']['bymoze']['divida']);
    }

    public function test_transferencia_recusada_nao_apaga_nada(): void
    {
        $a = $this->tanque('A', 300);
        $b = $this->tanque('B', 900);
        $d = ['justificacao' => self::PORQUE, 'destino' => 'transferir'];
        $this->apagar($a, $d + ['destino_id' => $b->id])->assertStatus(422);      // não cabe
        $this->apagar($a, $d + ['destino_id' => $a->id])->assertStatus(422);      // para si próprio
        $this->apagar($a, $d)->assertJsonValidationErrors('destino_id');
        $b->delete();
        $this->apagar($a, $d + ['destino_id' => $b->id])->assertStatus(422);      // destino apagado
        $this->assertNotSoftDeleted($a);
        $this->assertSame([300.0, 0, 0], [$a->fresh()->stock_atual, FuelLog::count(), TankHistory::count()]);
    }

    public function test_stock_que_mudou_entretanto_obriga_a_confirmar(): void
    {
        $t = $this->tanque('A', 0);
        $t->update(['stock_atual' => 50]);
        $this->apagar($t, ['stock_visto' => 0])->assertJsonValidationErrors('stock_visto');
        $this->assertNotSoftDeleted($t);
    }

    public function test_unico_tanque_de_dono_com_dividas_exige_justificacao_e_a_divida_mantem_se(): void
    {
        $t = $this->tanque('A', 100, 'Bymoze');
        $this->post('/combustivel', ['tank_id' => $t->id, 'date' => '2026-12-01', 'plate' => 'P', 'km' => 1000, 'start_counter' => 0, 'end_counter' => 100, 'company' => 'Portocargas']);
        $this->apagar($t)->assertJsonValidationErrors('justificacao');
        $this->apagar($t, ['justificacao' => self::PORQUE])->assertOk();

        $this->assertEquals(100, TankHistory::sole()->detalhes['divida_ao_dono']);
        $this->assertSame(100.0, $this->get('/combustivel')->viewData('saldosEmpresas')['portocargas']['divida']);
    }

    public function test_so_gestor_e_super_admin_apagam_ou_reactivam(): void
    {
        $t = $this->tanque('A', 0);
        $this->user->syncRoles([]);
        $this->actingAs($this->user->fresh());
        $this->apagar($t)->assertForbidden();
        $this->get('/combustivel')->assertOk()->assertDontSee('data-apagar-tank="', false);
        $t->delete();
        $this->postJson("/combustivel/tanks/{$t->id}/reactivar")->assertForbidden();
    }

    public function test_tanque_apagado_nao_recebe_movimentos_mas_os_antigos_corrigem_se(): void
    {
        $t = $this->tanque('A', 100);
        $this->post('/combustivel', ['tank_id' => $t->id, 'date' => '2026-12-01', 'plate' => 'P', 'km' => 1000, 'start_counter' => 0, 'end_counter' => 40]);
        $this->post('/combustivel/entrada', ['tank_id' => $t->id, 'date' => '2026-12-01', 'quantity' => 10]);
        $this->apagar($t, ['justificacao' => self::PORQUE, 'destino' => 'baixa'])->assertOk();

        $saida = ['tank_id' => $t->id, 'date' => '2026-12-01', 'plate' => 'P', 'km' => 1000, 'start_counter' => 0, 'end_counter' => 1];
        $this->post('/combustivel', $saida)->assertSessionHasErrors('tank_id');
        $this->post('/combustivel/entrada', ['tank_id' => $t->id, 'date' => '2026-12-01', 'quantity' => 1])->assertSessionHasErrors('tank_id');
        Sanctum::actingAs($this->user);
        $this->postJson('/api/fuel/saidas', $saida)->assertStatus(422);
        $this->assertCount(0, $this->getJson('/api/fuel')->json('tanques'));

        $this->actingAs($this->user, 'web');
        $this->putJson('/fuel-log/' . FuelLog::sole()->id, ['plate' => 'P', 'km' => 1000, 'start_counter' => 0, 'end_counter' => 30])->assertOk();
        $this->put('/fuel-entry/' . FuelEntry::sole()->id, ['tank_id' => $t->id, 'date' => '2026-12-01', 'quantity' => 20])->assertSessionHasNoErrors();
        $this->assertSame(90.0, Tank::withTrashed()->find($t->id)->stock_atual);
        $this->getJson('/fuel-entry/' . FuelEntry::sole()->id . '/json')->assertJsonPath('tank.nome', 'A');
    }

    public function test_reactivar_devolve_o_tanque_e_regista(): void
    {
        $t = $this->tanque('A', 50);
        $this->apagar($t, ['justificacao' => self::PORQUE, 'destino' => 'baixa']);
        $novo = $this->tanque('A', 0);   // o nome ficou livre
        $this->postJson("/combustivel/tanks/{$t->id}/reactivar")->assertStatus(422);
        $novo->update(['nome' => 'A2']);
        $this->postJson("/combustivel/tanks/{$t->id}/reactivar")->assertOk();
        $this->assertNotSoftDeleted($t);
        $this->assertSame(50.0, $t->fresh()->stock_atual);
        $this->assertSame(['reactivado', 'apagado'], TankHistory::latest('id')->pluck('acao')->all());
    }

    public function test_criar_e_editar_ficam_registados_e_mudar_dono_exige_justificacao(): void
    {
        $this->post('/combustivel/tanks/store', ['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 100])->assertSessionHasNoErrors();
        $t = Tank::sole();
        $url = "/combustivel/tanks/{$t->id}";
        $d = ['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 100];

        $this->putJson($url, ['owner' => 'Bymoze'] + $d)->assertJsonValidationErrors('justificacao');
        $this->putJson($url, $d)->assertOk();                                   // nada mudou: não regista
        $this->putJson($url, ['owner' => 'Bymoze', 'justificacao' => 'Vendido à Bymoze em Novembro'] + $d)->assertOk();
        $this->assertSame(['criado', 'editado'], TankHistory::orderBy('id')->pluck('acao')->all());
        $this->assertSame(['de' => 'FEM', 'para' => 'Bymoze'], TankHistory::latest('id')->first()->detalhes['alteracoes']['owner']);

        $velho = $this->tanque('V', 0, null);                                   // definir o primeiro dono é livre
        $this->putJson("/combustivel/tanks/{$velho->id}", ['nome' => 'V', 'owner' => 'FEM', 'capacidade' => 1000])->assertOk();
    }
}
