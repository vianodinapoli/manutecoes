<?php

namespace Tests\Feature;

use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use App\Models\FuelRequest;
use App\Models\Tank;
use App\Models\User;
use App\Services\MediasCombustivel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FuelMediasTest extends TestCase
{
    use RefreshDatabase;

    private Tank $tank;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate('acesso combustivel', 'web');
        $u = User::factory()->create(['name' => 'Bomba']);
        $u->givePermissionTo('acesso combustivel', 'combustivel medias', 'combustivel frota', 'combustivel pedir');
        $this->tank = Tank::create(['nome' => 'A', 'owner' => 'FEM', 'capacidade' => 100000, 'stock_atual' => 90000]);
        $this->actingAs($u);
        Sanctum::actingAs($u);
    }

    private function dados(array $x = []): array
    {
        $litros = $x['litros'] ?? 100;
        unset($x['litros']);

        return $x + ['tank_id' => $this->tank->id, 'date' => '2026-12-01', 'plate' => 'ABC-1', 'start_counter' => 0, 'end_counter' => $litros,
            'company' => 'Portocargas', 'tipo' => 'camiao', 'leitura_tipo' => 'km', 'leitura' => 10000];
    }

    private function abastecer(array $x = [])
    {
        return $this->post('/combustivel', $this->dados($x))->assertSessionHasNoErrors();
    }

    private function grupo(string $g = 'camioes', array $f = []): array
    {
        return app(MediasCombustivel::class)->grupo($g, MediasCombustivel::filtros($f));
    }

    public function test_abastecer_actualiza_logo_a_media(): void
    {
        $this->abastecer(['litros' => 200])->assertSessionHas('success', fn ($m) => str_contains($m, 'ainda sem média'));
        $this->abastecer(['litros' => 160, 'leitura' => 10400])->assertSessionHas('success', fn ($m) => str_contains($m, '40,00 L/100 km'));
        // a mesma viatura escrita de outra forma, no tablet
        $this->postJson('/api/fuel/saidas', $this->dados(['plate' => 'abc 1', 'litros' => 190, 'leitura' => 10900]))->assertCreated()
            ->assertJsonPath('message', 'Abastecimento registado: 190L. Média de ABC-1: 38,89 L/100 km (este abastecimento: 38,00 L/100 km).');

        $l = $this->grupo()['linhas']->sole();
        $this->assertSame([350.0, 900.0, 38.89, 3], [$l['litros'], $l['feito'], $l['media'], $l['abastecimentos']]);

        // corrigir e eliminar também
        $ultimo = FuelLog::latest('id')->first();
        $this->putJson("/fuel-log/{$ultimo->id}", ['plate' => 'ABC-1', 'start_counter' => 0, 'end_counter' => 200, 'km' => 10800])->assertOk();
        $this->assertSame(45.0, $this->grupo()['linhas']->sole()['media']);
        $this->deleteJson("/fuel-log/{$ultimo->id}")->assertOk();
        $this->assertSame(40.0, $this->grupo()['linhas']->sole()['media']);
    }

    public function test_atender_um_pedido_actualiza_a_media_em_horas(): void
    {
        $pedir = function ($leitura, $litros) {
            $p = $this->postJson('/api/fuel/pedidos', ['matricula' => 'GER-02', 'leitura_tipo' => 'horimetro', 'leitura' => $leitura, 'operador' => 'Z',
                'quantidade' => $litros, 'local' => 'Pátio', 'local_tipo' => 'localizacao'])->assertCreated()->json('pedido.id');

            FuelRequest::whereKey($p)->update(['estado' => 'aprovado', 'aprovado_em' => now()]);

            return $this->postJson("/api/fuel/pedidos/$p/atender", ['tank_id' => $this->tank->id, 'start_counter' => 0, 'end_counter' => $litros, 'company' => 'FEM'])->assertOk();
        };
        $pedir(100.5, 50);
        $this->assertStringContainsString('Média de GER-02: 5,00 L/h', $pedir(120.5, 100)->json('message'));

        $l = $this->grupo('maquinas')['linhas']->sole();
        $this->assertSame(['maquina', 'FEM', 5.0], [$l['equipamento']->tipo, $l['equipamento']->empresa, $l['media']]);
        $this->assertSame(120.5, FuelLog::latest('id')->first()->horimetro);
    }

    public function test_leitura_e_obrigatoria_salvo_com_motivo(): void
    {
        $sem = $this->dados();
        unset($sem['leitura'], $sem['leitura_tipo']);
        $this->post('/combustivel', $sem)->assertSessionHasErrors('leitura');
        // revisão: os erros dos contadores e da leitura aparecem juntos
        $this->post('/combustivel', ['end_counter' => 0] + $sem)->assertSessionHasErrors(['end_counter', 'leitura']);
        $this->postJson('/api/fuel/saidas', ['end_counter' => 0] + $sem)->assertJsonValidationErrors(['end_counter', 'leitura']);
        $this->postJson('/api/fuel/saidas', $sem)->assertJsonValidationErrors('leitura');
        $this->postJson('/api/fuel/saidas', $sem + ['leitura_tipo' => 'nenhuma'])->assertJsonValidationErrors('sem_leitura');
        $this->assertSame(0, FuelLog::count());
        $this->assertSame(90000.0, $this->tank->fresh()->stock_atual);

        $this->postJson('/api/fuel/saidas', $sem + ['leitura_tipo' => 'nenhuma', 'sem_leitura' => 'Conta-km avariado'])->assertCreated();
        $this->postJson('/api/fuel/saidas', $sem + ['km' => 500])->assertCreated(); // tablet com a versão anterior
        $this->assertSame(['Conta-km avariado', null], FuelLog::orderBy('id')->pluck('sem_leitura')->all());
        $this->assertSame([null, 500], FuelLog::orderBy('id')->pluck('km')->all());
    }

    public function test_abastecimento_sem_leitura_soma_ao_intervalo_seguinte(): void
    {
        $this->abastecer();
        $this->abastecer(['litros' => 50, 'leitura_tipo' => 'nenhuma', 'leitura' => null, 'sem_leitura' => 'Avariado']);
        $this->abastecer(['litros' => 50, 'leitura' => 10000]); // mesma leitura: acumula
        $this->abastecer(['litros' => 100, 'leitura' => 10500]);
        $l = $this->grupo()['linhas']->sole();
        $this->assertSame([200.0, 500.0, 40.0, 1], [$l['litros'], $l['feito'], $l['media'], $l['sem_leitura']]);
        $this->assertSame([], $l['avisos']);
    }

    public function test_leitura_errada_fica_assinalada_e_nao_entra_na_media(): void
    {
        $this->abastecer();
        $this->abastecer(['litros' => 100, 'leitura' => 10250]);
        $this->abastecer(['litros' => 100, 'leitura' => 1050])->assertSessionHas('success', fn ($m) => str_contains($m, 'menor do que a anterior'));
        $this->abastecer(['litros' => 100, 'leitura' => 10750])->assertSessionHas('success', fn ($m) => str_contains($m, 'um salto demasiado grande'));
        $l = $this->grupo()['linhas']->sole();
        $this->assertSame([40.0, 2], [$l['media'], count($l['avisos'])]);
    }

    public function test_media_da_empresa_pesa_os_km_e_agrupa_pela_dona(): void
    {
        $this->abastecer();
        $this->abastecer(['litros' => 300, 'leitura' => 11000]);                                        // 30
        $this->abastecer(['plate' => 'DEF-2', 'company' => ' portocargas ']);
        $this->abastecer(['plate' => 'DEF-2', 'litros' => 60, 'leitura' => 10100, 'company' => 'Outra']); // 60, mas é da Portocargas
        $e = $this->grupo()['empresas']->sole();
        $this->assertSame(['Portocargas', 2, 32.73], [$e['nome'], $e['equipamentos'], $e['media']]);
        $this->assertCount(0, $this->grupo('viaturas')['linhas']);
        $this->assertCount(1, $this->grupo('camioes', ['q' => 'def'])['linhas']);
        $this->assertCount(2, $this->grupo('camioes', ['empresa' => 'PORTOCARGAS'])['linhas']);
    }

    public function test_alerta_quando_gasta_mais_do_que_o_normal_e_filtro_de_datas(): void
    {
        foreach ([['2026-11-01', 100, 10000], ['2026-11-05', 100, 10250], ['2026-11-10', 100, 10500], ['2026-11-20', 150, 10750]] as [$d, $lt, $km]) {
            $r = $this->abastecer(['date' => $d, 'litros' => $lt, 'leitura' => $km]);
        }
        $r->assertSessionHas('success', fn ($m) => str_contains($m, 'mais 50% do que o normal'));
        $this->assertSame(50, $this->grupo()['linhas']->sole()['alerta']);
        $l = $this->grupo('camioes', ['ate' => '2026-11-10'])['linhas']->sole();
        $this->assertSame([40.0, 3], [$l['media'], $l['abastecimentos']]);

        // registado com atraso, com data antiga: entra no sítio certo
        $this->abastecer(['date' => '2026-11-07', 'litros' => 20, 'leitura' => 10300]);
        $this->assertSame([], $this->grupo()['linhas']->sole()['avisos']);
    }

    public function test_paginas_sinal_classificar_e_permissoes(): void
    {
        $x = $this->dados(['plate' => '<b>Z9']);
        unset($x['tipo']);
        $this->post('/combustivel', $x)->assertSessionHas('success', fn ($m) => str_contains($m, 'por classificar'));
        $sinal = $this->getJson('/combustivel/medias/sinal')->assertOk()->json('s');
        $this->get('/combustivel/medias/camioes')->assertOk()->assertSee('Por classificar')->assertDontSee('<b>Z9', false);

        $e = FuelEquipamento::sole();
        $this->put("/combustivel/equipamentos/{$e->id}", ['tipo' => 'xpto'])->assertSessionHasErrors('tipo');
        $this->put("/combustivel/equipamentos/{$e->id}", ['tipo' => 'viatura', 'empresa' => 'Nitro'])->assertSessionHasNoErrors();
        $this->assertSame(['viatura', 'Nitro', 'Bomba'], [$e->fresh()->tipo, $e->fresh()->empresa, $e->fresh()->alterado_por]);
        $this->assertNotSame($sinal, $this->getJson('/combustivel/medias/sinal')->json('s'));
        $this->get('/combustivel/medias/viaturas')->assertOk()->assertSee('Nitro')->assertDontSee('Por classificar');
        foreach (['camioes', 'viaturas', 'maquinas'] as $g) {
            $this->get("/combustivel/medias/$g")->assertOk();
            $this->get("/combustivel/medias/$g/excel")->assertOk();
        }
        $this->get('/combustivel/medias/xpto')->assertNotFound();
        $this->getJson('/api/fuel')->assertOk()->assertJsonPath('equipamentos.0.km', 10000)->assertJsonPath('equipamentos.0.empresa', 'Portocargas')->assertJsonPath('equipamentos.0.motorista', null);

        // o último motorista e a última empresa preenchem o próximo abastecimento
        $this->abastecer(['plate' => '<b>Z9', 'driver' => ' Nelo ', 'leitura' => 10100, 'company' => 'FEM']);
        $this->abastecer(['plate' => '<b>Z9', 'leitura' => 10200, 'company' => '']);
        $this->getJson('/api/fuel')->assertJsonPath('equipamentos.0.motorista', 'Nelo')->assertJsonPath('equipamentos.0.empresa', 'FEM')->assertJsonPath('equipamentos.0.km', 10200);

        $this->actingAs(User::factory()->create())->get('/combustivel/medias/camioes')->assertForbidden();
    }

    public function test_sugere_o_tipo_pelo_que_os_outros_modulos_sabem(): void
    {
        \App\Models\Viatura::create(['marca' => 'T', 'modelo' => 'H', 'matricula' => 'VIA 100 MC', 'numero_chassi' => 'X', 'cor' => 'B', 'seguro' => '2027-01-01', 'ipo' => '2027-01-01']);
        \App\Models\Machine::create(['numero_interno' => 'EMP-01', 'tipo_equipamento' => 'E', 'marca' => 'M', 'modelo' => 'M', 'localizacao' => 'L', 'operador' => 'O', 'status' => 'Operacional']);
        foreach (['via-100-mc' => 'viatura', 'emp01' => 'maquina', 'NADA-1' => null] as $placa => $tipo) {
            $x = $this->dados(['plate' => $placa]);
            unset($x['tipo']);
            $this->post('/combustivel', $x);
            $this->assertSame($tipo, FuelEquipamento::where('chave', FuelEquipamento::chave($placa))->sole()->tipo);
        }
    }

    /** A folha da Bymoze de 30/07/2026, feita à mão pela equipa. */
    public function test_folha_do_dia_da_bymoze(): void
    {
        $folha = [['AOM 280 MC', 'TETE', 39157, 40350, 430, 'Hermínio', 36.04], ['AOM 464 MC', 'TETE/MANICA', 42737, 44061, 460, 'Paulo', 34.74],
            ['AKH 678 MP', 'TETE/FAW', 145598, 146831, 385, 'Pedro', 31.22], ['AKH 829 MP', 'TETE', 149439, 150640, 419, 'Ibraimo', 34.89],
            ['AAA 835 ZB', 'TETE', 366685, 367894, 418, 'Omar', 34.57], ['AAA 845 ZB', 'TETE', 4997, 6203, 415, 'Esmael', 34.41],
            ['AAA 846 ZB', 'TETE', 246853, 248053, 392, 'Nelson', 32.67], ['AGP 184 MP', 'Tete', 476873, 478071, 440, 'José', 36.73]];
        foreach ($folha as [$m, $d, $ant, $act, $l, $mot]) {
            FuelEquipamento::create(['chave' => FuelEquipamento::chave($m), 'matricula' => $m, 'tipo' => 'camiao', 'empresa' => 'BYMOZE', 'leitura_inicial' => $ant]);
            $this->abastecer(['date' => '2026-07-30', 'plate' => $m, 'litros' => $l, 'leitura' => $act, 'driver' => $mot, 'destino' => $d, 'company' => 'BYMOZE']);
        }
        $this->abastecer(['date' => '2026-07-31', 'plate' => 'AOM 280 MC', 'litros' => 100, 'leitura' => 40650]); // outro dia: não entra

        $e = app(MediasCombustivel::class)->folha('camioes', '2026-07-30', 'Bymoze')['empresas']->sole();
        $esperado = collect($folha)->keyBy(0);
        foreach ($e['linhas'] as $l) {
            [$m, $d, $ant, $act, $lt, $mot, $media] = $esperado[$l['equipamento']->matricula];
            $this->assertEquals([$d, $ant, $act, $act - $ant, $lt, $media, $mot, null], [$l['destino'], $l['anterior'], $l['actual'], $l['feito'], $l['litros'], $l['media'], $l['motorista'], $l['nota']]);
        }
        $this->assertEquals([8, 9764, 3359, 34.4], [$e['linhas']->count(), $e['feito'], $e['litros'], $e['media']]);

        $g = $this->grupo('camioes', ['ate' => '2026-07-30']);
        $tete = $g['porDestino']->first(fn ($x) => strtoupper($x['nome']) === 'TETE'); // TETE e Tete são o mesmo
        $this->assertSame([6, 6], [$tete['vezes'], $tete['equipamentos']]);
        $this->assertSame(36.73, $g['porMotorista']->firstWhere('nome', 'José')['media']);

        $this->get('/combustivel/medias/camioes/folha?data=2026-07-30')->assertOk()->assertSee('BYMOZE')->assertSee('TETE/MANICA')->assertSee('34,40');
        $this->get('/combustivel/medias/camioes/folha?data=2026-07-30&excel=1')->assertOk();
        $this->get('/combustivel/medias/camioes/folha?data=xpto')->assertOk();
        $this->get('/combustivel/medias/camioes')->assertOk()->assertSee('Por destino')->assertSee('Hermínio');
        $this->get('/combustivel/medias/camioes/excel')->assertOk();
        $this->getJson('/api/fuel')->assertOk()->assertJsonCount(3, 'destinos');
        $this->get('/combustivel')->assertOk();
        $this->get('/combustivel/exportar/excel')->assertOk();
    }

    public function test_folha_explica_as_linhas_sem_media_e_leitura_inicial_absurda(): void
    {
        $this->abastecer(['plate' => 'A-1']);
        $this->abastecer(['plate' => 'B-1', 'leitura_tipo' => 'nenhuma', 'leitura' => null, 'sem_leitura' => 'Avariado']);
        FuelEquipamento::create(['chave' => 'C1', 'matricula' => 'C-1', 'tipo' => 'camiao', 'empresa' => 'Outra', 'leitura_inicial' => 500]);
        $this->abastecer(['plate' => 'C-1', 'leitura' => 90000]);
        $notas = app(MediasCombustivel::class)->folha('camioes', '2026-12-01')['empresas']->flatMap(fn ($e) => $e['linhas'])->mapWithKeys(fn ($l) => [$l['equipamento']->matricula => $l['nota']]);
        $this->assertSame('Sem leitura anterior para comparar', $notas['A-1']);
        $this->assertSame('Sem leitura: Avariado', $notas['B-1']);
        $this->assertSame('Leitura: salto demasiado grande', $notas['C-1']);
    }

    public function test_medias_por_empresa_selecionados_em_pdf_e_excel(): void
    {
        $this->abastecer(['plate' => 'A-1', 'company' => 'Portocargas', 'litros' => 100, 'leitura' => 1000]);
        $this->abastecer(['plate' => 'A-1', 'company' => 'Portocargas', 'litros' => 100, 'leitura' => 1500]);
        $this->abastecer(['plate' => 'B-2', 'company' => 'Bymoze', 'litros' => 50, 'leitura' => 2000]);
        $this->abastecer(['plate' => 'B-2', 'company' => 'Bymoze', 'litros' => 60, 'leitura' => 2200]);
        $this->abastecer(['plate' => 'C-3', 'company' => 'Bymoze', 'litros' => 50, 'leitura' => 100]);
        [$a, $b] = [FuelEquipamento::where('chave', 'A1')->value('id'), FuelEquipamento::where('chave', 'B2')->value('id')];

        // A página mostra uma secção por empresa, com a caixa para marcar cada camião
        $this->get('/combustivel/medias/camioes')->assertOk()
            ->assertSeeInOrder(['data-marcar-empresa', 'Portocargas', 'A-1', 'data-marcar-empresa', 'Bymoze', 'B-2', 'C-3'], false)
            ->assertSee("data-marcar=\"{$a}\"", false);

        $pdf = $this->get("/combustivel/medias/camioes/selecionados?formato=pdf&ids[]={$a}&ids[]={$b}")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('.pdf', $pdf->headers->get('content-disposition'));

        $xlsx = $this->get("/combustivel/medias/camioes/selecionados?formato=excel&ids[]={$b}")->assertOk();
        $f = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($f, $xlsx->streamedContent());
        $ws = \PhpOffice\PhpSpreadsheet\IOFactory::load($f)->getActiveSheet();
        $this->assertSame('portrait', $ws->getPageSetup()->getOrientation());
        $folha = $ws->toArray();
        $texto = json_encode($folha, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('BYMOZE', mb_strtoupper($texto));
        $this->assertStringContainsString('B-2', $texto);
        $this->assertStringNotContainsString('A-1', $texto); // só os marcados
        $this->assertStringNotContainsString('C-3', $texto);

        $this->getJson('/combustivel/medias/camioes/selecionados?formato=pdf')->assertJsonValidationErrors('ids');
    }

    public function test_motorista_registado_com_passaporte_e_a_sua_media(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->abastecer(['plate' => 'A-1', 'driver' => 'João Mavie', 'litros' => 100, 'leitura' => 1000]);
        $this->abastecer(['plate' => 'A-1', 'driver' => 'joão  mavie', 'litros' => 40, 'leitura' => 1100]);   // mesmo nome, escrito diferente
        $this->abastecer(['plate' => 'A-1', 'driver' => 'J. Mavie', 'litros' => 60, 'leitura' => 1300]);      // "outro nome"
        $this->abastecer(['plate' => 'A-1', 'driver' => 'Outro', 'litros' => 90, 'leitura' => 1400]);

        // Aparece nos abastecimentos por registar
        $this->get('/combustivel/motoristas')->assertOk()->assertSee('João Mavie')->assertSee('Outro');

        $this->post('/combustivel/motoristas', ['nome' => 'João Mavie', 'outros_nomes' => 'J. Mavie, joao mavie', 'empresa' => 'Portocargas',
            'passaporte_numero' => 'AB123456', 'passaporte_validade' => '2020-01-01',
            'carta_conducao' => 'CC778', 'carta_validade' => '2030-05-31',
            'passaporte' => \Illuminate\Http\UploadedFile::fake()->image('p.jpg')])->assertSessionHasNoErrors()->assertRedirect();
        $m = \App\Models\Motorista::sole();
        $this->assertSame('joão mavie', $m->chave);
        $this->assertSame(['J. Mavie', 'joao mavie'], $m->outros_nomes);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($m->passaporte_path);
        $this->assertStringStartsWith("motoristas/{$m->id}/", $m->passaporte_path);

        // Ficha: 2 intervalos dele (100 km com 40 L e 200 km com 60 L) = 100 L / 300 km; o do "Outro" não conta
        $r = app(MediasCombustivel::class)->doMotorista($m, MediasCombustivel::filtros([]));
        $this->assertSame([2, 300.0, 33.33], [$r['vezes'], $r['feito'], $r['media']]);
        $this->get("/combustivel/motoristas/{$m->id}")->assertOk()->assertSee('AB123456')->assertSee('expirado')->assertSee('31/05/2030')->assertDontSee('expirada')->assertSee('33,33')
            ->assertSee(route('motoristas.passaporte', $m), false);
        $this->get("/combustivel/motoristas/{$m->id}/passaporte")->assertOk()->assertHeader('content-type', 'image/jpeg');

        // Nas médias, o nome leva à ficha
        $this->get('/combustivel/medias/camioes')->assertSee(route('motoristas.show', $m), false);

        // O mesmo nome não pode ficar em dois motoristas
        $this->post('/combustivel/motoristas', ['nome' => 'Joao Mavie Filho', 'outros_nomes' => 'J. Mavie'])->assertSessionHasErrors('nome');

        // Eliminar apaga também o ficheiro do passaporte
        $ficheiro = $m->passaporte_path;
        $this->delete("/combustivel/motoristas/{$m->id}")->assertRedirect('/combustivel/motoristas');
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($ficheiro);
        $m = \App\Models\Motorista::create(['nome' => 'João Mavie']);

        // Sem a página da frota, nada de dados pessoais nem passaporte
        $u = \App\Models\User::factory()->create();
        $u->givePermissionTo('combustivel medias');
        $this->actingAs($u);
        $this->get("/combustivel/motoristas/{$m->id}")->assertForbidden();
        $this->get("/combustivel/motoristas/{$m->id}/passaporte")->assertForbidden();
        $this->delete("/combustivel/motoristas/{$m->id}")->assertForbidden();
        $this->get('/combustivel/medias/camioes')->assertOk()->assertDontSee(route('motoristas.show', $m), false);
    }

    public function test_motoristas_na_frota_com_foto_ou_iniciais(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        // O separador "Motoristas" está dentro de Frota e proprietários
        $this->get('/combustivel/equipamentos')->assertOk()->assertSee(route('motoristas.index'), false)->assertSee('Motoristas');

        // Registar com foto
        $this->post('/combustivel/motoristas', ['nome' => 'Ana Maria Cossa', 'telefone' => '+258 84 000 0000',
            'carta_validade' => now()->addDays(10)->toDateString(),
            'foto' => \Illuminate\Http\UploadedFile::fake()->image('f.jpg', 300, 300)])->assertSessionHasNoErrors();
        $ana = \App\Models\Motorista::where('nome', 'Ana Maria Cossa')->sole();
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($ana->foto_path);

        // Sem foto: iniciais (primeiro e último nome)
        $this->post('/combustivel/motoristas', ['nome' => 'Zé Luís Bila'])->assertSessionHasNoErrors();
        $ze = \App\Models\Motorista::where('nome', 'Zé Luís Bila')->sole();
        $this->assertSame('ZB', $ze->iniciais());
        $this->assertSame($ze->cor(), \App\Models\Motorista::corDe('zé luís bila'));

        $this->get('/combustivel/motoristas')->assertOk()
            ->assertSee(route('motoristas.foto', $ana), false)          // a foto dela
            ->assertSee('>ZB<', false)                                   // as iniciais dele
            ->assertSee('Expira')                                        // carta a expirar em 10 dias
            ->assertSee('Documentos a tratar');

        // Tirar a foto volta às iniciais e apaga o ficheiro
        $ficheiro = $ana->foto_path;
        $this->put("/combustivel/motoristas/{$ana->id}", ['nome' => 'Ana Maria Cossa', 'remover_foto' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($ana->fresh()->foto_path);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($ficheiro);

        // "Editar" na lista abre a ficha com a janela aberta
        $this->get("/combustivel/motoristas/{$ze->id}?editar=1")->assertOk()->assertSee('Editar motorista');
    }

    public function test_pdf_dos_selecionados_tem_um_cartao_por_camiao_com_o_motorista(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $km = ['A-1' => 1000, 'B-2' => 5000];
        foreach (['2026-09-10', '2026-10-10', '2026-11-10', '2026-12-01'] as $n => $data) {
            foreach (['A-1' => [36, 'João Mavie'], 'B-2' => [31, 'Artur Cossa']] as $plate => [$l, $quem]) {
                $this->abastecer(['plate' => $plate, 'date' => $data, 'driver' => $quem, 'litros' => $l + $n * 2, 'leitura' => $km[$plate] += 100]);
            }
        }
        $this->post('/combustivel/motoristas', ['nome' => 'João Mavie', 'passaporte_numero' => 'AB123456', 'notas' => 'Faz a rota da Beira',
            'foto' => \Illuminate\Http\UploadedFile::fake()->image('f.jpg', 600, 800)])->assertSessionHasNoErrors();
        $m = \App\Models\Motorista::sole();
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($m->foto_path);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $m->fotoParaPdf());
        $this->get("/combustivel/motoristas/{$m->id}/foto")->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->get("/combustivel/motoristas/{$m->id}")->assertSee(route('motoristas.foto', $m), false);

        $ids = FuelEquipamento::whereIn('chave', ['A1', 'B2'])->pluck('id');
        $pdf = $this->get('/combustivel/medias/camioes/selecionados?formato=pdf&' . http_build_query(['ids' => $ids->all()]))->assertOk()->getContent();
        if ($dump = env('PDF_DUMP')) {
            file_put_contents($dump, $pdf);
        }
        // Na vertical, o resumo e os cartões dos dois camiões cabem numa folha
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        $this->assertMatchesRegularExpression('#/MediaBox\s*\[\s*0\.?0*\s+0\.?0*\s+595\.\d+\s+841\.\d+#', $pdf);

        // Eliminar o motorista apaga a pasta dele toda (foto e passaporte)
        $foto = $m->foto_path;
        $this->delete("/combustivel/motoristas/{$m->id}");
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($foto);
    }
}
