<?php

namespace Tests\Feature;

use App\Models\FuelEquipamento;
use App\Models\Tank;
use App\Models\User;
use App\Services\MediasCombustivel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FuelFrotaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        $this->user = User::factory()->create(['name' => 'Gestora']);
        $this->user->givePermissionTo('acesso combustivel', 'combustivel medias', 'combustivel frota');
        $this->actingAs($this->user);
    }

    private function excel(array $linhas): UploadedFile
    {
        $x = new Spreadsheet();
        $x->getActiveSheet()->fromArray($linhas, null, 'A1', true);
        $f = tempnam(sys_get_temp_dir(), 'frota') . '.xlsx';
        (new Xlsx($x))->save($f);

        return new UploadedFile($f, 'frota.xlsx', null, null, true);
    }

    private function subir(UploadedFile $f, string $tipo = 'camiao')
    {
        return $this->post('/combustivel/equipamentos/lista', ['ficheiro' => $f, 'tipo' => $tipo]);
    }

    private function token($resposta): string
    {
        parse_str(parse_url($resposta->headers->get('Location'), PHP_URL_QUERY), $q);

        return $q['lista'];
    }

    public function test_lista_mostra_o_que_muda_e_so_grava_depois_de_confirmar(): void
    {
        FuelEquipamento::create(['chave' => 'ABC1', 'matricula' => 'ABC-1', 'tipo' => 'viatura', 'empresa' => 'Antiga', 'proprietario' => 'Rui']);
        FuelEquipamento::create(['chave' => 'IGUAL1', 'matricula' => 'IGUAL-1', 'tipo' => 'camiao', 'empresa' => 'FEM']);
        $r = $this->subir($this->excel([
            ['LISTA DE CAMIÕES 2026'], [],
            ['Nº', 'Proprietário', 'Transportadora', 'MATRÍCULA', 'Tipo'],
            [1, 'João', 'Portocargas', 'abc 1', ''],      // muda empresa e dono; o tipo que já tem fica
            [2, '', 'FEM', 'IGUAL-1', 'Camião'],          // igual; célula vazia não apaga
            [3, 'Ana', 'Bymoze', 'new-2', ''],            // novo, camião por omissão
            [4, 'Zé', 'Bymoze', 12345, 'Máquina'],        // matrícula numérica
            [5, 'X', 'Y', 'NEW 2', ''], [6, 'X', 'Y', '', ''], [7, 'X', 'Y', 'Q-1', 'Avião'],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(2, FuelEquipamento::count());
        $this->get($r->headers->get('Location'))->assertOk()->assertSee('2 novos')->assertSee('1 mudam')->assertSee('1 iguais')->assertSee('3 com erro')
            ->assertSee('já está na linha 6')->assertSee('Falta a matrícula')->assertSee('Avião');

        // outra pessoa não vê nem confirma a minha lista
        $token = $this->token($r);
        $outro = User::factory()->create()->givePermissionTo('combustivel frota');
        $this->actingAs($outro)->post('/combustivel/equipamentos/confirmar', ['lista' => $token])->assertSessionHasErrors('ficheiro');
        $this->assertSame(2, FuelEquipamento::count());

        $this->actingAs($this->user)->post('/combustivel/equipamentos/confirmar', ['lista' => $token])->assertSessionHas('success', '3 equipamentos gravados.');
        $this->post('/combustivel/equipamentos/confirmar', ['lista' => $token])->assertSessionHasErrors('ficheiro'); // não se grava duas vezes

        $e = FuelEquipamento::all()->keyBy('chave');
        $this->assertSame(['viatura', 'Portocargas', 'João', 'Gestora'], array_values($e['ABC1']->only(['tipo', 'empresa', 'proprietario', 'alterado_por'])));
        $this->assertSame(['camiao', 'Bymoze', 'Ana'], array_values($e['NEW2']->only(['tipo', 'empresa', 'proprietario'])));
        $this->assertSame(['maquina', '12345'], array_values($e['12345']->only(['tipo', 'matricula'])));
        $this->assertNull($e['IGUAL1']->alterado_por);
    }

    public function test_ficheiros_errados_sao_recusados(): void
    {
        $this->subir($this->excel([['Nome', 'Idade'], ['A', 1]]))->assertSessionHasErrors('ficheiro');
        $this->subir($this->excel([['Matrícula'], ['A-1']]))->assertSessionHasErrors('ficheiro');
        $this->subir($this->excel([['Matrícula', 'Empresa']]))->assertSessionHasErrors('ficheiro');
        $this->subir(UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'))->assertSessionHasErrors('ficheiro');
        $this->subir(UploadedFile::fake()->createWithContent('x.xlsx', 'nada disto'))->assertSessionHasErrors('ficheiro');
        $this->post('/combustivel/equipamentos/lista')->assertSessionHasErrors('ficheiro');
        $this->assertSame(0, FuelEquipamento::count());
    }

    public function test_csv_e_lista_descarregada_voltam_a_entrar(): void
    {
        $csv = UploadedFile::fake()->createWithContent('l.csv', "Matricula;Empresa;Dono;KMS anterior\nAAA-1;FEM;Nelo;39.157\n");
        $this->post('/combustivel/equipamentos/confirmar', ['lista' => $this->token($this->subir($csv))])->assertSessionHas('success', '1 equipamento gravado.');
        $this->assertSame(['Nelo', 39157.0], array_values(FuelEquipamento::sole()->only(['proprietario', 'leitura_inicial'])));

        $f = tempnam(sys_get_temp_dir(), 'm') . '.xlsx';
        file_put_contents($f, $this->get('/combustivel/equipamentos/modelo')->assertOk()->streamedContent());
        $r = $this->subir(new UploadedFile($f, 'm.xlsx', null, null, true));
        $this->get($r->headers->get('Location'))->assertSee('1 iguais')->assertSee('Nada para gravar');
    }

    public function test_motorista_vem_do_abastecimento_e_o_proprietario_da_lista(): void
    {
        $t = Tank::create(['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 10000, 'stock_atual' => 9000]);
        foreach ([[1000, 'Zito'], [1500, 'Nelo'], [2000, ''], [2500, 'zito']] as [$km, $mot]) {
            $this->post('/combustivel', ['tank_id' => $t->id, 'date' => '2026-12-01', 'plate' => 'ABC-1', 'start_counter' => 0, 'end_counter' => 100,
                'company' => 'FEM', 'driver' => $mot, 'tipo' => 'camiao', 'leitura_tipo' => 'km', 'leitura' => $km])->assertSessionHasNoErrors();
        }
        FuelEquipamento::sole()->update(['proprietario' => 'Dona Ana']);
        $g = fn ($f = []) => app(MediasCombustivel::class)->grupo('camioes', MediasCombustivel::filtros($f))['linhas'];
        $this->assertSame(['zito', 'Nelo'], $g()->sole()['motoristas']);
        $this->assertSame(['Nelo', null, 'zito'], array_column($g()->sole()['intervalos'], 'motorista'));
        $this->assertCount(1, $g(['q' => 'dona ana']));
        $this->get('/combustivel/medias/camioes')->assertSee('Dona Ana')->assertSee('Nelo');
        $this->get('/combustivel/equipamentos?q=ana')->assertOk()->assertSee('ABC-1')->assertSee('zito');
        $this->get('/combustivel/equipamentos?falta=proprietario')->assertDontSee('Editar ABC-1');
        $this->get('/combustivel/medias/camioes/excel')->assertOk();
        $this->actingAs(User::factory()->create())->get('/combustivel/equipamentos')->assertForbidden();
    }
}
