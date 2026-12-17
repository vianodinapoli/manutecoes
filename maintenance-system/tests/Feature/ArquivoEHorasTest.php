<?php

namespace Tests\Feature;

use App\Models\Discharge;
use App\Models\DischargeOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ArquivoEHorasTest extends TestCase
{
    use RefreshDatabase;

    private function central(): array
    {
        Permission::findOrCreate('acesso discharges', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $op = DischargeOperation::create(['navio' => 'N', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0, 'started_at' => now()]);
        $item = $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 50, 'quantidade' => 1000]);

        return [$u, $op, $item];
    }

    private function lancar(User $u, DischargeOperation $op, $item, string $guia, array $pesos): Discharge
    {
        $this->actingAs($u)->post(route('discharges.store'), [
            'operation_id' => $op->id, 'data' => '2026-12-05', 'motorista' => 'M', 'matricula' => 'MAT-' . $guia,
            'transportadora' => 'T', 'numero_guia' => $guia, 'tipo_atrelado' => 'normal', 'items' => [$item->id => 10],
        ] + $pesos)->assertSessionHasNoErrors();

        return Discharge::where('numero_guia', $guia)->sole();
    }

    public function test_camiao_a_pesar_bloqueia_o_arquivo(): void
    {
        [$u, $op, $item] = $this->central();
        $d = $this->lancar($u, $op, $item, 'G-1', ['peso_bruto' => 30000]);
        $this->assertSame('weighing', $d->status);

        $this->patch(route('operations.archiveOperation', $op))
            ->assertSessionHasErrors(['archive' => 'Existem 1 camião(ões) por confirmar na balança (1 a pesar). Confirme-os antes de arquivar.']);
        $this->assertSame('active', $op->fresh()->status);

        // com os dois pesos já se pode arquivar
        $d->update(['tara' => 14000, 'peso_liquido' => 16000, 'status' => 'confirmed']);
        $this->patch(route('operations.archiveOperation', $op))->assertSessionHasNoErrors();
        $this->assertSame('archived', $op->fresh()->status);
    }

    public function test_ticket_e_relatorio_de_cargas_mostram_a_hora_de_maputo(): void
    {
        // 18:17 UTC = 20:17 em Maputo
        Carbon::setTestNow(Carbon::parse('2026-12-05 18:17:00', 'UTC'));
        [$u, $op, $item] = $this->central();
        $d = $this->lancar($u, $op, $item, 'G-2', ['peso_bruto' => 30000, 'tara' => 14000]);

        $this->get(route('discharges.ticket', $d))->assertOk()
            ->assertSee('05/12/2026 20:17')
            ->assertDontSee('05/12/2026 18:17');

        $this->get(route('operations.report.cargas', $op))->assertOk()
            ->assertSee('05/12/2026 20:17')
            ->assertDontSee('05/12/2026 18:17');

        Carbon::setTestNow();
    }
}
