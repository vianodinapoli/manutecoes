<?php

namespace Tests\Feature;

use App\Models\FuelLog;
use App\Models\Tank;
use App\Models\User;
use App\Services\NotificacoesPush;
use GuzzleHttp\Psr7\Request as Psr;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Ao registar um abastecimento pode escolher-se quem é avisado no telemóvel. */
class AvisoAbastecimentoTest extends TestCase
{
    use RefreshDatabase;

    private User $bomba;
    private User $gestor;
    private User $chefe;
    private User $outro;
    private Tank $tank;
    public array $enviadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        Role::findOrCreate('super-admin', 'web');
        $this->bomba  = User::factory()->create(['name' => 'Bomba']);
        $this->bomba->givePermissionTo('acesso combustivel');
        $this->gestor = User::factory()->create(['name' => 'Gestora']);
        $this->gestor->givePermissionTo('acesso combustivel');
        $this->chefe  = User::factory()->create(['name' => 'Chefe']);
        $this->chefe->assignRole('super-admin');
        $this->outro  = User::factory()->create(['name' => 'Armazém']);   // sem combustível: não se pode escolher
        $this->tank = Tank::create(['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 1000, 'stock_atual' => 500]);
        config(['webpush.public_key' => 'pub', 'webpush.private_key' => 'priv']);

        $teste = $this;
        $cliente = \Mockery::mock(WebPush::class);
        $fila = [];
        $cliente->shouldReceive('queueNotification')->andReturnUsing(function ($s, $json) use (&$fila) { $fila[] = [$s->getEndpoint(), json_decode($json, true)]; });
        $cliente->shouldReceive('flush')->andReturnUsing(function () use (&$fila, $teste) {
            foreach ($fila as [$e, $m]) {
                $teste->enviadas[] = [$e, $m];
                yield new MessageSentReport(new Psr('POST', $e), new Response(201), true);
            }
            $fila = [];
        });
        $this->app->bind(NotificacoesPush::class, fn () => new class($cliente) extends NotificacoesPush {
            public function __construct(private $c) {}
            protected function cliente(): WebPush { return $this->c; }
        });

        foreach ([$this->bomba, $this->gestor, $this->chefe, $this->outro] as $u) {
            $e = "https://fcm.googleapis.com/fcm/send/u{$u->id}";
            \App\Models\PushSubscription::create(['user_id' => $u->id, 'endpoint' => $e, 'endpoint_hash' => hash('sha256', $e), 'p256dh' => 'BPk_-x', 'auth' => 'abc']);
        }
    }

    private function saida(array $extra = []): array
    {
        return $extra + ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'plate' => 'ABC-123', 'start_counter' => 100, 'end_counter' => 160,
            'company' => 'Nitro', 'driver' => 'Zito', 'km' => 1000];
    }

    private function recebidos(): array
    {
        return array_map(fn ($e) => (int) substr($e[0], strrpos($e[0], '/u') + 2), $this->enviadas);
    }

    public function test_lista_quem_tem_combustivel_e_os_super_admins_sem_quem_regista(): void
    {
        Sanctum::actingAs($this->bomba);
        $nomes = collect($this->getJson('/api/fuel/pessoas')->assertOk()->json('pessoas'))->pluck('name')->all();

        $this->assertSame(['Chefe', 'Gestora'], $nomes);
    }

    public function test_no_tablet_avisa_so_os_escolhidos(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/fuel/saidas', $this->saida(['avisar' => [$this->gestor->id, $this->outro->id]]))
            ->assertCreated()->assertJsonPath('avisados', 1);

        $this->assertSame([$this->gestor->id], $this->recebidos());
        $m = $this->enviadas[0][1];
        $this->assertSame('Abastecimento: ABC-123 · 60 L', $m['titulo']);
        $this->assertStringContainsString('Nitro · Zito · 1.000 km · tanque A', $m['corpo']);
        $this->assertStringContainsString('por Bomba', $m['corpo']);
        $this->assertSame('/combustivel', $m['url']);
    }

    public function test_sem_escolher_ninguem_nao_avisa(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/fuel/saidas', $this->saida())->assertCreated()->assertJsonPath('avisados', 0);

        $this->assertSame([], $this->enviadas);
    }

    public function test_na_central_avisa_os_escolhidos(): void
    {
        $this->actingAs($this->bomba);
        $this->post('/combustivel', $this->saida(['avisar' => [$this->gestor->id, $this->chefe->id]]))
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '2 pessoas avisadas'));

        $this->assertEqualsCanonicalizing([$this->gestor->id, $this->chefe->id], $this->recebidos());
        $this->assertSame(1, FuelLog::count());
    }

    public function test_avisar_invalido_nao_regista(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/fuel/saidas', $this->saida(['avisar' => 'todos']))->assertStatus(422);

        $this->assertSame(0, FuelLog::count());
    }
}
