<?php

namespace Tests\Feature;

use App\Models\Discharge;
use App\Models\DischargeOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CamiaoCentralTest extends TestCase
{
    use RefreshDatabase;

    public function test_camiao_lancado_na_central_fica_concluido_sem_os_4_tempos(): void
    {
        Permission::findOrCreate('acesso discharges', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $op = DischargeOperation::create(['navio' => 'N', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $item = $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 50, 'quantidade' => 1000]);

        // sem assinatura e sem pesos
        $this->actingAs($u)->post(route('discharges.store'), [
            'operation_id' => $op->id, 'data' => '2026-12-05', 'motorista' => 'João Mavie', 'matricula' => 'AAA-111',
            'transportadora' => 'T', 'numero_guia' => 'G-C1', 'tipo_atrelado' => 'normal', 'items' => [$item->id => 20],
        ])->assertRedirect(route('operations.show', $op))->assertSessionHasNoErrors();

        $d = Discharge::with('items')->sole();
        $this->assertSame('confirmed', $d->status);
        $this->assertTrue($d->lancado_central);
        $this->assertNotNull($d->carregado_em);          // ① hora do registo na Central
        $this->assertNull($d->saiu_porto_em);
        $this->assertNull($d->chegou_balanca_em);
        $this->assertNull($d->saiu_descarga_em);
        $this->assertEquals(20, $d->items->first()->quantidade_confirmada);
        $this->assertFalse($d->hasDivergence());
        $this->assertNull($d->signature);

        // com pesos: líquido calculado; pesos ao contrário são recusados
        $this->post(route('discharges.store'), [
            'operation_id' => $op->id, 'data' => '2026-12-05', 'motorista' => 'M', 'matricula' => 'B',
            'transportadora' => 'T', 'numero_guia' => 'G-C2', 'tipo_atrelado' => 'normal', 'items' => [$item->id => 10],
            'peso_bruto' => 30000, 'tara' => 14000,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(16000, Discharge::where('numero_guia', 'G-C2')->value('peso_liquido'));

        $this->post(route('discharges.store'), [
            'operation_id' => $op->id, 'data' => '2026-12-05', 'motorista' => 'M', 'matricula' => 'C',
            'transportadora' => 'T', 'numero_guia' => 'G-C3', 'tipo_atrelado' => 'normal', 'items' => [$item->id => 10],
            'peso_bruto' => 1000, 'tara' => 2000,
        ])->assertSessionHasErrors('peso_bruto');

        // a nota aparece na operação e no tablet
        $this->get(route('operations.show', $op))->assertOk()->assertSee('Lançado da central');
        $this->getJson("/api/operations/{$op->id}/discharges")->assertOk()->assertJsonPath('data.0.lancado_central', true);
    }

    public function test_relatorios_pdf_e_excel_trazem_todos_os_dados(): void
    {
        Permission::findOrCreate('acesso discharges', 'web');
        $u = User::factory()->create(['name' => 'Ana Central']);
        $u->givePermissionTo('acesso discharges');
        $op = DischargeOperation::create(['navio' => 'NAVIO X', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 100, 'started_at' => now()]);
        $item = $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 50, 'quantidade' => 1000]);

        foreach ([['G-1', 'BOBBY'], ['G-2', 'Bobby ']] as [$guia, $tp]) {
            $this->actingAs($u)->post(route('discharges.store'), [
                'operation_id' => $op->id, 'data' => '2026-12-05', 'motorista' => 'M', 'matricula' => 'MAT-' . $guia,
                'transportadora' => $tp, 'numero_guia' => $guia, 'tipo_atrelado' => 'normal', 'items' => [$item->id => 10],
                'peso_bruto' => 20000, 'tara' => 10000,
            ])->assertSessionHasNoErrors();
        }

        // os 4 tempos só entram quando se pede
        $this->get(route('operations.report', $op))->assertOk()
            ->assertDontSee('Os 4 tempos de cada camião</h2>', false)
            ->assertDontSee('<h2><span>8</span>Legenda', false)
            ->assertSee('O que quer incluir no relatório?');
        $this->get(route('operations.report', ['operation' => $op, 'tempos' => 1, 'legenda' => 1]))->assertOk()
            ->assertSee('Os 4 tempos de cada camião')
            ->assertDontSee('não passou pelos 4 tempos')
            ->assertSee('Lançados da central:')
            ->assertSee('Legenda')
            ->assertSee('Reg.: Ana Central');

        $semTempos = $this->get(route('operations.report', ['operation' => $op, 'formato' => 'xlsx']))->assertOk();
        $f0 = tempnam(sys_get_temp_dir(), 'rel') . '.xlsx';
        file_put_contents($f0, $semTempos->streamedContent());
        $folhas0 = \PhpOffice\PhpSpreadsheet\IOFactory::load($f0)->getSheetNames();
        $this->assertNotContains('Tempos', $folhas0);
        $this->assertNotContains('Legenda', $folhas0);
        @unlink($f0);

        $r = $this->get(route('operations.report', ['operation' => $op, 'formato' => 'xlsx', 'tempos' => 1, 'legenda' => 1]))->assertOk();
        $f = tempnam(sys_get_temp_dir(), 'rel') . '.xlsx';
        file_put_contents($f, $r->streamedContent());
        $x = \PhpOffice\PhpSpreadsheet\IOFactory::load($f);
        @unlink($f);

        $this->assertSame(['Resumo', 'Produtos', 'Transportadoras', 'Camiões', 'Tempos', 'Atrasos e divergências', 'Histórico', 'Legenda'], $x->getSheetNames());
        $cab = $x->getSheetByName('Camiões')->rangeToArray('A4:AH4')[0];
        $this->assertNotContains('Assinado', $cab);
        foreach (['Origem', 'Registado por', 'Alta · porto (sacos)', 'Alta · balança (sacos)', 'Confirmado por', 'Local de descarga'] as $c) {
            $this->assertContains($c, $cab);
        }
        $this->assertSame('Lançado da central', $x->getSheetByName('Camiões')->getCell('J5')->getValue());
        // a mesma transportadora com maiúsculas diferentes conta como uma só
        $this->assertSame(2, $x->getSheetByName('Transportadoras')->getCell('C5')->getValue());
        $this->assertNull($x->getSheetByName('Transportadoras')->getCell('A6')->getValue() === 'Bobby' ? 'duplicada' : null);
    }

    public function test_lancado_na_central_com_peso_cheio_fica_a_pesar_e_regista_as_horas(): void
    {
        Permission::findOrCreate('acesso discharges', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $op = DischargeOperation::create(['navio' => 'N', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $item = $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 50, 'quantidade' => 1000]);

        $this->travelTo(now()->setTime(10, 0));
        $this->actingAs($u)->post(route('discharges.store'), [
            'operation_id' => $op->id, 'data' => '2026-12-07', 'motorista' => 'M', 'matricula' => 'AAA-1',
            'transportadora' => 'T', 'numero_guia' => 'G-P1', 'tipo_atrelado' => 'normal', 'items' => [$item->id => 20],
            'peso_bruto' => 40000,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'a pesar'));

        $d = Discharge::sole();
        $this->assertSame('weighing', $d->status);
        $this->assertNull($d->confirmado_por);
        $this->assertNull($d->peso_liquido);
        $this->assertEquals(now(), $d->carregado_em);
        $this->assertNull($d->saiu_porto_em);
        $this->assertEquals(now(), $d->chegou_balanca_em);
        $this->assertSame($u->id, $d->chegou_balanca_por);
        $this->assertNull($d->saiu_descarga_em);

        // pesar vazio mais tarde: ④ com a hora do servidor, concluído
        $this->travel(25)->minutes();
        $this->patch(route('discharges.confirm', $d), ['tara' => 15000])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('confirmed', $d->status);
        $this->assertEquals(25000, $d->peso_liquido);
        $this->assertEquals(now(), $d->saiu_descarga_em);
        $this->assertNull($d->saiu_porto_em);
        $this->assertSame(25, $d->cicloMinutos());
    }

    public function test_lancado_na_central_com_os_dois_pesos_regista_as_tres_horas(): void
    {
        Permission::findOrCreate('acesso discharges', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $op = DischargeOperation::create(['navio' => 'N', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $item = $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 50, 'quantidade' => 1000]);

        $this->actingAs($u)->post(route('discharges.store'), [
            'operation_id' => $op->id, 'data' => '2026-12-07', 'motorista' => 'M', 'matricula' => 'AAA-2',
            'transportadora' => 'T', 'numero_guia' => 'G-P2', 'tipo_atrelado' => 'normal', 'items' => [$item->id => 20],
            'peso_bruto' => 40000, 'tara' => 15000, 'ticket_balanca' => ' TB-7781 ',
        ])->assertSessionHasNoErrors();

        $d = Discharge::sole();
        $this->assertSame('confirmed', $d->status);
        $this->assertSame('TB-7781', $d->ticket_balanca);
        $this->get(route('discharges.ticket', $d))->assertOk()->assertSee('TB-7781');
        $this->getJson("/api/operations/{$op->id}/discharges")->assertJsonPath('data.0.ticket_balanca', 'TB-7781');
        $this->assertNotNull($d->carregado_em);
        $this->assertNotNull($d->chegou_balanca_em);
        $this->assertNotNull($d->saiu_descarga_em);
        $this->assertNull($d->saiu_porto_em);
    }
}
