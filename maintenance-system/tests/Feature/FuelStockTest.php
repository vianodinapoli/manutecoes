<?php

namespace Tests\Feature;

use App\Models\FuelEntry;
use App\Models\FuelLog;
use App\Models\Tank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FuelStockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Tank $tank;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        $this->user = User::factory()->create();
        $this->user->givePermissionTo('acesso combustivel');
        $this->tank = Tank::create(['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 1000, 'stock_atual' => 500]);
        $this->actingAs($this->user);
    }

    private function saida(array $extra = []): array
    {
        return $extra + ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'plate' => 'T1', 'start_counter' => 100, 'end_counter' => 200, 'company' => 'Nitro', 'km' => 1000];
    }

    private function stock(?Tank $t = null): float
    {
        return ($t ?? $this->tank)->fresh()->stock_atual;
    }

    public function test_saida_valida_desconta_o_stock(): void
    {
        $this->post('/combustivel', $this->saida())->assertSessionHasNoErrors();
        $this->assertSame(400.0, $this->stock());
        $this->assertSame(100, (int) FuelLog::first()->quantity);
    }

    public function test_saida_recusa_contadores_trocados_e_stock_insuficiente(): void
    {
        $this->post('/combustivel', $this->saida(['start_counter' => 500, 'end_counter' => 100]))->assertSessionHasErrors('end_counter');
        $this->post('/combustivel', $this->saida(['end_counter' => 90000]))->assertSessionHasErrors('end_counter');
        $this->assertSame(500.0, $this->stock());
        $this->assertSame(0, FuelLog::count());
    }

    public function test_entrada_recusa_acima_da_capacidade(): void
    {
        $this->post('/combustivel/entrada', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 501])->assertSessionHasErrors('quantity');
        $this->assertSame(0, FuelEntry::count());
        $this->post('/combustivel/entrada', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 500])->assertSessionHasNoErrors();
        $this->assertSame(1000.0, $this->stock());
    }

    public function test_tanque_ja_negativo_pode_ser_atestado(): void
    {
        $this->tank->update(['stock_atual' => -10]);
        $this->post('/combustivel/entrada', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 5])->assertSessionHasNoErrors();
        $this->assertSame(-5.0, $this->stock());
    }

    public function test_api_do_tablet_segue_as_mesmas_regras(): void
    {
        Sanctum::actingAs($this->user);
        $this->postJson('/api/fuel/saidas', $this->saida(['end_counter' => 5000]))->assertStatus(422);
        $this->postJson('/api/fuel/entradas', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 5000])->assertStatus(422);
        $this->assertSame(500.0, $this->stock());
        $this->postJson('/api/fuel/saidas', $this->saida())->assertCreated();
        $this->postJson('/api/fuel/entradas', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 50])->assertCreated();
        $this->assertSame(450.0, $this->stock());
    }

    public function test_editar_saida_valida_e_ajusta_o_tanque_certo(): void
    {
        $outro = Tank::create(['nome' => 'B', 'owner' => 'FEM', 'capacidade' => 1000, 'stock_atual' => 300]);
        $this->post('/combustivel', $this->saida());
        $id = FuelLog::first()->id;

        $this->putJson("/fuel-log/$id", ['plate' => 'T1', 'start_counter' => 0, 'end_counter' => -50])->assertStatus(422);
        $this->assertSame(400.0, $this->stock());

        // muda de tanque, e empresa vazia já não rebenta
        $this->putJson("/fuel-log/$id", ['plate' => 'T1', 'start_counter' => 0, 'end_counter' => 50, 'company' => '', 'tank_id' => $outro->id])->assertOk();
        $this->assertSame(500.0, $this->stock());
        $this->assertSame(250.0, $this->stock($outro));
        $this->assertSame('N/A', FuelLog::first()->company);

        // campos que não pertencem ao formulário são ignorados
        $this->putJson("/fuel-log/$id", ['plate' => 'T1', 'start_counter' => 0, 'end_counter' => 50, 'quantity' => 9999])->assertOk();
        $this->assertSame(50, (int) FuelLog::first()->quantity);
    }

    public function test_editar_entrada_usa_so_a_diferenca(): void
    {
        $this->post('/combustivel/entrada', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 500]);
        $id = FuelEntry::first()->id;
        $this->put("/fuel-entry/$id", ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 400])->assertSessionHasNoErrors();
        $this->assertSame(900.0, $this->stock());
    }

    public function test_eliminar_repoe_o_stock_e_recusa_deixar_negativo(): void
    {
        $this->post('/combustivel', $this->saida());
        $this->deleteJson('/fuel-log/' . FuelLog::first()->id)->assertOk();
        $this->assertSame(500.0, $this->stock());

        $this->post('/combustivel/entrada', ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'quantity' => 100]);
        $this->tank->update(['stock_atual' => 50]);
        $this->deleteJson('/fuel-entry/' . FuelEntry::first()->id)->assertStatus(422);
        $this->assertSame(1, FuelEntry::count());

        // movimento antigo sem tanque continua a poder ser eliminado
        $antigo = FuelEntry::create(['date' => '2026-01-01', 'quantity' => 10]);
        $this->deleteJson("/fuel-entry/{$antigo->id}")->assertOk();
    }

    public function test_dono_do_tanque_fica_gravado_e_a_divida_aparece(): void
    {
        $this->post('/combustivel/tanks/store', ['nome' => 'Z', 'owner' => 'FEM', 'capacidade' => 1000, 'stock_atual' => 500]);
        $z = Tank::where('nome', 'Z')->first();
        $this->assertSame('FEM', $z->owner);

        $this->post('/combustivel', $this->saida(['tank_id' => $z->id]));
        $this->post('/combustivel', $this->saida(['tank_id' => $z->id, 'company' => 'fem']));
        $this->get('/combustivel')->assertOk()->assertViewHas('saldosEmpresas', fn ($s) => array_keys($s) === ['nitro'] && $s['nitro']['divida'] === 100.0);

        // não devolve mais do que o ecrã mostra
        $dev = ['company' => 'Nitro', 'tank_id' => $z->id, 'date' => '2026-12-01'];
        $this->postJson('/combustivel/fuel-settlement', $dev + ['quantity' => 101])->assertStatus(422);
        $this->postJson('/combustivel/fuel-settlement', ['company' => 'fem'] + $dev + ['quantity' => 1])->assertStatus(422);
        $this->postJson('/combustivel/fuel-settlement', $dev + ['quantity' => 100])->assertOk()->assertJson(['nova_divida' => 0]);
        $this->assertSame(400.0, $this->stock($z));
    }

    public function test_portocargas_num_tanque_da_bymoze_fica_em_divida(): void
    {
        $by = Tank::create(['nome' => 'BY', 'owner' => 'Bymoze', 'capacidade' => 1000, 'stock_atual' => 900]);
        $this->post('/combustivel', $this->saida(['tank_id' => $by->id, 'company' => 'Portocargas']));
        $this->post('/combustivel', $this->saida(['tank_id' => $by->id, 'company' => ' PORTOCARGAS ']));
        $this->post('/combustivel', $this->saida(['tank_id' => $by->id, 'company' => 'BYMOZE']));
        $this->post('/combustivel', $this->saida(['tank_id' => $by->id, 'company' => '']));

        $s = $this->get('/combustivel')->assertOk()->viewData('saldosEmpresas');
        $this->assertSame(['portocargas'], array_keys($s));
        $this->assertSame(200.0, $s['portocargas']['divida']);
        $this->assertSame(['Bymoze'], array_column($s['portocargas']['credores'], 'nome'));

        $this->postJson('/combustivel/fuel-settlement', ['company' => 'portocargas', 'tank_id' => $by->id, 'date' => '2026-12-01', 'quantity' => 150])
            ->assertOk()->assertJson(['nova_divida' => 50]);
    }

    public function test_definir_dono_de_tanque_antigo_faz_aparecer_a_divida(): void
    {
        $t = Tank::create(['nome' => 'Velho', 'capacidade' => 1000, 'stock_atual' => 500]);
        $this->post('/combustivel', $this->saida(['tank_id' => $t->id]));
        $this->assertSame([], $this->get('/combustivel')->viewData('saldosEmpresas'));

        $this->put("/combustivel/tanks/{$t->id}", ['nome' => 'Velho', 'owner' => 'Bymoze', 'capacidade' => 1000])->assertSessionHasNoErrors();
        $this->assertArrayHasKey('nitro', $this->get('/combustivel')->viewData('saldosEmpresas'));
        $this->assertSame(400.0, $this->stock($t));

        $this->put("/combustivel/tanks/{$t->id}", ['nome' => 'A', 'owner' => 'X', 'capacidade' => 1000])->assertSessionHasErrors('nome');
        $this->put("/combustivel/tanks/{$t->id}", ['nome' => 'Velho', 'owner' => 'X', 'capacidade' => 10])->assertSessionHasErrors('capacidade');

        // nome repetido antigo não impede definir o dono
        $dup = Tank::create(['nome' => 'Velho', 'capacidade' => 10, 'stock_atual' => -5]);
        $this->put("/combustivel/tanks/{$dup->id}", ['nome' => 'Velho', 'owner' => 'FEM', 'capacidade' => 10])->assertSessionHasNoErrors();
    }

    public function test_lista_pagina_mas_totais_e_exportacoes_trazem_tudo(): void
    {
        for ($i = 0; $i < 60; $i++) {
            FuelLog::create(['tank_id' => $this->tank->id, 'date' => '2026-11-' . str_pad($i % 28 + 1, 2, '0', STR_PAD_LEFT), 'plate' => "P$i", 'company' => 'X<b>',
                'start_counter' => 0, 'end_counter' => 10, 'quantity' => 10, 'operator' => 'o', 'driver' => 'd']);
        }
        FuelEntry::create(['date' => '2026-11-01', 'quantity' => 100, 'supplier' => 'Petromoc', 'tank_id' => $this->tank->id]);

        $r = $this->get('/combustivel')->assertOk();
        $this->assertCount(25, $r->viewData('movimentos')->items());
        $this->assertSame(61, $r->viewData('contagemRegistos'));
        $this->assertSame(600.0, $r->viewData('totalConsumidoFiltro'));
        $this->assertSame('2026-11-28', $r->viewData('movimentos')->items()[0]->date);
        $this->get('/combustivel?page=3')->assertOk();

        $this->getJson('/combustivel/exportar/json')->assertOk()->assertJsonCount(61);
        $this->getJson('/combustivel/exportar/json?q=Petromoc')->assertJsonCount(1);
        $this->getJson('/combustivel/exportar/json?from_date=2026-11-28&to_date=2026-11-28')->assertJsonCount(2);
        $this->get('/combustivel?from_date=lixo&ordem=drop&page=1')->assertOk();

        $xlsx = $this->get('/combustivel/exportar/excel')->assertOk()->streamedContent();
        $f = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($f, $xlsx);
        $folha = \PhpOffice\PhpSpreadsheet\IOFactory::load($f)->getActiveSheet();
        unlink($f);
        $this->assertSame('TOTAL', $folha->getCell('A66')->getValue());
        $this->assertEquals(600, $folha->getCell('I66')->getCalculatedValue());
    }

    public function test_respostas_grandes_vao_comprimidas_so_a_quem_aceita(): void
    {
        $r = $this->get('/combustivel', ['Accept-Encoding' => 'gzip']);
        $this->assertSame('gzip', $r->headers->get('Content-Encoding'));
        $this->assertStringContainsString('</html>', gzdecode($r->getContent()));
        $this->assertNull($this->get('/combustivel', ['Accept-Encoding' => 'identity'])->headers->get('Content-Encoding'));

        Sanctum::actingAs($this->user);
        Tank::create(['nome' => str_repeat('x', 2000), 'capacidade' => 1, 'stock_atual' => 0]);
        $j = $this->get('/api/fuel', ['Accept-Encoding' => 'gzip']);
        $this->assertSame('gzip', $j->headers->get('Content-Encoding'));
        $this->assertArrayHasKey('tanques', json_decode(gzdecode($j->getContent()), true));
    }

    public function test_devolucao_abate_so_na_divida_ao_dono_do_tanque(): void
    {
        $by  = Tank::create(['nome' => 'BY', 'owner' => 'Bymoze', 'capacidade' => 1000, 'stock_atual' => 900]);
        $by2 = Tank::create(['nome' => 'BY2', 'owner' => 'BYMOZE', 'capacidade' => 1000, 'stock_atual' => 0]);
        $sem = Tank::create(['nome' => 'S', 'capacidade' => 1000, 'stock_atual' => 0]);
        $this->post('/combustivel', $this->saida(['tank_id' => $by->id, 'company' => 'Portocargas']));                          // 100 à Bymoze
        $this->post('/combustivel', $this->saida(['tank_id' => $this->tank->id, 'company' => 'Portocargas', 'end_counter' => 150])); // 50 à FEM
        $devolver = fn ($t, $l) => $this->postJson('/combustivel/fuel-settlement', ['company' => 'Portocargas', 'tank_id' => $t->id, 'date' => '2026-12-01', 'quantity' => $l]);

        $devolver($this->tank, 51)->assertStatus(422);   // à FEM só deve 50, apesar de dever 150 no total
        $devolver($sem, 1)->assertStatus(422);           // tanque sem dono não recebe devoluções
        $devolver($this->tank, 50)->assertOk()->assertJson(['nova_divida' => 0]);
        $devolver($by2, 30)->assertOk()->assertJson(['nova_divida' => 70]);  // outro tanque do mesmo dono

        $s = $this->get('/combustivel')->assertOk()->viewData('saldosEmpresas')['portocargas'];
        $this->assertSame(70.0, $s['divida']);
        $this->assertSame(70.0, $s['credores']['bymoze']['divida']);
        $this->assertSame(0.0, $s['credores']['fem']['divida']);
        $this->assertSame(80.0, $s['acertado']);
    }
}
