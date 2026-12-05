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
        $this->assertNull($d->carregado_em);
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
}
