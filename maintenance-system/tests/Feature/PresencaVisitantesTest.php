<?php

namespace Tests\Feature;

use App\Models\PresencaVisita;
use App\Models\PresencaVisitanteCartao;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\NotificacoesPush;
use App\Services\Visitantes;
use GuzzleHttp\Psr7\Request as Psr;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PresencaVisitantesTest extends TestCase
{
    use RefreshDatabase;

    private User $porteiro;
    private User $chefe;
    public array $enviadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('presencas tablet', 'web');
        Permission::findOrCreate('acesso presencas', 'web');
        $this->porteiro = User::factory()->create(['name' => 'Porteiro'])->givePermissionTo('presencas tablet');
        $this->chefe = User::factory()->create(['name' => 'Chefe']);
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
        Storage::fake('local');
    }

    private function aparelho(User $u, string $id): void
    {
        PushSubscription::create([
            'user_id' => $u->id, 'endpoint' => "https://fcm.googleapis.com/fcm/send/{$id}",
            'endpoint_hash' => hash('sha256', "https://fcm.googleapis.com/fcm/send/{$id}"), 'p256dh' => 'k', 'auth' => 'a',
        ]);
    }

    private function foto(): string
    {
        $img = imagecreatetruecolor(4, 4);
        ob_start(); imagejpeg($img); $b = ob_get_clean();

        return 'data:image/jpeg;base64,' . base64_encode($b);
    }

    public function test_sequencia_continua_a_numeracao(): void
    {
        $s = app(Visitantes::class);
        $s->gerarCartoes(3);
        $novos = $s->gerarCartoes(2);

        $this->assertSame(['VIS-0004', 'VIS-0005'], $novos->pluck('codigo')->all());
        $this->assertSame(5, PresencaVisitanteCartao::count());
    }

    public function test_cartao_livre_atribuir_avisar_e_sair(): void
    {
        $this->aparelho($this->chefe, 'chefe');
        $this->aparelho($this->porteiro, 'porteiro');
        $c = app(Visitantes::class)->gerarCartoes(1)->first();
        Sanctum::actingAs($this->porteiro);

        // 1) Ler um cartão livre: o tablet deve pedir os dados
        $this->postJson('/api/presencas/scan', ['codigo' => 'FEMV:' . $c->token])
            ->assertOk()->assertJson(['tipo' => 'visitante', 'accao' => 'livre', 'visita' => null, 'cartao' => ['codigo' => 'VIS-0001']]);

        // 2) Atribuir: grava, guarda a foto e avisa só a pessoa visitada
        $this->postJson('/api/presencas/visitas', [
            'cartao' => 'FEMV:' . $c->token, 'nome' => 'João Mabunda', 'motivo' => 'Entrega de peças',
            'visitado_id' => $this->chefe->id, 'matricula' => 'aab 123 mc', 'foto_viatura' => $this->foto(),
        ])->assertCreated()->assertJsonPath('visita.matricula', 'AAB 123 MC')->assertJsonPath('visita.avisos_enviados', 1);

        $v = PresencaVisita::first();
        Storage::disk('local')->assertExists($v->foto_viatura_path);
        $this->assertCount(1, $this->enviadas);
        $this->assertStringEndsWith('/chefe', $this->enviadas[0][0]);
        $this->assertSame('João Mabunda já está no recinto', $this->enviadas[0][1]['titulo']);
        $this->assertStringContainsString('Entrega de peças', $this->enviadas[0][1]['corpo']);

        // 3) Não se pode dar o mesmo cartão a outro enquanto está em uso
        $this->postJson('/api/presencas/visitas', ['cartao' => $c->token, 'nome' => 'Outro', 'motivo' => 'x'])->assertStatus(422);

        // 4) Ler o cartão em uso só mostra a visita, mesmo horas depois: não dá saída sozinho
        $this->travel(2)->hours();
        $this->postJson('/api/presencas/scan', ['codigo' => 'FEMV:' . $c->token])
            ->assertJsonPath('accao', 'em_uso')->assertJsonPath('visita.id', $v->id)->assertJsonPath('visita.visitado', 'Chefe');
        $this->assertNull($v->fresh()->saida_em);

        // 5) Botão «Dar saída»: regista a saída e o cartão fica livre
        $this->postJson("/api/presencas/visitas/{$v->id}/saida")->assertOk()
            ->assertJsonPath('accao', 'saida')->assertJsonPath('visita.duracao', '2 h 00');
        $this->assertSame($this->porteiro->id, $v->fresh()->saida_por);
        $this->postJson('/api/presencas/scan', ['codigo' => 'FEMV:' . $c->token])->assertJsonPath('accao', 'livre');
    }

    public function test_validacoes(): void
    {
        $c = app(Visitantes::class)->gerarCartoes(1)->first();
        Sanctum::actingAs($this->porteiro);

        $this->postJson('/api/presencas/scan', ['codigo' => 'FEMV:' . str_repeat('x', 32)])->assertNotFound();
        $this->postJson('/api/presencas/visitas', ['cartao' => $c->token])->assertStatus(422)->assertJsonValidationErrors(['nome', 'motivo']);
        $this->postJson('/api/presencas/visitas', ['cartao' => $c->token, 'nome' => 'A', 'motivo' => 'B', 'foto_viatura' => 'data:image/jpeg;base64,' . base64_encode('<?php echo 1;')])
            ->assertStatus(422)->assertJsonValidationErrors('foto_viatura');
        $this->assertSame(0, PresencaVisita::count());

        // Sem visitado: grava na mesma, sem aviso
        $this->postJson('/api/presencas/visitas', ['cartao' => $c->token, 'nome' => 'A', 'motivo' => 'B'])->assertCreated()->assertJsonPath('visita.avisos_enviados', 0);
    }

    public function test_codigo_lido_com_texto_a_mais(): void
    {
        $c = app(Visitantes::class)->gerarCartoes(1)->first();
        Sanctum::actingAs($this->porteiro);

        // Texto a mais à volta do código (mais de 200 caracteres): lê na mesma o cartão
        $this->postJson('/api/presencas/scan', ['codigo' => 'FEMV:' . $c->token . str_repeat("\0x", 150)])
            ->assertOk()->assertJsonPath('accao', 'livre')->assertJsonPath('cartao.codigo', 'VIS-0001');

        // Outro QR qualquer, comprido: mensagem em português, sem erro técnico
        $this->postJson('/api/presencas/scan', ['codigo' => str_repeat('https://exemplo.co.mz/', 20)])
            ->assertStatus(422)->assertJsonPath('message', 'Este código QR não é um cartão de acesso FEM.');
    }

    public function test_cada_qr_tem_so_o_seu_codigo(): void
    {
        // Vários cartões gerados em seguida (como no PDF): cada QR lido dá só o seu código
        foreach (['FEMV:' . str_repeat('a', 32), 'FEMV:' . str_repeat('b', 32), 'FEMP:' . str_repeat('c', 32)] as $texto) {
            $png = base64_decode(explode(',', \App\Support\CartaoQr::png($texto), 2)[1]);
            $lido = (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions(['readerUseImagickIfAvailable' => false])))->readFromBlob($png);
            $this->assertSame($texto, (string) $lido);
        }
    }

    public function test_cartao_impresso_com_codigos_dos_anteriores_le_o_proprio(): void
    {
        $cs = app(Visitantes::class)->gerarCartoes(9);
        Sanctum::actingAs($this->porteiro);

        // QR do VIS-0009 impresso antes da correcção: tem os códigos do 0001 ao 0009
        $qrAntigo = $cs->map(fn ($c) => 'FEMV:' . $c->token)->implode('');
        $this->postJson('/api/presencas/scan', ['codigo' => $qrAntigo])->assertOk()->assertJsonPath('cartao.codigo', 'VIS-0009');
    }

    public function test_tablet_sem_permissao_nao_atribui(): void
    {
        $c = app(Visitantes::class)->gerarCartoes(1)->first();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/presencas/visitas', ['cartao' => $c->token, 'nome' => 'A', 'motivo' => 'B'])->assertForbidden();
    }

    public function test_lista_de_pessoas_para_notificar(): void
    {
        $this->aparelho($this->chefe, 'chefe');
        Sanctum::actingAs($this->porteiro);
        $r = $this->getJson('/api/presencas/visitas/pessoas')->assertOk()->json();
        $chefe = collect($r)->firstWhere('nome', 'Chefe');
        $this->assertTrue($chefe['notificacoes']);
        $this->assertFalse(collect($r)->firstWhere('nome', 'Porteiro')['notificacoes']);
    }

    public function test_central_pagina_pdf_e_saida_manual(): void
    {
        $gestor = User::factory()->create()->givePermissionTo('acesso presencas');
        $this->actingAs($gestor)->get('/presencas/visitantes')->assertOk()->assertSee('Ainda não há cartões');
        $this->post('/presencas/visitantes/cartoes', ['quantidade' => 4])->assertRedirect();
        $this->assertSame(4, PresencaVisitanteCartao::count());

        $c = PresencaVisitanteCartao::first();
        $v = app(Visitantes::class)->atribuir($c, ['nome' => 'Maria', 'motivo' => 'Reunião'], $this->porteiro->id);
        $this->get('/presencas/visitantes')->assertOk()->assertSee('Maria')->assertSee('VIS-0004');
        $this->get('/presencas/visitantes/cartoes/pdf')->assertOk();

        $this->post("/presencas/visitantes/{$v->id}/saida")->assertRedirect();
        $this->assertNotNull($v->fresh()->saida_em);
        $this->assertSame($gestor->id, $v->fresh()->saida_por);

        $this->actingAs(User::factory()->create())->get('/presencas/visitantes')->assertForbidden();
    }
}
