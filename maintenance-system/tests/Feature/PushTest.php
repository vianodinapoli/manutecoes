<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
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

class PushTest extends TestCase
{
    use RefreshDatabase;

    private User $bomba;
    private User $campo;
    private User $gestor;
    private array $enviadas = [];
    private array $respostas = [];
    private bool $rebenta = false;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        $this->bomba = User::factory()->create();
        $this->bomba->givePermissionTo('acesso combustivel');
        $this->campo = User::factory()->create();
        $this->campo->givePermissionTo('combustivel pedir');
        \Spatie\Permission\Models\Role::findOrCreate('gestor', 'web');
        $this->gestor = User::factory()->create(['name' => 'Gestora']);
        $this->gestor->assignRole('gestor')->givePermissionTo('aprovar pedidos combustivel');
        config(['webpush.public_key' => 'pub', 'webpush.private_key' => 'priv']);

        // Cliente falso: guarda o que se enviaria, sem ir à rede
        $teste = $this;
        $cliente = \Mockery::mock(WebPush::class);
        $fila = [];
        $cliente->shouldReceive('queueNotification')->andReturnUsing(function ($s, $json) use (&$fila) { $fila[] = [$s->getEndpoint(), json_decode($json, true)]; });
        $cliente->shouldReceive('flush')->andReturnUsing(function () use (&$fila, $teste) {
            if ($teste->rebenta) { throw new \RuntimeException('sem rede'); }
            foreach ($fila as [$e, $m]) {
                $teste->enviadas[] = [$e, $m];
                $codigo = $teste->respostas[$e] ?? 201;
                yield new MessageSentReport(new Psr('POST', $e), new Response($codigo), $codigo < 300);
            }
            $fila = [];
        });
        $this->app->bind(NotificacoesPush::class, fn () => new class($cliente) extends NotificacoesPush {
            public function __construct(private $c) {}
            protected function cliente(): WebPush { return $this->c; }
        });
    }

    private function dados(string $id = 'a'): array
    {
        return ['endpoint' => "https://fcm.googleapis.com/fcm/send/$id", 'keys' => ['p256dh' => 'BPk_-x', 'auth' => 'abc']];
    }

    private function activar(User $u, string $id = 'a')
    {
        Sanctum::actingAs($u);

        return $this->postJson('/api/push/activar', $this->dados($id));
    }

    private function pedir(string $mat = 'ABC-1', ?string $uuid = null)
    {
        Sanctum::actingAs($this->campo);

        return $this->postJson('/api/fuel/pedidos', ['client_uuid' => $uuid, 'matricula' => $mat, 'leitura_tipo' => 'km', 'leitura' => 1, 'operador' => 'Zito',
            'quantidade' => 50, 'local' => 'Portocargas', 'local_tipo' => 'empresa']);
    }

    public function test_cada_passo_do_pedido_avisa_todo_o_modulo_menos_quem_o_fez(): void
    {
        $medias = User::factory()->create()->givePermissionTo('combustivel medias');
        $porto  = User::factory()->create()->givePermissionTo('acesso discharges');
        foreach (['b' => $this->bomba, 'g' => $this->gestor, 'c' => $this->campo, 'm' => $medias, 'p' => $porto] as $id => $u) {
            $this->activar($u, $id)->assertOk();
        }
        $tank = \App\Models\Tank::create(['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 1000, 'stock_atual' => 500]);
        // [aparelho => url] dos avisos com este título
        $avisos = function (string $titulo) {
            $r = [];
            foreach ($this->enviadas as [$e, $m]) {
                if ($m['titulo'] === $titulo) {
                    $r[substr($e, -1)] = $m['url'];
                }
            }
            ksort($r);

            return $r;
        };

        $id = $this->pedir()->assertCreated()->json('pedido.id');
        $this->assertSame(['b' => '/combustivel', 'g' => '/pedidos/lista?estado=pendente', 'm' => '/'], $avisos('Por aprovar: ABC-1'));

        Sanctum::actingAs($this->gestor);
        $this->postJson("/api/fuel/pedidos/$id/aprovar")->assertOk();
        $this->assertSame(['b' => '/combustivel?pedidos=1', 'c' => '/pedidos/lista?estado=aprovado', 'm' => '/'], $avisos('Pedido aprovado: ABC-1'));

        Sanctum::actingAs($this->bomba);
        $this->postJson("/api/fuel/pedidos/$id/atender", ['tank_id' => $tank->id, 'start_counter' => 0, 'end_counter' => 40, 'company' => 'FEM'])->assertOk();
        $this->assertSame(['c', 'g', 'm'], array_keys($avisos('Abastecido: ABC-1')));
        $this->assertContains('50 L · Portocargas · Zito · deram-se 40 L', array_column(array_column($this->enviadas, 1), 'corpo'));

        $id = $this->pedir('ABC-2')->json('pedido.id');
        $this->actingAs($this->gestor, 'web')->post("/combustivel/aprovacoes/$id/recusar", ['motivo' => 'Sem verba'])->assertRedirect();
        $this->assertSame(['b', 'c', 'm'], array_keys($avisos('Pedido recusado: ABC-2')));
        $this->assertContains('50 L · Portocargas · Zito · por Gestora: Sem verba', array_column(array_column($this->enviadas, 1), 'corpo'));
    }

    public function test_sem_acesso_nao_activa_e_quem_o_perde_deixa_de_receber(): void
    {
        $fora = User::factory()->create();
        $this->activar($fora)->assertForbidden();
        $this->getJson('/api/push/chave')->assertForbidden();
        $this->activar($this->bomba)->assertOk();
        $this->bomba->revokePermissionTo('acesso combustivel');
        $this->pedir()->assertCreated();
        $this->assertSame([], $this->enviadas);
    }

    public function test_reenvio_do_mesmo_pedido_nao_avisa_duas_vezes(): void
    {
        // (o cliente de testes usa uma só aplicação e repetiria o que corre depois da resposta: conta-se o que se agenda)
        Bus::fake();
        $u = '11111111-1111-4111-8111-111111111111';
        $this->pedir('ABC-1', $u)->assertCreated();
        $this->pedir('ABC-1', $u)->assertOk();
        $this->pedir('ABC-1')->assertStatus(422);
        Bus::assertDispatchedAfterResponseTimes(CallQueuedClosure::class, 1);
    }

    public function test_falha_nas_notificacoes_nao_estraga_o_pedido(): void
    {
        $this->activar($this->gestor);
        $this->rebenta = true;
        $this->pedir()->assertCreated();

        config(['webpush.private_key' => null]);
        $this->pedir('ABC-2')->assertCreated();
        Sanctum::actingAs($this->bomba);
        $this->getJson('/api/push/chave')->assertOk()->assertJson(['chave' => null]);
    }

    public function test_sem_a_tabela_das_notificacoes_o_pedido_entra_na_mesma(): void
    {
        \Illuminate\Support\Facades\Schema::drop('push_subscriptions');
        $this->pedir()->assertCreated();
    }

    public function test_aparelho_desinstalado_e_esquecido_e_falha_temporaria_nao(): void
    {
        $this->activar($this->gestor, 'morto');
        $this->activar($this->gestor, 'ocupado');
        $this->respostas = ['https://fcm.googleapis.com/fcm/send/morto' => 410, 'https://fcm.googleapis.com/fcm/send/ocupado' => 503];
        $this->pedir();
        $this->assertSame(['https://fcm.googleapis.com/fcm/send/ocupado'], PushSubscription::pluck('endpoint')->all());
    }

    public function test_mesmo_aparelho_nao_duplica_e_muda_de_dono(): void
    {
        $this->activar($this->bomba);
        $this->activar($this->bomba);
        $outro = User::factory()->create();
        $outro->givePermissionTo('acesso combustivel');
        $this->activar($outro);
        $this->assertSame([$outro->id], PushSubscription::pluck('user_id')->all());

        // só o dono o desliga
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/push/desligar', ['endpoint' => $this->dados()['endpoint']])->assertOk();
        $this->assertSame(1, PushSubscription::count());
        Sanctum::actingAs($outro);
        $this->postJson('/api/push/desligar', ['endpoint' => $this->dados()['endpoint']])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_so_aceita_servicos_oficiais_de_notificacoes(): void
    {
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://evil.com/x', 'https://fcm.googleapis.com.evil.com/x',
            'https://evilpush.apple.com.br/x', 'https://u@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x', 'https://xpush.apple.com/x'] as $e) {
            $this->assertFalse(NotificacoesPush::enderecoValido($e), $e);
        }
        foreach (['https://fcm.googleapis.com/fcm/send/x', 'https://web.push.apple.com/x', 'https://updates.push.services.mozilla.com/wpush/v2/x', 'https://wns2-par02p.notify.windows.com/w/?token=x'] as $e) {
            $this->assertTrue(NotificacoesPush::enderecoValido($e), $e);
        }
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/push/activar', ['endpoint' => 'https://127.0.0.1/x'] + $this->dados())->assertJsonValidationErrors('endpoint');
    }

    public function test_notificacao_de_teste_so_para_os_aparelhos_do_proprio(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/push/teste')->assertStatus(503);
        $this->activar($this->bomba);
        $this->postJson('/api/push/teste')->assertOk();
        $this->assertSame('Notificações activas', $this->enviadas[0][1]['titulo']);
    }
}
