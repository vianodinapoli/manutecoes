<?php

namespace Tests\Feature;

use App\Models\Discharge;
use App\Models\DischargeEdit;
use App\Models\DischargeOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Editar um camião no tablet: tudo o que se registou, menos a assinatura. */
class DischargeEditApiTest extends TestCase
{
    use RefreshDatabase;

    private DischargeOperation $op;
    private int $alta;
    private int $baixa;
    private Discharge $camiao;
    private string $assinatura;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso discharges', 'web');
        foreach (['gestor', 'admin', 'utilizador', 'super-admin'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        $this->op = DischargeOperation::create(['navio' => 'N', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $this->alta  = $this->op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 50, 'quantidade' => 100])->id;
        $this->baixa = $this->op->items()->create(['nome' => 'Baixa', 'unidade' => 'saco', 'peso_unitario_kg' => 25, 'quantidade' => 100])->id;

        $this->assinatura = 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\nORIGINAL");
        $this->entrar('utilizador');
        $id = $this->postJson('/api/discharges', [
            'operation_id' => $this->op->id, 'data' => '2026-12-01', 'motorista' => 'M', 'matricula' => 'AAA-111',
            'transportadora' => 'T', 'numero_guia' => 'G1', 'tipo_atrelado' => 'normal',
            'items' => [$this->alta => 60], 'assinatura' => $this->assinatura,
        ])->assertCreated()->json('id');
        $this->camiao = Discharge::findOrFail($id);
    }

    private function entrar(string $cargo): User
    {
        $u = User::factory()->create()->assignRole($cargo);
        $u->givePermissionTo('acesso discharges');
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_gestor_edita_tudo_incluindo_data_e_quantidades_mas_nao_a_assinatura(): void
    {
        $this->entrar('gestor');
        $this->postJson("/api/discharges/{$this->camiao->id}/editar", [
            'data' => '2026-12-02', 'matricula' => 'BBB-222', 'motorista' => 'Outro', 'transportadora' => 'T2',
            'numero_guia' => 'G9', 'tipo_atrelado' => 'link', 'observacoes' => 'corrigido',
            'items' => [$this->alta => 80, $this->baixa => 10],
            'assinatura' => 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\nFALSA"),
        ])->assertOk()->assertJson(['alterado' => true]);

        $c = $this->camiao->fresh(['items', 'signature']);
        $this->assertSame('2026-12-02', $c->data->format('Y-m-d'));
        $this->assertSame(['BBB-222', 'Outro', 'T2', 'G9', 'link', 'corrigido'], [$c->matricula, $c->motorista, $c->transportadora, $c->numero_guia, $c->tipo_atrelado, $c->observacoes]);
        $this->assertSame(90, (int) $c->total_sacos);
        $this->assertEqualsWithDelta(80 * 50 + 10 * 25, (float) $c->peso_total_estimado, 0.001);
        $this->assertEqualsCanonicalizing([[$this->alta, 80.0], [$this->baixa, 10.0]], $c->items->map(fn ($l) => [$l->operation_item_id, (float) $l->quantidade])->all());
        $this->assertSame($this->assinatura, $c->signature->imagem);

        $h = DischargeEdit::sole()->alteracoes;
        $this->assertSame(['de' => 'Alta: 60', 'para' => 'Alta: 80 · Baixa: 10'], $h['quantidades']);
        $this->assertSame(['de' => '2026-12-01', 'para' => '2026-12-02'], $h['data']);
    }

    public function test_tirar_um_produto_e_passar_o_plano(): void
    {
        $this->entrar('admin');
        // corrigir para 100 de Alta cabe (os 60 deste camião não contam duas vezes)
        $this->postJson("/api/discharges/{$this->camiao->id}/editar", ['items' => [$this->alta => 100, $this->baixa => 0]])->assertOk();
        $this->assertSame(100, (int) $this->camiao->fresh()->total_sacos);

        $this->postJson("/api/discharges/{$this->camiao->id}/editar", ['items' => [$this->alta => 101]])
            ->assertStatus(422)->assertJsonValidationErrors("items.{$this->alta}");
        $this->postJson("/api/discharges/{$this->camiao->id}/editar", ['items' => [$this->alta => 0]])
            ->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(100, (int) $this->camiao->fresh()->total_sacos);
    }

    public function test_sem_mudancas_nao_regista_historico(): void
    {
        $this->entrar('gestor');
        $this->postJson("/api/discharges/{$this->camiao->id}/editar", ['data' => '2026-12-01', 'matricula' => 'AAA-111', 'items' => [$this->alta => 60]])
            ->assertOk()->assertJson(['alterado' => false]);
        $this->assertSame(0, DischargeEdit::count());
    }

    public function test_guia_repetida_e_utilizador_normal_sao_recusados(): void
    {
        $this->entrar('utilizador');
        $this->postJson("/api/discharges/{$this->camiao->id}/editar", ['motorista' => 'X'])->assertForbidden();

        Discharge::create(['operation_id' => $this->op->id, 'data' => '2026-12-01', 'motorista' => 'M', 'matricula' => 'Z',
            'transportadora' => 'T', 'numero_guia' => 'G2', 'status' => 'loaded']);
        $this->entrar('gestor');
        $this->postJson("/api/discharges/{$this->camiao->id}/editar", ['numero_guia' => 'G2'])
            ->assertStatus(422)->assertJsonValidationErrors('numero_guia');
    }

    public function test_detalhe_traz_data_observacoes_e_produto_de_cada_linha(): void
    {
        $this->entrar('gestor');
        $this->getJson("/api/discharges/{$this->camiao->id}")->assertOk()
            ->assertJsonPath('data_iso', '2026-12-01')
            ->assertJsonPath('items.0.operation_item_id', $this->alta);
    }
}
