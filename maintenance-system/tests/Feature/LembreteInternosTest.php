<?php

namespace Tests\Feature;

use App\Models\MaterialPurchase;
use App\Models\MaterialPurchaseEvento;
use App\Models\User;
use App\Services\LembretePedidosInternos;
use App\Services\NotificacoesPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LembreteInternosTest extends TestCase
{
    use RefreshDatabase;

    private User $sa;
    private User $campo;
    private array $lembretes = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin', 'web');
        Permission::findOrCreate('acesso pedidos', 'web');
        $this->sa = User::factory()->create(['name' => 'Admin'])->assignRole('super-admin');
        $this->campo = User::factory()->create(['name' => 'Celso']);
        $this->mock(NotificacoesPush::class, function ($m) {
            $m->shouldReceive('lembrete')->andReturnUsing(function ($aparelhos, $titulo, $corpo, $url) { $this->lembretes[] = [$titulo, $corpo, $url]; return 1; });
            $m->shouldReceive('pedidoInterno');
        });
    }

    private function pedido(int $diasAtras, string $estado = 'Pendente'): MaterialPurchase
    {
        $c = MaterialPurchase::create(['user_id' => $this->campo->id, 'urgencia' => 'Alta', 'status' => $estado]);
        $c->items()->create(['item_name' => 'Filtro', 'quantity' => 2, 'destino' => 'Oficina']);
        $c->forceFill(['created_at' => now()->subDays($diasAtras)->subMinute()])->save();

        return $c;
    }

    public function test_lembrete_sai_uma_vez_por_dia_a_partir_das_8_e_so_com_pendentes_antigos(): void
    {
        $l = app(LembretePedidosInternos::class);
        $this->pedido(0);                        // de hoje: ainda não
        $this->pedido(5, 'Em processo');         // já está a ser tratado
        $this->assertSame(0, $l->enviarSeForHora(Carbon::parse('2026-12-02 09:00', 'Africa/Maputo')));

        $this->pedido(3);
        $this->pedido(1);
        $this->assertSame(0, $l->enviarSeForHora(Carbon::parse('2026-12-02 07:59', 'Africa/Maputo'))); // antes das 8
        $this->assertSame(2, $l->enviarSeForHora(Carbon::parse('2026-12-02 08:00', 'Africa/Maputo')));
        $this->assertSame(0, $l->enviarSeForHora(Carbon::parse('2026-12-02 15:00', 'Africa/Maputo'))); // já saiu hoje
        $this->assertSame(2, $l->enviarSeForHora(Carbon::parse('2026-12-03 08:10', 'Africa/Maputo'))); // amanhã sai outra vez
        $this->assertSame(['2 pedidos internos pendentes', 'O mais antigo tem 3 dias. Toque para ver e justificar.', '/pedidos-internos/pendentes'], $this->lembretes[0]);
        $this->assertCount(2, $this->lembretes);
    }

    public function test_janela_na_central_justificar_e_agora_nao(): void
    {
        $a = $this->pedido(2);
        $b = $this->pedido(4);
        $gestor = User::factory()->create()->givePermissionTo('acesso pedidos');

        $this->actingAs($gestor)->get('/compras')->assertOk()->assertDontSee('modalLembrete');   // só para super-admins
        $this->actingAs($this->sa)->get('/compras')->assertSee('modalLembrete')->assertSee('2 pedidos internos pendentes');

        $this->post('/compras/pendentes/justificar', ['justificacao' => [$a->id => '  À espera de cotação  ', $b->id => '']])
            ->assertRedirect()->assertSessionHas('success', 'Justificação guardada.');
        $e = MaterialPurchaseEvento::sole();
        $this->assertSame(['justificacao', 'À espera de cotação', 'Admin', ['dias' => 2]], [$e->tipo, $e->texto, $e->quem, $e->dados]);
        $this->get('/compras')->assertDontSee('modalLembrete'); // hoje já não aparece

        // a quem pediu, aparece na linha do tempo
        Permission::findOrCreate('pedidos internos tablet', 'web');
        Sanctum::actingAs($this->campo->givePermissionTo('pedidos internos tablet'));
        $this->getJson("/api/pedidos-internos/{$a->id}")->assertJsonPath('linha.1.tipo', 'justificacao')->assertJsonPath('linha.1.texto', 'À espera de cotação')
            ->assertJsonPath('pedidos', null)->assertJsonPath('novo', true);
    }

    public function test_tablet_lista_e_justifica_so_quem_trata_os_pedidos(): void
    {
        $a = $this->pedido(2);
        Sanctum::actingAs($this->sa);
        $this->getJson('/api/pedidos-internos/pendentes')->assertOk()->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.dias', 2)
            ->assertJsonPath('pedidos.0.artigos', ['2× Filtro']);
        $this->postJson("/api/pedidos-internos/{$a->id}/justificar", ['texto' => ''])->assertJsonValidationErrors('texto');
        $this->postJson("/api/pedidos-internos/{$a->id}/justificar", ['texto' => 'Sem fornecedor'])->assertCreated();
        $this->getJson('/api/pedidos-internos/pendentes')->assertJsonPath('pedidos.0.justificacao.texto', 'Sem fornecedor');
        $a->update(['status' => 'Aprovado']);
        $this->postJson("/api/pedidos-internos/{$a->id}/justificar", ['texto' => 'x'])->assertStatus(422);

        Sanctum::actingAs($this->campo);
        $this->getJson('/api/pedidos-internos/pendentes')->assertForbidden();
    }

    public function test_sem_a_tabela_a_central_continua_a_abrir(): void
    {
        $this->pedido(2);
        \Illuminate\Support\Facades\Schema::drop('lembretes');
        $this->actingAs($this->sa)->get('/compras')->assertOk();
        $this->get('/dashboard')->assertOk();
    }
}
