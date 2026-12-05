<?php

namespace Tests\Feature;

use App\Models\Discharge;
use App\Models\DischargeOperation;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperationLocationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso discharges', 'web');
        Role::findOrCreate('super-admin', 'web');
        $u = User::factory()->create();
        $u->givePermissionTo('acesso discharges');
        $this->actingAs($u);
    }

    private function dados(array $locais, int $principal = 0, string $navio = 'N'): array
    {
        return ['navio' => $navio, 'empresa' => 'E', 'locais' => $locais, 'local_principal' => $principal,
            'items' => [['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1000, 'quantidade' => 10]]];
    }

    private function criar(array $locais, int $principal = 0, string $navio = 'N'): DischargeOperation
    {
        $this->post('/operations', $this->dados($locais, $principal, $navio))->assertSessionHasNoErrors();

        return DischargeOperation::latest('id')->first();
    }

    private function nomes(DischargeOperation $op): array
    {
        return $op->locations()->orderBy('nome')->pluck('nome')->all();
    }

    public function test_cria_locais_com_nome_proprio_e_principal(): void
    {
        $op = $this->criar([['nome' => ' Armazém  da Beira ', 'tipo' => 'armazem'], ['nome' => 'Pátio Sul', 'tipo' => 'yard']], 1);
        $this->assertSame(['Armazém da Beira', 'Pátio Sul'], $this->nomes($op));
        $this->assertSame('Pátio Sul', $op->locations()->wherePivot('principal', true)->sole()->nome);
        $this->get("/operations/{$op->id}")->assertOk()->assertSee('Armazém da Beira');
        $this->get('/operations')->assertOk()->assertSee('Pátio Sul');
    }

    public function test_reutiliza_o_que_ja_existe_sem_duplicar(): void
    {
        $l = Location::create(['nome' => 'ARMAZÉM X', 'tipo' => 'armazem', 'ativo' => true]);
        $op = $this->criar([['nome' => 'armazém x', 'tipo' => 'armazem']]);
        $this->assertSame([$l->id], $op->locations()->pluck('locations.id')->all());
        $this->assertSame(1, Location::where('tipo', 'armazem')->whereRaw("LOWER(nome) LIKE '%x'")->count());
    }

    public function test_mudar_o_nome_quando_so_esta_operacao_usa_muda_o_proprio_local(): void
    {
        $op = $this->criar([['nome' => 'Velho', 'tipo' => 'armazem']]);
        $id = $op->locations()->value('locations.id');
        $this->put("/operations/{$op->id}", $this->dados([['id' => $id, 'nome' => 'Novo', 'tipo' => 'yard']]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['Novo'], $this->nomes($op));
        $this->assertSame('yard', Location::find($id)->tipo);
        $this->assertFalse(Location::where('nome', 'Velho')->exists());
    }

    public function test_mudar_o_nome_de_local_partilhado_nao_altera_a_outra_operacao(): void
    {
        $a  = $this->criar([['nome' => 'Comum', 'tipo' => 'armazem']], 0, 'A');
        $b  = $this->criar([['nome' => 'Comum', 'tipo' => 'armazem']], 0, 'B');
        $id = $a->locations()->value('locations.id');
        $d  = Discharge::create(['operation_id' => $b->id, 'location_id' => $id, 'data' => '2026-12-01', 'motorista' => 'm', 'matricula' => 'x', 'transportadora' => 't', 'numero_guia' => 'G', 'status' => 'loaded']);

        $this->put("/operations/{$b->id}", $this->dados([['id' => $id, 'nome' => 'Só do B', 'tipo' => 'armazem']], 0, 'B'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['Comum'], $this->nomes($a));
        $this->assertSame(['Só do B'], $this->nomes($b));
        $this->assertSame('Só do B', $d->fresh()->location->nome);
    }

    public function test_recusa_repetidos_vazios_e_operacao_sem_locais(): void
    {
        $l = fn ($n) => ['nome' => $n, 'tipo' => 'armazem'];
        $this->post('/operations', $this->dados([$l('A'), $l(' a ')]))->assertSessionHasErrors('locais');
        $this->post('/operations', $this->dados([$l('')]))->assertSessionHasErrors('locais.0.nome');
        $this->post('/operations', $this->dados([]))->assertSessionHasErrors('locais');
        $this->assertSame(0, DischargeOperation::count());
    }

    public function test_trocar_nomes_entre_dois_locais(): void
    {
        $op = $this->criar([['nome' => 'A', 'tipo' => 'armazem'], ['nome' => 'B', 'tipo' => 'yard']]);
        [$a, $b] = [$op->locations()->where('nome', 'A')->value('locations.id'), $op->locations()->where('nome', 'B')->value('locations.id')];
        $cam = fn ($g, $l) => Discharge::create(['operation_id' => $op->id, 'location_id' => $l, 'data' => '2026-12-01', 'motorista' => 'm', 'matricula' => 'x', 'transportadora' => 't', 'numero_guia' => $g, 'status' => 'loaded']);
        [$da, $db] = [$cam('G1', $a), $cam('G2', $b)];
        $this->put("/operations/{$op->id}", $this->dados([['id' => $a, 'nome' => 'B', 'tipo' => 'armazem'], ['id' => $b, 'nome' => 'A', 'tipo' => 'yard']]))->assertSessionHasNoErrors();
        $this->assertSame(['A', 'B'], $this->nomes($op));
        $this->assertSame('B', $da->fresh()->location->nome);
        $this->assertSame('A', $db->fresh()->location->nome);
    }

    public function test_id_de_local_alheio_nao_e_renomeado(): void
    {
        $alheio = Location::create(['nome' => 'Alheio', 'tipo' => 'armazem', 'ativo' => true]);
        $op = $this->criar([['id' => $alheio->id, 'nome' => 'Meu', 'tipo' => 'armazem']]);
        $this->assertSame('Alheio', $alheio->fresh()->nome);
        $this->assertSame(['Meu'], $this->nomes($op));
    }
    public function test_operacao_nova_grava_sem_plano_e_so_inicia_com_produtos(): void
    {
        // Sem produtos no plano: grava na mesma, como planeada
        $this->from('/dashboard')->post('/operations', ['navio' => 'SEM PLANO', 'empresa' => 'E', 'locais' => [['nome' => 'A1', 'tipo' => 'armazem']]])
            ->assertSessionHasNoErrors()->assertRedirect();
        $op = DischargeOperation::where('navio', 'SEM PLANO')->sole();
        $this->assertTrue($op->isPlanned());
        $this->assertSame(0, $op->items()->count());
        $this->get("/operations/{$op->id}")->assertOk();
        $this->get('/operations')->assertOk()->assertSee('SEM PLANO');

        // Iniciar sem plano é recusado, com a explicação
        $this->patch("/operations/{$op->id}/iniciar")->assertSessionHasErrors('archive');
        $this->assertTrue($op->fresh()->isPlanned());

        // As linhas que vêm por defeito sem quantidade ("Alta", "Baixa") não impedem de gravar
        $this->post('/operations', ['navio' => 'SO NOMES', 'empresa' => 'E', 'locais' => [['nome' => 'A1', 'tipo' => 'armazem']],
            'items' => [['nome' => 'Alta', 'unidade' => 'saco', 'peso_unitario_kg' => 1200, 'quantidade' => ''], ['nome' => 'Baixa', 'unidade' => 'saco', 'peso_unitario_kg' => 1000, 'quantidade' => '50']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Baixa'], DischargeOperation::where('navio', 'SO NOMES')->sole()->items()->pluck('nome')->all());

        // Com um erro, volta sempre às Operações (nunca a outra página) e a mensagem vem em português
        $this->from('/dashboard')->post('/operations', ['navio' => '', 'empresa' => 'E', 'locais' => [['nome' => 'A1', 'tipo' => 'armazem']]])
            ->assertRedirect(route('operations.index'))
            ->assertSessionHasErrors(['navio' => 'Indique o nome do navio.']);

        // Planeada: tirar todas as linhas deixa o plano vazio
        $op2 = $this->criar([['nome' => 'A1', 'tipo' => 'armazem']], 0, 'COM PLANO');
        $this->assertSame(1, $op2->items()->count());
        $this->put("/operations/{$op2->id}", ['navio' => 'COM PLANO', 'empresa' => 'E'])->assertSessionHasNoErrors();
        $this->assertSame(0, $op2->items()->count());
        $this->assertEquals(0, $op2->fresh()->quantidade_esperada);
    }
}
