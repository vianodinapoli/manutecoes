<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardDescargasController;
use App\Models\Discharge;
use App\Models\DischargeOperation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DischargeApiTest extends TestCase
{
    use RefreshDatabase;

    private DischargeOperation $op;
    private int $itemId;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso discharges', 'web');
        $this->op = DischargeOperation::create(['navio' => 'N', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $this->itemId = $this->op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1000, 'quantidade' => 1000])->id;
    }

    private function entrar(bool $comPermissao): void
    {
        $u = User::factory()->create();
        if ($comPermissao) {
            $u->givePermissionTo('acesso discharges');
        }
        Sanctum::actingAs($u);
    }

    private function camiao(string $guia, ?string $uuid = null): array
    {
        return [
            'operation_id' => $this->op->id, 'data' => '2026-12-01', 'motorista' => 'M', 'matricula' => 'X',
            'transportadora' => 'T', 'numero_guia' => $guia, 'tipo_atrelado' => 'normal',
            'items' => [$this->itemId => 10], 'client_uuid' => $uuid,
            'assinatura' => 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n"),
        ];
    }

    public function test_sem_permissao_nao_ve_nem_regista(): void
    {
        $this->entrar(false);
        $id = $this->op->id;
        foreach (['operations', "operations/$id", "operations/$id/discharges", "operations/$id/carta-nova", 'contentores', "operations/$id/reports/confirmed"] as $u) {
            $this->getJson("/api/$u")->assertForbidden();
        }
        $this->postJson('/api/discharges', $this->camiao('G1'))->assertForbidden();
        $this->assertSame(0, Discharge::count());
    }

    public function test_com_permissao_regista_e_ve_a_lista(): void
    {
        $this->entrar(true);
        $this->postJson('/api/discharges', $this->camiao('G1'))->assertCreated();
        $this->getJson('/api/operations')->assertOk();
        $this->getJson("/api/operations/{$this->op->id}/discharges")->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_reenvio_com_o_mesmo_uuid_nao_duplica(): void
    {
        $this->entrar(true);
        $uuid = '11111111-1111-4111-8111-11111111111a';
        $id = $this->postJson('/api/discharges', $this->camiao('G1', $uuid))->assertCreated()->json('id');
        $this->postJson('/api/discharges', $this->camiao('G1', strtoupper($uuid)))
            ->assertOk()->assertJson(['id' => $id, 'duplicado' => true]);
        $this->assertSame(1, Discharge::count());
        $this->assertSame($uuid, Discharge::first()->client_uuid);

        // a mesma guia noutro registo continua a ser recusada
        $this->postJson('/api/discharges', $this->camiao('G1', '22222222-2222-4222-8222-222222222222'))->assertStatus(422);
        $this->postJson('/api/discharges', $this->camiao('G2', 'nao-e-uuid'))->assertStatus(422);
    }

    public function test_dashboard_so_conta_confirmados_como_recebidos(): void
    {
        $this->entrar(true);
        foreach (['loaded', 'in_transit', 'weighing', 'confirmed'] as $i => $estado) {
            $this->postJson('/api/discharges', $this->camiao("G$i"));
            Discharge::where('numero_guia', "G$i")->update(['status' => $estado]);
        }
        $v = app(DashboardDescargasController::class)->index()->getData();
        $this->assertEquals(10, $v['recebidoAtivas']);
        $this->assertEquals(30, $v['transitoAtivas']);
        $this->assertSame(1, $v['camioesAtivas']);
    }

    public function test_alertas_de_atraso_usam_hora_de_maputo_e_limites_da_config(): void
    {
        $this->entrar(true);
        $this->postJson('/api/discharges', $this->camiao('G1'));
        $saida = now('Africa/Maputo')->subMinutes(90);
        Discharge::query()->update(['status' => 'in_transit', 'saiu_porto_em' => null, 'data' => $saida->toDateString() . ' 00:00:00', 'hora_saida_porto' => $saida->format('H:i')]);

        $d = Discharge::first();
        $this->assertEqualsWithDelta(90, $d->atrasoMinutos(), 1);
        $this->assertSame('danger', $d->nivelAtraso());

        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $this->actingAs($u, 'web');
        $r = $this->get('/operations')->assertOk();
        $op = $r->viewData('operations')->first();
        $this->assertEqualsWithDelta(90, $op->pendente_desde->diffInMinutes(now()), 1.1);
        $r->assertSee('alert-danger');
        $this->get("/operations/{$this->op->id}")->assertOk()->assertSee('class="sla-danger"', false);
    }

    public function test_carregado_e_a_pesar_contam_como_por_confirmar(): void
    {
        $this->entrar(true);
        $this->postJson('/api/discharges', $this->camiao('G1'));
        $this->postJson('/api/discharges', $this->camiao('G2'));
        Discharge::where('numero_guia', 'G2')->update(['status' => 'weighing']);

        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $this->actingAs($u, 'web');
        $this->get('/operations')->assertOk()->assertSee('2 por confirmar')->assertDontSee('Tudo confirmado');
        $this->get("/operations/{$this->op->id}/relatorio")->assertOk()->assertSee('A pesar')->assertViewHas('resumo', fn ($x) => $x['por_confirmar'] === 2);
        $this->get("/operations/{$this->op->id}/relatorio-cargas?st=loaded")->assertOk()->assertSee('Carregado');
    }

    public function test_sinal_so_muda_com_a_propria_operacao(): void
    {
        $outra = DischargeOperation::create(['navio' => 'O', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $this->entrar(true);
        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $this->actingAs($u, 'web');
        $s = fn ($q = '') => $this->getJson("/operations/sinal$q")->json('s');
        [$a, $b, $geral] = [$s("?operacao={$this->op->id}"), $s("?operacao={$outra->id}"), $s()];
        Discharge::create(['operation_id' => $this->op->id, 'data' => '2026-12-01', 'motorista' => 'm', 'matricula' => 'x', 'transportadora' => 't', 'numero_guia' => 'S', 'status' => 'loaded']);
        $this->assertNotSame($a, $s("?operacao={$this->op->id}"));
        $this->assertSame($b, $s("?operacao={$outra->id}"));
        $this->assertNotSame($geral, $s());
    }
}
