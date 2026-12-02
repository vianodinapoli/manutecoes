<?php

namespace Tests\Feature;

use App\Models\MaterialPurchase;
use App\Models\MaterialPurchaseEvento;
use App\Models\User;
use App\Services\PedidosInternos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PedidosInternosTest extends TestCase
{
    use RefreshDatabase;

    private User $campo;
    private User $central;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['pedidos internos tablet', 'acesso pedidos'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $this->campo = User::factory()->create(['name' => 'Celso'])->givePermissionTo('pedidos internos tablet');
        $this->central = User::factory()->create(['name' => 'Compras'])->givePermissionTo('acesso pedidos');
    }

    private function dados(array $x = []): array
    {
        return $x + ['urgencia' => 'Alta', 'description' => 'Para a grua', 'items' => [
            ['name' => 'Filtro de óleo', 'quantity' => 2, 'destino' => 'Oficina'], ['name' => '<b>Luvas</b>', 'quantity' => 10, 'destino' => 'Armazém'],
        ]];
    }

    private function pedir(array $x = []): MaterialPurchase
    {
        Sanctum::actingAs($this->campo);

        return MaterialPurchase::findOrFail($this->postJson('/api/pedidos-internos', $this->dados($x))->assertCreated()->json('pedido.id'));
    }

    public function test_pedir_ver_os_seus_e_a_central_ve_na_lista(): void
    {
        $c = $this->pedir();
        $this->assertSame(['Pendente', 'Alta', 2, 'criado'], [$c->status, $c->urgencia, $c->items()->count(), MaterialPurchaseEvento::sole()->tipo]);
        $this->getJson('/api/pedidos-internos')->assertOk()->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.artigos.1.nome', '<b>Luvas</b>')
            ->assertJsonPath('pedidos.0.novo', false)->assertJsonPath('destinos', ['Armazém', 'Oficina']);

        $outro = User::factory()->create()->givePermissionTo('pedidos internos tablet');
        Sanctum::actingAs($outro);
        $this->getJson('/api/pedidos-internos')->assertJsonCount(0, 'pedidos');
        $this->getJson("/api/pedidos-internos/{$c->id}")->assertForbidden();
        $this->postJson("/api/pedidos-internos/{$c->id}/mensagens", ['texto' => 'olá'])->assertForbidden();

        $this->actingAs($this->central)->get('/compras')->assertOk()->assertSee('Filtro de óleo')->assertDontSee('<b>Luvas</b>', false);
    }

    public function test_central_e_super_admin_veem_os_pedidos_de_todos_por_separador(): void
    {
        $pendente = $this->pedir();
        $emCurso = $this->pedir();
        $recusado = $this->pedir();
        $feito = $this->pedir();
        $emCurso->update(['status' => 'Em processo']);
        $recusado->update(['status' => 'Rejeitado']);
        $feito->update(['status' => 'Finalizado']);
        $emCurso->items()->first()->update(['item_status' => 'purchased']);

        // Quem só faz pedidos não vê os dos outros
        $this->getJson('/api/pedidos-internos/todos')->assertForbidden();

        \Spatie\Permission\Models\Role::findOrCreate('super-admin', 'web');
        $super = User::factory()->create(['name' => 'Chefe'])->assignRole('super-admin');
        foreach ([$this->central, $super] as $u) {
            Sanctum::actingAs($u);
            $this->getJson('/api/pedidos-internos/todos?grupo=todos')->assertOk()->assertJsonCount(4, 'pedidos')
                ->assertJsonPath('contagens', ['pendentes' => 1, 'andamento' => 1, 'recusados' => 1, 'resolvidos' => 1, 'todos' => 4])
                ->assertJsonPath('pedidos.0.pedido_por', 'Celso');
            foreach (['pendentes' => $pendente, 'andamento' => $emCurso, 'recusados' => $recusado, 'resolvidos' => $feito] as $g => $c) {
                $this->getJson("/api/pedidos-internos/todos?grupo={$g}")->assertOk()->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.id', $c->id);
            }
        }
        $this->getJson('/api/pedidos-internos/todos?grupo=andamento')
            ->assertJsonPath('pedidos.0.artigos.0.estado', 'purchased')->assertJsonPath('pedidos.0.resumo.comprados', 1);
        $this->getJson('/api/pedidos-internos/todos?grupo=xpto')->assertJsonValidationErrors('grupo');
    }

    public function test_validacao_reenvio_sem_rede_e_sem_permissao(): void
    {
        Sanctum::actingAs($this->campo);
        $this->postJson('/api/pedidos-internos', ['urgencia' => 'Urgentíssimo', 'items' => [['name' => '', 'quantity' => 0]]])
            ->assertJsonValidationErrors(['urgencia', 'items.0.name', 'items.0.quantity', 'items.0.destino']);
        $u = '22222222-2222-4222-8222-222222222222';
        $this->postJson('/api/pedidos-internos', $this->dados(['client_uuid' => $u]))->assertCreated();
        $this->postJson('/api/pedidos-internos', $this->dados(['client_uuid' => strtoupper($u)]))->assertOk()->assertJson(['duplicado' => true]);
        $this->assertSame(1, MaterialPurchase::count());

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/pedidos-internos', $this->dados())->assertForbidden();
        $this->getJson('/api/pedidos-internos')->assertForbidden();
    }

    public function test_linha_do_tempo_conversa_e_o_que_e_novo_para_cada_lado(): void
    {
        $c = $this->pedir();
        $item = $c->items()->first();
        $this->postJson("/api/pedidos-internos/{$c->id}/mensagens", ['texto' => '  É urgente, a grua parou.  '])->assertCreated();
        $this->postJson("/api/pedidos-internos/{$c->id}/mensagens", ['texto' => ''])->assertJsonValidationErrors('texto');

        // a central vê a mensagem como nova até abrir a conversa
        $this->actingAs($this->central);
        $this->get('/compras')->assertViewHas('porLer', [$c->id]);
        $this->getJson("/compras/{$c->id}/conversa")->assertOk()->assertJsonPath('linha.1.texto', 'É urgente, a grua parou.')->assertJsonPath('linha.1.do_pedinte', true);
        $this->get('/compras')->assertViewHas('porLer', []);

        $this->patch("/compras/{$c->id}/status", ['status' => 'Em processo'])->assertRedirect();
        $this->patch("/compras/{$c->id}/status", ['status' => 'Em processo']); // sem mudança, sem passo novo
        $this->patchJson("/compras/items/{$item->id}/status", ['item_status' => 'purchased'])->assertOk();
        $this->postJson("/compras/{$c->id}/mensagens", ['texto' => 'Chega amanhã.'])->assertCreated();

        Sanctum::actingAs($this->campo);
        $this->getJson('/api/pedidos-internos')->assertJsonPath('pedidos.0.novo', true)->assertJsonPath('pedidos.0.estado', 'Em processo')
            ->assertJsonPath('pedidos.0.resumo.comprados', 1)->assertJsonPath('pedidos.0.ultima_mensagem.texto', 'Chega amanhã.');
        $r = $this->getJson("/api/pedidos-internos/{$c->id}")->assertOk()->json();
        $this->assertSame(['criado', 'mensagem', 'estado', 'item', 'mensagem'], array_column($r['linha'], 'tipo'));
        $this->assertSame(['de' => 'Pendente', 'para' => 'Em processo'], $r['linha'][2]['dados']);
        $this->assertSame(['artigo' => 'Filtro de óleo', 'para' => 'Comprado'], $r['linha'][3]['dados']);
        $this->assertSame([true, false, 'Compras'], [$r['linha'][1]['eu'], $r['linha'][4]['eu'], $r['linha'][4]['quem']]);
        $this->getJson('/api/pedidos-internos')->assertJsonPath('pedidos.0.novo', false); // já viu
    }

    public function test_pedidos_antigos_mostram_o_que_se_sabe(): void
    {
        $c = MaterialPurchase::create(['user_id' => $this->campo->id, 'urgencia' => 'Normal', 'status' => 'Aprovado', 'status_updated_by' => 'Ana']);
        $c->items()->create(['item_name' => 'X', 'quantity' => 1, 'destino' => 'Y']);
        Sanctum::actingAs($this->campo);
        $l = $this->getJson("/api/pedidos-internos/{$c->id}")->assertOk()->json('linha');
        $this->assertSame([['criado', 'Celso'], ['estado', 'Ana']], array_map(fn ($e) => [$e['tipo'], $e['quem']], $l));
    }

    public function test_criar_e_editar_na_central_ficam_na_linha(): void
    {
        $this->actingAs($this->central)->post('/compras', ['urgencia' => 'Normal', 'items' => [['name' => 'A', 'quantity' => 1, 'destino' => 'B']]])->assertRedirect();
        $c = MaterialPurchase::sole();
        $this->put("/compras/{$c->id}", ['urgencia' => 'Alta', 'items' => [['name' => 'A', 'quantity' => 2, 'destino' => 'B']]])->assertRedirect();
        $this->assertSame(['criado', 'editado'], MaterialPurchaseEvento::pluck('tipo')->all());
        $this->getJson("/compras/{$c->id}/conversa")->assertJsonPath('linha.0.quem', 'Compras');
        $this->actingAs($this->campo)->getJson("/compras/{$c->id}/conversa")->assertForbidden();
    }

    public function test_cada_passo_avisa_quem_pediu_super_admins_participantes_e_escolhidos_menos_quem_fez(): void
    {
        \Spatie\Permission\Models\Role::findOrCreate('super-admin', 'web');
        $sa = User::factory()->create(['name' => 'Admin'])->assignRole('super-admin');
        $outra = User::factory()->create(['name' => 'Ana Compras'])->givePermissionTo('acesso pedidos');
        $fora = User::factory()->create(['name' => 'Fora']);
        $avisos = [];
        $this->mock(\App\Services\NotificacoesPush::class, function ($m) use (&$avisos) {
            $m->shouldReceive('pedidoInterno')->andReturnUsing(function ($c, $ev) use (&$avisos) {
                $e = MaterialPurchaseEvento::find($ev);
                // (nos testes, o que corre depois da resposta repete-se a cada pedido: conta-se uma vez por passo)
                $avisos[$ev] ??= [$e->tipo, User::whereIn('id', PedidosInternos::destinatarios($c, $e->user_id))->orderBy('name')->pluck('name')->all()];
            });
        });

        // ao pedir, escolhe avisar a Ana (e não quem não pode ver o pedido)
        Sanctum::actingAs($this->campo);
        $this->getJson('/api/pedidos-internos/pessoas')->assertOk()->assertJsonCount(3, 'pessoas')->assertJsonMissing(['name' => 'Fora']);
        $id = $this->postJson('/api/pedidos-internos', $this->dados(['avisar' => [$outra->id, $fora->id]]))->assertCreated()->json('pedido.id');
        $c = MaterialPurchase::find($id);
        $this->assertSame([['criado', ['Admin', 'Ana Compras']]], array_values($avisos));

        // a central responde: passa a seguir o pedido; quem pediu, os super-admins e a Ana são avisados
        $this->actingAs($this->central);
        $this->patch("/compras/{$id}/status", ['status' => 'Aprovado']);
        $this->postJson("/compras/{$id}/mensagens", ['texto' => 'Aprovado.'])->assertCreated();
        Sanctum::actingAs($this->campo);
        $this->postJson("/api/pedidos-internos/{$id}/mensagens", ['texto' => 'Obrigado'])->assertCreated();
        // a Ana também escreve, a partir do tablet
        Sanctum::actingAs($outra);
        $this->getJson("/api/pedidos-internos/{$id}")->assertOk()->assertJsonPath('meu', false);
        $this->postJson("/api/pedidos-internos/{$id}/mensagens", ['texto' => 'Eu levo-o.', 'avisar' => [$sa->id]])->assertCreated();

        $this->assertSame([
            ['criado', ['Admin', 'Ana Compras']],
            ['estado', ['Admin', 'Ana Compras', 'Celso']],
            ['mensagem', ['Admin', 'Ana Compras', 'Celso']],
            ['mensagem', ['Admin', 'Ana Compras', 'Compras']],
            ['mensagem', ['Admin', 'Celso', 'Compras']],
        ], array_values($avisos));
        $this->assertSame(['avisados' => ['Admin']], MaterialPurchaseEvento::latest('id')->first()->dados);
        $this->assertEqualsCanonicalizing([$outra->id, $this->central->id, $sa->id], $c->seguidores()->pluck('users.id')->all());
    }

    public function test_primeiro_artigo_comprado_poe_o_pedido_em_processo_e_avisa_uma_vez(): void
    {
        $avisos = [];
        $this->mock(\App\Services\NotificacoesPush::class, function ($m) use (&$avisos) {
            $m->shouldReceive('pedidoInterno')->andReturnUsing(function ($c, $ev) use (&$avisos) { $avisos[$ev] = MaterialPurchaseEvento::find($ev)->tipo; });
        });
        $c = $this->pedir();
        [$a, $b] = $c->items()->orderBy('id')->get()->all();
        $this->actingAs($this->central);

        $this->patchJson("/compras/items/{$a->id}/status", ['item_status' => 'rejected'])->assertJsonPath('estado', 'Pendente');
        $this->patchJson("/compras/items/{$b->id}/status", ['item_status' => 'purchased'])->assertOk()
            ->assertJsonPath('estado', 'Em processo')->assertJsonPath('estado_por', 'Compras')->assertJsonPath('pedido_id', $c->id);
        $this->assertSame(['Em processo', 'Compras'], [$c->fresh()->status, $c->fresh()->status_updated_by]);
        $ultimo = MaterialPurchaseEvento::latest('id')->first();
        $this->assertSame(['de' => 'Pendente', 'para' => 'Em processo', 'artigo' => '<b>Luvas</b>'], $ultimo->dados);
        // um aviso por passo: o pedido, o "recusado" e o "comprado + Em processo" (não um a mais)
        $this->assertSame(['criado', 'item', 'estado'], array_values($avisos));

        // já em processo, aprovado de novo à mão, ou finalizado: só o "Pendente" e o "Aprovado" mudam sozinhos
        $this->patchJson("/compras/items/{$b->id}/status", ['item_status' => null]);
        $c->update(['status' => 'Finalizado']);
        $this->patchJson("/compras/items/{$b->id}/status", ['item_status' => 'purchased'])->assertJsonPath('estado', 'Finalizado');
        $c->update(['status' => 'Aprovado']);
        $this->patchJson("/compras/items/{$a->id}/status", ['item_status' => 'purchased'])->assertJsonPath('estado', 'Em processo');
    }

    public function test_cada_compra_ou_nao_compra_avisa_com_o_artigo_e_fica_no_telemovel(): void
    {
        $c = $this->pedir();
        [$a, $b] = $c->items()->orderBy('id')->get()->all();
        config(['webpush.public_key' => 'p', 'webpush.private_key' => 'k']);
        \App\Models\PushSubscription::create(['user_id' => $this->campo->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/x', 'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/x'), 'p256dh' => 'a', 'auth' => 'b']);
        $enviados = [];
        $cliente = \Mockery::mock(\Minishlink\WebPush\WebPush::class);
        $cliente->shouldReceive('queueNotification')->andReturnUsing(function ($s, $json) use (&$enviados) { $enviados[] = json_decode($json, true); });
        $cliente->shouldReceive('flush')->andReturn([]);
        $push = new class($cliente) extends \App\Services\NotificacoesPush {
            public function __construct(private $c) {}
            protected function cliente(): \Minishlink\WebPush\WebPush { return $this->c; }
        };
        $this->actingAs($this->central);
        $passo = function (int $item, ?string $estado) use ($c, $push) {
            $this->patchJson("/compras/items/{$item}/status", ['item_status' => $estado])->assertOk();
            $push->pedidoInterno($c, MaterialPurchaseEvento::latest('id')->value('id'));
        };

        $passo($a->id, 'purchased'); // o primeiro comprado também põe o pedido em processo
        $passo($b->id, 'rejected');
        $passo($a->id, null);         // desfazer também avisa

        $this->assertSame([
            ["Pedido interno nº {$c->id}: Em processo", '✓ Comprado: Filtro de óleo · 1 de 2 comprados · por Compras'],
            ["Pedido interno nº {$c->id}: ✗ Não vai ser comprado", '<b>Luvas</b> · 1 de 2 comprados, 1 não · Compras'],
            ["Pedido interno nº {$c->id}: Por tratar", 'Filtro de óleo · 0 de 2 comprados, 1 não · Compras'],
        ], array_map(fn ($e) => [$e['titulo'], $e['corpo']], $enviados));
        // Cada aviso tem a sua etiqueta: o telemóvel mostra os três, não só o último
        $this->assertCount(3, array_unique(array_column($enviados, 'tag')));
    }

    /** Revisão: mudar o estado na lista não pode dar como lida a mensagem de quem pediu. */
    public function test_mensagem_continua_por_ler_ate_a_central_abrir_o_pedido(): void
    {
        $c = $this->pedir();
        $this->postJson("/api/pedidos-internos/{$c->id}/mensagens", ['texto' => 'É urgente'])->assertCreated();
        $this->actingAs($this->central);
        $this->patch("/compras/{$c->id}/status", ['status' => 'Em processo']);
        $this->patchJson('/compras/items/' . $c->items()->first()->id . '/status', ['item_status' => 'rejected']);
        $this->get('/compras')->assertViewHas('porLer', [$c->id]);
        $this->getJson("/compras/{$c->id}/conversa");
        $this->get('/compras')->assertViewHas('porLer', []);
        // e o que o próprio pedinte escreve não esconde as novidades da central
        Sanctum::actingAs($this->campo);
        $this->getJson('/api/pedidos-internos')->assertJsonPath('pedidos.0.novo', true);
    }

    /** Revisão: editar o pedido mantém o estado dos artigos que ficam. */
    public function test_editar_mantem_comprado_e_nao_vai_ser_comprado(): void
    {
        $c = $this->pedir();
        [$a, $b] = $c->items()->orderBy('id')->get()->all();
        $this->actingAs($this->central);
        $this->patchJson("/compras/items/{$a->id}/status", ['item_status' => 'purchased']);
        $this->patchJson("/compras/items/{$b->id}/status", ['item_status' => 'rejected']);
        $this->put("/compras/{$c->id}", ['urgencia' => 'Normal', 'items' => [
            ['id' => $a->id, 'name' => 'Filtro de óleo grande', 'quantity' => 3, 'destino' => 'Oficina'],
            ['name' => 'Novo', 'quantity' => 1, 'destino' => 'Armazém'],
        ]])->assertRedirect();
        $itens = $c->items()->orderBy('id')->get();
        $this->assertSame([[$a->id, 'Filtro de óleo grande', 3, 'purchased'], ['Novo', null]],
            [[$itens[0]->id, $itens[0]->item_name, (int) $itens[0]->quantity, $itens[0]->item_status], [$itens[1]->item_name, $itens[1]->item_status]]);
        $this->assertCount(2, $itens); // o "Luvas" saiu
    }
}
