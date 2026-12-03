<?php

namespace Tests\Feature;

use App\Models\DischargeOperation;
use App\Models\FuelRequest;
use App\Models\Tank;
use App\Models\User;
use App\Support\HomeRedirect;
use App\Support\Paginas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissoesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['gestor', 'utilizador', 'super-admin'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        Role::findByName('super-admin', 'web')->givePermissionTo(Permission::all());
    }

    private function pessoa(string $cargo, string ...$perms): User
    {
        $u = User::factory()->create(['name' => ucfirst($cargo)])->assignRole($cargo);

        return $perms ? $u->givePermissionTo(...$perms) : $u;
    }

    private function pedido(array $x = []): FuelRequest
    {
        return FuelRequest::create($x + ['matricula' => 'ABC-' . FuelRequest::count(), 'leitura_tipo' => 'km', 'leitura' => 100, 'operador' => 'Z', 'quantidade' => 50, 'local' => 'FEM', 'local_tipo' => 'empresa', 'pedido_por_nome' => 'Campo']);
    }

    /** O gestor vê todas as páginas e por isso aprova sempre; os outros nunca, mesmo com a página. */
    public function test_so_gestor_ou_super_admin_aprovam(): void
    {
        $bomba = $this->pessoa('utilizador', 'acesso combustivel', 'combustivel lista');
        $com = [
            [$this->pessoa('utilizador', Paginas::APROVAR), false],          // tem a página mas não é gestor
            [$this->pessoa('gestor', 'acesso combustivel', 'combustivel lista'), true],  // o gestor vê todas as páginas
            [$bomba, false],
            [$this->pessoa('gestor', Paginas::APROVAR), true],
            [$this->pessoa('super-admin'), true],
        ];
        foreach ($com as [$u, $pode]) {
            $p = $this->pedido();
            $this->actingAs($u, 'web')->get('/combustivel/aprovacoes')->assertStatus($pode ? 200 : 403);
            $this->get('/combustivel/aprovacoes/contagem')->assertStatus($pode ? 200 : 403);
            $this->post("/combustivel/aprovacoes/{$p->id}/aprovar")->assertStatus($pode ? 302 : 403);
            $this->assertSame($pode ? 'aprovado' : 'pendente', $p->fresh()->estado);

            $q = $this->pedido();
            Sanctum::actingAs($u);
            $this->getJson('/api/fuel/pedidos/por-aprovar')->assertStatus($pode ? 200 : 403);
            $this->postJson("/api/fuel/pedidos/{$q->id}/aprovar")->assertStatus($pode ? 200 : 403);
            $this->postJson("/api/fuel/pedidos/{$this->pedido()->id}/recusar", ['motivo' => 'Sem verba'])->assertStatus($pode ? 200 : ($u->can('acesso combustivel') ? 422 : 403));
            $this->assertSame([$pode ? 'aprovado' : 'pendente', $pode ? $u->name : null], [$q->fresh()->estado, $q->fresh()->aprovado_por_nome]);
            $this->getJson('/api/eu')->assertOk()->assertJsonPath('aprova_combustivel', $pode);
        }
    }

    public function test_bomba_so_atende_depois_de_aprovado(): void
    {
        $t = Tank::create(['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 1000, 'stock_atual' => 500]);
        $bomba = $this->pessoa('utilizador', 'acesso combustivel');
        $p = $this->pedido();
        $dados = ['tank_id' => $t->id, 'start_counter' => 0, 'end_counter' => 50, 'company' => 'FEM'];

        Sanctum::actingAs($bomba);
        $this->getJson('/api/fuel/pedidos/pendentes')->assertJsonCount(0, 'pedidos')->assertJsonPath('por_aprovar', 1);
        $this->postJson("/api/fuel/pedidos/{$p->id}/atender", $dados)->assertStatus(422)->assertJsonValidationErrors('pedido');
        $this->actingAs($bomba, 'web')->postJson("/combustivel/pedidos/{$p->id}/atender", $dados)->assertStatus(422);
        $this->get('/combustivel/pedidos')->assertSee('à espera')->assertDontSee('data-pedido="', false);
        $this->assertSame(500.0, $t->fresh()->stock_atual);

        $g = $this->pessoa('gestor', Paginas::APROVAR);
        Sanctum::actingAs($g);
        $this->postJson("/api/fuel/pedidos/{$p->id}/aprovar")->assertOk();
        $this->postJson("/api/fuel/pedidos/{$p->id}/aprovar")->assertStatus(422); // não se aprova duas vezes
        Sanctum::actingAs($bomba);
        $this->getJson('/api/fuel/pedidos/pendentes')->assertJsonCount(1, 'pedidos')->assertJsonPath('pedidos.0.aprovado_por', 'Gestor');
        $this->postJson("/api/fuel/pedidos/{$p->id}/atender", $dados)->assertOk();
        $this->assertSame(['aprovado', 'atendido'], array_column($p->fresh()->eventos, 'acao'));
        $this->assertSame(450.0, $t->fresh()->stock_atual);
    }

    public function test_matricula_com_pedido_aprovado_nao_aceita_outro_e_quem_pediu_pode_cancelar(): void
    {
        $campo = $this->pessoa('utilizador', 'combustivel pedir');
        $p = $this->pedido(['matricula' => 'XX-1', 'estado' => 'aprovado', 'aprovado_em' => now(), 'pedido_por' => $campo->id]);
        Sanctum::actingAs($campo);
        $this->postJson('/api/fuel/pedidos', ['matricula' => 'XX-1', 'leitura_tipo' => 'km', 'leitura' => 1, 'operador' => 'o', 'quantidade' => 5, 'local' => 'l', 'local_tipo' => 'empresa'])->assertJsonValidationErrors('matricula');
        $this->postJson("/api/fuel/pedidos/{$p->id}/cancelar")->assertOk();
    }

    /** Cada página: quem a tem abre-a e vê-a no menu; com todas as outras menos essa, nem abre nem vê. */
    public function test_cada_pagina_so_abre_a_quem_foi_atribuida(): void
    {
        $todas = array_keys(Paginas::todas());
        foreach (Paginas::todas() as $perm => $pg) {
            if (! $pg['rota'] || $perm === Paginas::APROVAR) {
                continue;
            }
            $url = $pg['rota'] === 'fuel.medias' ? route('fuel.medias', 'camioes') : route($pg['rota']);

            $sem = $this->pessoa('utilizador', ...array_diff($todas, [$perm]));
            $this->actingAs($sem, 'web')->get($url)->assertForbidden();

            $so = $this->pessoa('utilizador', $perm);
            $r = $this->actingAs($so, 'web')->get($url);
            $this->assertSame(200, $r->status(), "$perm não abre $url");
            $this->assertSame($url, HomeRedirect::para($so));

            // no menu só aparece essa página
            $menu = strstr(strstr($r->getContent(), 'class="sb-nav"'), '</nav>', true);
            $this->assertStringContainsString($url . '"', $menu, "$perm não aparece no menu");
            foreach (Paginas::todas() as $outra => $o) {
                if ($outra !== $perm && $o['rota'] && $o['rota'] !== 'fuel.medias') {
                    $this->assertStringNotContainsString('href="' . route($o['rota']) . '"', $menu, "com só $perm aparece $outra");
                }
            }
        }
    }

    public function test_sem_paginas_vai_para_o_perfil_e_403_explica(): void
    {
        $u = $this->pessoa('utilizador');
        $this->assertSame(route('profile.edit'), HomeRedirect::para($u));
        $this->actingAs($u, 'web')->get('/dashboard')->assertForbidden()->assertSee('Não tem acesso a esta página');
        $this->get('/consumo')->assertForbidden();
        Sanctum::actingAs($u);
        foreach (['/api/stock', '/api/machines', '/api/requisitions', '/api/operations', '/api/contentores', '/api/fuel', '/api/fuel/pedidos', '/api/fuel/pedidos/lista', '/api/push/chave'] as $api) {
            $this->getJson($api)->assertForbidden();
        }
        $this->postJson('/api/fuel/pedidos', [])->assertForbidden();
        $this->postJson("/api/fuel/pedidos/{$this->pedido()->id}/recusar", ['motivo' => 'qualquer'])->assertForbidden();
    }

    public function test_arquivo_abre_e_reactiva_sem_ter_operacoes(): void
    {
        $op = DischargeOperation::create(['navio' => 'N', 'status' => 'archived', 'empresa' => 'FEM']);
        $u = $this->pessoa('utilizador', 'acesso arquivo');
        $this->actingAs($u, 'web')->get('/operations/archive')->assertOk();
        $this->get("/operations/{$op->id}/relatorio")->assertOk();
        $this->get("/operations/{$op->id}")->assertForbidden();
    }

    public function test_ficha_do_utilizador_atribui_so_o_que_se_marca(): void
    {
        $sa = $this->pessoa('super-admin');
        $u = $this->pessoa('utilizador', 'acesso caixa');
        $this->actingAs($sa, 'web')->get('/admin/users')->assertOk()->assertSee('Aprovar pedidos')->assertSee('Médias de consumo');
        $this->put("/admin/users/{$u->id}", ['name' => 'N', 'email' => $u->email, 'role' => 'gestor', 'permissoes' => [Paginas::APROVAR, 'combustivel medias', 'gerir utilizadores']])->assertSessionHasNoErrors();
        // O gestor vê todas as páginas: as marcadas não ficam guardadas
        $this->assertSame([], $u->fresh()->getDirectPermissions()->pluck('name')->all());
        $this->assertTrue(Paginas::podeAprovar($u->fresh()) && $u->fresh()->can('combustivel medias') && $u->fresh()->can('acesso caixa'));

        $this->put("/admin/users/{$u->id}", ['name' => 'N', 'email' => $u->email, 'role' => 'utilizador', 'permissoes' => [Paginas::APROVAR, 'combustivel medias', 'gerir utilizadores']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([Paginas::APROVAR, 'combustivel medias'], $u->fresh()->getAllPermissions()->pluck('name')->all());
        $this->assertFalse(Paginas::podeAprovar($u->fresh()));
        $this->actingAs($u->fresh(), 'web')->get('/admin/users')->assertForbidden();
    }

    /** A migração não tira nem dá acesso a ninguém. */
    public function test_migracao_mantem_o_acesso_de_cada_um(): void
    {
        $m = require database_path('migrations/2026_12_01_190000_aprovacao_de_pedidos_e_permissoes_por_pagina.php');
        $m->down();
        $novas = ['combustivel pedir', 'combustivel lista', 'combustivel medias', 'combustivel frota', Paginas::APROVAR, 'dashboard descargas', 'dashboard saidas', 'acesso saidas', 'acesso contentores', 'acesso arquivo', 'acesso consumo', 'acesso requisicoes', 'acesso fornecedores'];
        Permission::whereIn('name', $novas)->get()->each->delete();
        foreach (['gestor', 'utilizador'] as $r) {
            Role::findByName($r, 'web')->givePermissionTo('acesso dashboard');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $bomba  = $this->pessoa('utilizador', 'acesso combustivel');
        $gestor = $this->pessoa('gestor', 'acesso combustivel', 'acesso pedidos');
        $porto  = $this->pessoa('gestor', 'acesso discharges');
        $campo  = $this->pessoa('utilizador');
        DB::table('fuel_requests')->insert(['matricula' => 'A', 'leitura_tipo' => 'km', 'leitura' => 1, 'operador' => 'o', 'quantidade' => 1, 'local' => 'l', 'local_tipo' => 'empresa', 'estado' => 'cancelado', 'pedido_por' => $campo->id]);
        $sa = $this->pessoa('super-admin');
        $m->up();

        $tem = fn (User $u) => $u->fresh()->getDirectPermissions()->pluck('name')->all();
        $comb = ['acesso combustivel', 'combustivel pedir', 'combustivel lista', 'combustivel medias', 'combustivel frota', 'acesso dashboard'];
        $this->assertEqualsCanonicalizing($comb, $tem($bomba));
        $this->assertEqualsCanonicalizing([...$comb, 'acesso pedidos', 'acesso requisicoes', 'acesso fornecedores', Paginas::APROVAR], $tem($gestor));
        $this->assertEqualsCanonicalizing(['acesso dashboard', 'acesso discharges', 'dashboard descargas', 'dashboard saidas', 'acesso saidas', 'acesso contentores', 'acesso arquivo'], $tem($porto));
        $this->assertEqualsCanonicalizing(['acesso dashboard', 'combustivel pedir'], $tem($campo));
        $this->assertSame([], $tem($sa));
        $this->assertTrue($sa->fresh()->can('combustivel frota') && $sa->fresh()->can('requisicoes-material'));
        $this->assertSame([], Role::findByName('utilizador', 'web')->fresh()->permissions->pluck('name')->all());
        // Mais tarde o gestor passou a ver todas as páginas: todos os gestores aprovam
        $this->assertSame([true, true, true], array_map(fn ($u) => Paginas::podeAprovar($u->fresh()), [$gestor, $porto, $sa]));
    }

    /** Uma página criada depois de o super-admin ter recebido as permissões também lhe aparece. */
    public function test_super_admin_tem_as_paginas_novas(): void
    {
        $sa = $this->pessoa('super-admin');
        Permission::findOrCreate('pagina inventada depois', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue($sa->fresh()->can('pagina inventada depois'));
        Sanctum::actingAs($sa);
        $this->getJson('/api/eu')->assertOk()->assertJsonFragment(['pagina inventada depois']);
        $this->assertFalse($this->pessoa('gestor')->can('pagina inventada depois'));
    }
}
