<?php

namespace Tests\Feature;

use App\Models\FuelLog;
use App\Models\PushSubscription;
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

/** Gestor: vê todas as páginas e recebe sempre os avisos escolhidos. Visita: só vê. */
class GestorVisitaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $bomba;
    private User $gestor;
    private User $visita;
    private Tank $tank;
    public array $enviadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (array_keys(\App\Support\Paginas::todas()) as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Role::findOrCreate('super-admin', 'web');
        Role::findOrCreate('utilizador', 'web');

        $this->admin  = User::factory()->create()->assignRole('super-admin');
        $this->bomba  = User::factory()->create(['name' => 'Bomba'])->assignRole('utilizador');
        $this->bomba->givePermissionTo('acesso combustivel');
        $this->gestor = User::factory()->create(['name' => 'Gestora', 'avisos_sempre' => ['abastecimentos']])->assignRole('gestor');
        $this->visita = User::factory()->create(['name' => 'Visitante'])->assignRole('visita');
        $this->visita->givePermissionTo('acesso combustivel');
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
        foreach ([$this->bomba, $this->gestor] as $u) {
            $e = "https://fcm.googleapis.com/fcm/send/u{$u->id}";
            PushSubscription::create(['user_id' => $u->id, 'endpoint' => $e, 'endpoint_hash' => hash('sha256', $e), 'p256dh' => 'BPk_-x', 'auth' => 'abc']);
        }
    }

    private function saida(array $extra = []): array
    {
        return $extra + ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'plate' => 'ABC-123', 'start_counter' => 100, 'end_counter' => 160, 'km' => 1000];
    }

    /* ── Gestor ── */

    public function test_gestor_abre_paginas_que_nao_lhe_foram_marcadas_mas_nao_a_gestao_de_utilizadores(): void
    {
        $this->actingAs($this->gestor);
        $this->get('/combustivel')->assertOk();
        $this->get('/admin/users')->assertForbidden();
        $this->assertTrue($this->gestor->can('aprovar-combustivel'));
    }

    public function test_gestor_no_tablet_recebe_todas_as_paginas(): void
    {
        Sanctum::actingAs($this->gestor);
        $perms = $this->getJson('/api/eu')->assertOk()->json('permissions');

        $this->assertEqualsCanonicalizing(array_keys(\App\Support\Paginas::todas()), $perms);
    }

    public function test_gestor_recebe_sempre_os_abastecimentos_mesmo_sem_ser_escolhido(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/fuel/saidas', $this->saida())->assertCreated();

        $this->assertCount(1, $this->enviadas);
        $this->assertStringEndsWith("/u{$this->gestor->id}", $this->enviadas[0][0]);
        $this->assertStringStartsWith('Abastecimento: ABC-123', $this->enviadas[0][1]['titulo']);
    }

    public function test_gestor_escolhido_e_com_aviso_fixo_recebe_uma_so_vez(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/fuel/saidas', $this->saida(['avisar' => [$this->gestor->id]]))->assertCreated();

        $this->assertCount(1, $this->enviadas);
    }

    public function test_sem_esse_aviso_escolhido_o_gestor_nao_recebe(): void
    {
        $this->gestor->update(['avisos_sempre' => ['descargas']]);
        Sanctum::actingAs($this->bomba);
        $this->postJson('/api/fuel/saidas', $this->saida())->assertCreated();

        $this->assertSame([], $this->enviadas);
    }

    public function test_gestor_nao_e_avisado_do_que_ele_proprio_fez(): void
    {
        Sanctum::actingAs($this->gestor);
        $this->postJson('/api/fuel/saidas', $this->saida())->assertCreated();

        $this->assertSame([], $this->enviadas);
    }

    public function test_admin_escolhe_os_avisos_do_gestor_e_limpa_noutros_cargos(): void
    {
        $this->actingAs($this->admin);
        $dados = ['name' => 'Gestora', 'email' => $this->gestor->email, 'role' => 'gestor', 'avisos_sempre' => ['descargas', 'pedidos_internos'], 'permissoes' => ['acesso stock']];
        $this->put("/admin/users/{$this->gestor->id}", $dados)->assertSessionHasNoErrors();
        $this->assertSame(['descargas', 'pedidos_internos'], $this->gestor->fresh()->avisos_sempre);
        $this->assertCount(0, $this->gestor->fresh()->getDirectPermissions());

        $this->put("/admin/users/{$this->gestor->id}", ['role' => 'utilizador'] + $dados)->assertSessionHasNoErrors();
        $this->assertNull($this->gestor->fresh()->avisos_sempre);

        $this->put("/admin/users/{$this->gestor->id}", ['avisos_sempre' => ['inventado']] + $dados)->assertSessionHasErrors('avisos_sempre.0');
    }

    /* ── Visita ── */

    public function test_visita_ve_as_paginas_atribuidas_e_so_essas(): void
    {
        $this->actingAs($this->visita);
        $this->get('/combustivel')->assertOk()->assertSee('Conta de visita');
        $this->get('/stock-items')->assertForbidden();
    }

    public function test_visita_nao_grava_nada_na_central(): void
    {
        $this->actingAs($this->visita);
        $this->from('/combustivel')->post('/combustivel', $this->saida())
            ->assertRedirect('/combustivel')->assertSessionHas('error', \App\Http\Middleware\SoVer::MENSAGEM);

        $this->assertSame(0, FuelLog::count());
        $this->assertSame(500.0, (float) $this->tank->fresh()->stock_atual);
    }

    public function test_visita_nao_grava_nada_no_tablet_mas_pode_sair_e_ligar_avisos(): void
    {
        Sanctum::actingAs($this->visita);
        $this->postJson('/api/fuel/saidas', $this->saida())->assertForbidden()->assertJsonPath('visita', true);
        $this->assertSame(0, FuelLog::count());

        $this->getJson('/api/eu')->assertOk()->assertJsonPath('visita', true);
        $this->postJson('/api/push/activar', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/v', 'keys' => ['p256dh' => 'BPk_-x', 'auth' => 'abc']])->assertSuccessful();
    }

    public function test_outros_utilizadores_nao_sao_visita(): void
    {
        Sanctum::actingAs($this->bomba);
        $this->getJson('/api/eu')->assertJsonPath('visita', false);
        $this->postJson('/api/fuel/saidas', $this->saida())->assertCreated();
    }
}
