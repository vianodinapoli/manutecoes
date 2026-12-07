<?php

namespace Tests\Feature;

use App\Models\Discharge;
use App\Models\DischargeOperation;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\AvisosDeAtraso;
use App\Services\NotificacoesPush;
use GuzzleHttp\Psr7\Request as Psr;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DischargePushTest extends TestCase
{
    use RefreshDatabase;

    private User $agente;
    private DischargeOperation $op;
    private array $enviadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        Permission::findOrCreate('acesso discharges', 'web');
        config(['webpush.public_key' => 'pub', 'webpush.private_key' => 'priv']);

        $this->agente = $this->pessoa('acesso discharges', 'descargas');
        $this->pessoa('acesso combustivel', 'combustivel');
        $this->op = DischargeOperation::create(['navio' => 'ALARA', 'empresa' => 'E', 'status' => 'active', 'quantidade_esperada' => 0]);
        $this->op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1000, 'quantidade' => 1000]);

        $teste = $this;
        $fila = [];
        $c = \Mockery::mock(WebPush::class);
        $c->shouldReceive('queueNotification')->andReturnUsing(function ($s, $j) use (&$fila) { $fila[] = [$s->getEndpoint(), json_decode($j, true)]; });
        $c->shouldReceive('flush')->andReturnUsing(function () use (&$fila, $teste) {
            foreach ($fila as [$e, $m]) { $teste->enviadas[] = [basename($e), $m]; yield new MessageSentReport(new Psr('POST', $e), new Response(201), true); }
            $fila = [];
        });
        $this->app->bind(NotificacoesPush::class, fn () => new class($c) extends NotificacoesPush {
            public function __construct(private $c) {}
            protected function cliente(): WebPush { return $this->c; }
        });
    }

    private function pessoa(string $perm, string $id): User
    {
        $u = User::factory()->create();
        $u->givePermissionTo($perm);
        $e = "https://fcm.googleapis.com/fcm/send/$id";
        PushSubscription::create(['user_id' => $u->id, 'endpoint' => $e, 'endpoint_hash' => hash('sha256', $e), 'p256dh' => 'x', 'auth' => 'y']);

        return $u;
    }

    private function camiao(array $extra = []): Discharge
    {
        $d = new Discharge;
        $d->forceFill($extra + ['operation_id' => $this->op->id, 'data' => now()->toDateString(), 'motorista' => 'Zito', 'matricula' => 'ABC-1', 'transportadora' => 'Bobby',
            'numero_guia' => uniqid(), 'status' => 'loaded', 'carregado_em' => now(), 'total_sacos' => 24])->save();

        return $d;
    }

    private function emViagem(int $minutos, array $extra = []): Discharge
    {
        return $this->camiao($extra + ['status' => 'in_transit', 'saiu_porto_em' => now()->subMinutes($minutos)]);
    }

    private function titulos(): array
    {
        return array_column(array_column($this->enviadas, 1), 'titulo');
    }

    public function test_sair_do_porto_avisa_so_quem_tem_descargas(): void
    {
        $d = $this->camiao();
        Sanctum::actingAs($this->agente);
        $this->patchJson("/api/discharges/{$d->id}/saida-porto")->assertOk();

        $this->assertCount(1, $this->enviadas);
        $this->assertSame(['descargas', ['titulo' => 'Saiu do porto: ABC-1', 'corpo' => 'Zito · Bobby · 24 sacos · ALARA',
            'url' => "/operacoes/{$this->op->id}/camioes/{$d->id}", 'tag' => "camiao-{$d->id}",
            'badge' => 0]], $this->enviadas[0]); // o número no ícone da app: este utilizador não tem novidades por ver
    }

    public function test_primeiro_peso_avisa_a_pesar_e_o_ultimo_avisa_concluida_uma_vez(): void
    {
        Bus::fake();
        $d = $this->emViagem(10);
        $this->actingAs($this->agente, 'web');
        $peso = fn ($x) => $this->patch("/discharges/{$d->id}/confirm", $x + ['confirmados' => [1 => 0]]);
        $peso(['peso_bruto' => 40000])->assertSessionHasNoErrors();
        $this->assertSame('weighing', $d->fresh()->status);
        Bus::assertDispatchedAfterResponseTimes(CallQueuedClosure::class, 1);
        $peso(['tara' => 17000])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $d->fresh()->status);
        Bus::assertDispatchedAfterResponseTimes(CallQueuedClosure::class, 2);
        $peso(['tara' => 16000])->assertSessionHasNoErrors();   // correcção: não volta a avisar
        Bus::assertDispatchedAfterResponseTimes(CallQueuedClosure::class, 2);
    }

    public function test_texto_do_a_pesar(): void
    {
        $d = $this->emViagem(35, ['status' => 'weighing', 'peso_bruto' => 40000, 'chegou_balanca_em' => now()]);
        app(NotificacoesPush::class)->aPesar($d->fresh());
        $this->assertSame('Chegou à balança: ABC-1', $this->enviadas[0][1]['titulo']);
        $this->assertSame('Cheio 40.000 kg · falta o vazio · Viagem 35 min · Zito · Bobby · ALARA', $this->enviadas[0][1]['corpo']);
        $this->assertSame('descargas', $this->enviadas[0][0]);
    }

    public function test_camiao_lancado_na_central_avisa_a_pesar_e_depois_concluida(): void
    {
        $this->actingAs($this->agente, 'web');
        $base = ['operation_id' => $this->op->id, 'data' => now()->toDateString(), 'motorista' => 'Zito', 'matricula' => 'CEN-1',
            'transportadora' => 'Bobby', 'tipo_atrelado' => 'normal', 'items' => [1 => 10]];

        $this->post(route('discharges.store'), $base + ['numero_guia' => 'GC-1', 'peso_bruto' => 40000])->assertSessionHasNoErrors();
        $this->assertSame(['Chegou à balança: CEN-1'], $this->titulos());

        $d = Discharge::where('numero_guia', 'GC-1')->sole();
        $this->enviadas = [];
        $this->patch("/discharges/{$d->id}/confirm", ['tara' => 15000])->assertSessionHasNoErrors();
        $this->assertSame('Descarga concluída: CEN-1', end($this->enviadas)[1]['titulo']);

        // sem pesos: fica concluído sem avisos
        $this->enviadas = [];
        $this->post(route('discharges.store'), $base + ['numero_guia' => 'GC-2', 'matricula' => 'CEN-2'])->assertSessionHasNoErrors();
        $this->assertNotContains('Chegou à balança: CEN-2', $this->titulos());
        $this->assertNotContains('Descarga concluída: CEN-2', $this->titulos());
    }

    public function test_texto_da_descarga_concluida(): void
    {
        $d = $this->emViagem(10, ['peso_liquido' => 23000, 'numero_guia' => 'G9', 'status' => 'confirmed', 'sacos_confirmados' => 20]);
        app(NotificacoesPush::class)->descargaConcluida($d->fresh());
        $this->assertSame('Líquido 23.000 kg · Guia G9 · COM DIVERGÊNCIA · ALARA', $this->enviadas[0][1]['corpo']);
    }

    public function test_atraso_avisa_uma_vez_em_cada_nivel(): void
    {
        $d = $this->emViagem(59);
        $v = fn () => app(AvisosDeAtraso::class)->verificar();
        $this->assertSame(0, $v());

        $this->travel(2)->minutes();
        $this->assertSame([1, 0], [$v(), $v()]);
        $this->travel(20)->minutes();
        $this->assertSame([1, 0], [$v(), $v()]);
        $this->travel(60)->minutes();
        $this->assertSame(0, $v());
        $this->assertSame(['A atrasar-se: ABC-1 (61 min)', 'Atrasado: ABC-1 (81 min)'], $this->titulos());
        $this->assertSame(['descargas'], array_values(array_unique(array_column($this->enviadas, 0))));
        $this->assertSame('danger', $d->fresh()->atraso_avisado);
    }

    public function test_nao_avisa_quem_nao_esta_em_viagem_nem_casos_antigos(): void
    {
        $this->camiao(['carregado_em' => now()->subHours(3)]);
        $this->emViagem(100, ['status' => 'weighing']);
        $this->emViagem(100, ['status' => 'confirmed']);
        $this->emViagem(60 * 24 * 3);                                   // esquecido há 3 dias
        $arq = DischargeOperation::create(['navio' => 'X', 'empresa' => 'E', 'status' => 'archived', 'quantidade_esperada' => 0]);
        $this->emViagem(100, ['operation_id' => $arq->id]);
        $this->assertSame(0, app(AvisosDeAtraso::class)->verificar());
        $this->assertSame([], $this->enviadas);
    }

    public function test_aviso_nao_recarrega_os_ecras(): void
    {
        $d = $this->emViagem(90);
        $antes = $d->fresh()->updated_at;
        $this->travel(5)->seconds();
        app(AvisosDeAtraso::class)->verificar();
        $this->assertEquals($antes, $d->fresh()->updated_at);
    }

    public function test_atraso_e_verificado_com_o_uso_normal_no_maximo_uma_vez_por_minuto(): void
    {
        $this->emViagem(90);
        $this->get('/login');
        $this->assertCount(1, $this->enviadas);
        $this->emViagem(90, ['matricula' => 'DEF-2']);
        $this->get('/login');
        $this->assertCount(1, $this->enviadas);
        $this->travel(61)->seconds();
        $this->get('/login');
        $this->assertCount(2, $this->enviadas);
    }

    public function test_quem_so_tem_descargas_pode_activar_e_quem_nao_tem_nada_nao(): void
    {
        $dados = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/novo', 'keys' => ['p256dh' => 'a', 'auth' => 'b']];
        Sanctum::actingAs($this->agente);
        $this->getJson('/api/push/chave')->assertOk();
        $this->postJson('/api/push/activar', $dados)->assertOk();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/push/chave')->assertForbidden();
        $this->postJson('/api/push/activar', $dados)->assertForbidden();
    }

    public function test_falha_nas_notificacoes_nao_estraga_a_saida_do_porto(): void
    {
        \Illuminate\Support\Facades\Schema::drop('push_subscriptions');
        $d = $this->camiao();
        Sanctum::actingAs($this->agente);
        $this->patchJson("/api/discharges/{$d->id}/saida-porto")->assertOk();
        $this->assertSame('in_transit', $d->fresh()->status);
    }

    public function test_iniciar_e_terminar_a_operacao_avisam_todos_os_que_activaram(): void
    {
        // Criada sem eventos: o aviso de nova operação é testado à parte
        $op = DischargeOperation::withoutEvents(fn () => DischargeOperation::create(['navio' => 'MSC LUNA', 'empresa' => 'Cimpor', 'status' => 'planned', 'quantidade_esperada' => 4800]));
        $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1200, 'quantidade' => 4000]);

        $this->actingAs($this->agente, 'web');
        $this->patch("/operations/{$op->id}/iniciar")->assertSessionHasNoErrors();
        // Todos os aparelhos, também quem iniciou e quem só tem combustível (esse abre o início da app)
        $porAparelho = collect($this->enviadas)->mapWithKeys(fn ($e) => [$e[0] => $e[1]]);
        $this->assertEqualsCanonicalizing(['descargas', 'combustivel'], $porAparelho->keys()->all());
        $this->assertSame('Descarga iniciada: MSC LUNA', $porAparelho['descargas']['titulo']);
        $this->assertSame('Cimpor · previstas 4.800 t · Já se podem registar camiões', $porAparelho['descargas']['corpo']);
        $this->assertSame("/operacoes/{$op->id}", $porAparelho['descargas']['url']);
        $this->assertSame('/', $porAparelho['combustivel']['url']);

        $this->camiao(['operation_id' => $op->id, 'status' => 'confirmed', 'peso_liquido' => 23500]);
        $this->enviadas = [];
        $this->patch("/operations/{$op->id}/arquivar")->assertSessionHasNoErrors();
        // (nos testes o Laravel volta a correr o aviso do pedido anterior; o deste é o último)
        $ultimo = end($this->enviadas)[1];
        $this->assertSame('Descarga terminada: MSC LUNA', $ultimo['titulo']);
        $this->assertSame('Cimpor · 1 camião, 23,5 t recebidas · Operação arquivada', $ultimo['corpo']);
    }

    public function test_nova_operacao_planeada_avisa_todos_com_os_produtos(): void
    {
        $this->actingAs($this->agente, 'web');
        $op = \Illuminate\Support\Facades\DB::transaction(function () {
            $op = DischargeOperation::create(['navio' => 'NOVO', 'empresa' => 'E', 'status' => 'planned', 'quantidade_esperada' => 0,
                'data_chegada' => '2026-12-10']);
            $op->items()->create(['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1200, 'quantidade' => 4000]);
            $op->items()->create(['nome' => 'Granel', 'unidade' => 'tonelada', 'quantidade' => 500]);
            return $op;
        });
        app()->terminate(); // corre o que ficou para depois da resposta
        $porAparelho = collect($this->enviadas)->mapWithKeys(fn ($e) => [$e[0] => $e[1]]);
        $this->assertEqualsCanonicalizing(['descargas', 'combustivel'], $porAparelho->keys()->all()); // quem planeou também
        $this->assertSame('Nova operação planeada: NOVO', $porAparelho['descargas']['titulo']);
        $this->assertSame('E · chegada 10/12/2026 · Alta 4.000 sacos, Granel 500 t · previstas 5.300 t', $porAparelho['descargas']['corpo']);
        $this->assertSame("/operacoes/{$op->id}", $porAparelho['descargas']['url']);
    }

    public function test_lembrete_do_turno_as_07_e_19_uma_vez_por_operacao(): void
    {
        $this->camiao();
        $this->camiao(['status' => 'confirmed']);
        $l = app(\App\Services\LembreteTurno::class);
        $tz = 'Africa/Maputo';

        $this->assertSame(0, $l->enviarSeForHora(\Illuminate\Support\Carbon::parse('2026-12-04 06:59', $tz)));
        $this->assertSame(1, $l->enviarSeForHora(\Illuminate\Support\Carbon::parse('2026-12-04 07:00', $tz)));
        $this->assertSame(0, $l->enviarSeForHora(\Illuminate\Support\Carbon::parse('2026-12-04 07:30', $tz)));
        $this->assertSame(1, $l->enviarSeForHora(\Illuminate\Support\Carbon::parse('2026-12-04 19:01', $tz)));
        $this->assertSame(0, $l->enviarSeForHora(\Illuminate\Support\Carbon::parse('2026-12-04 12:00', $tz)));

        $this->assertSame(['Conferir o turno da noite: ALARA', 'Conferir o turno do dia: ALARA'], $this->titulos());
        $this->assertSame('2 camiões registados no turno · 1 por confirmar · Toque para conferir', $this->enviadas[0][1]['corpo']);
        $this->assertSame(['descargas'], array_values(array_unique(array_column($this->enviadas, 0))));
    }

    public function test_lembrete_do_turno_ignora_operacoes_que_nao_estao_em_curso(): void
    {
        $this->op->update(['status' => 'archived']);
        $this->enviadas = [];
        $this->assertSame(0, app(\App\Services\LembreteTurno::class)->enviarSeForHora(\Illuminate\Support\Carbon::parse('2026-12-04 07:00', 'Africa/Maputo')));
        $this->assertSame([], $this->enviadas);
    }
}
