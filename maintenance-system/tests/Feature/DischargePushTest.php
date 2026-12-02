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

    public function test_ultimo_peso_avisa_uma_vez_e_o_primeiro_peso_nao(): void
    {
        Bus::fake();
        $d = $this->emViagem(10);
        $this->actingAs($this->agente, 'web');
        $peso = fn ($x) => $this->patch("/discharges/{$d->id}/confirm", $x + ['confirmados' => [1 => 0]]);
        $peso(['peso_bruto' => 40000])->assertSessionHasNoErrors();
        Bus::assertNotDispatchedAfterResponse(CallQueuedClosure::class);
        $peso(['tara' => 17000])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $d->fresh()->status);
        Bus::assertDispatchedAfterResponseTimes(CallQueuedClosure::class, 1);
        $peso(['tara' => 16000])->assertSessionHasNoErrors();   // correcção: não volta a avisar
        Bus::assertDispatchedAfterResponseTimes(CallQueuedClosure::class, 1);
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
}
