<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MachineController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\StockItemController;
use App\Http\Controllers\MaterialPurchaseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\FuelController;
use App\Http\Controllers\FuelEquipamentoController;
use App\Http\Controllers\FuelMediasController;
use App\Http\Controllers\FuelRequestController;
use App\Http\Controllers\FuelTankController;
use App\Http\Controllers\Api\FuelApiController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\RequisitionController;
use App\Http\Controllers\DischargeController;
use App\Http\Controllers\MovimentoArmazemController;
use App\Http\Controllers\ViaturaController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\RequisicaoMaterialController;
use App\Http\Controllers\DischargeOperationController;
use App\Http\Controllers\SaidaController;
use App\Http\Controllers\SaidaCargaController;
use App\Http\Controllers\SaidaPesagemController;
use App\Http\Controllers\DashboardDescargasController;
use App\Http\Controllers\DashboardSaidasController;
use App\Http\Controllers\ContentorController;
use App\Http\Controllers\Api\CartaNovaApiController;



// ── Página inicial ──────────────────────────────────────────
Route::get('/', function () {
    return auth()->check()
        ? redirect(\App\Support\HomeRedirect::para(auth()->user()))
        : view('auth.login');
});

// ── Dashboard ───────────────────────────────────────────────
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', 'permission:acesso dashboard'])
    ->name('dashboard');

Route::prefix('dashboard')->middleware('auth')->group(function () {
    Route::get('/descargas', [DashboardDescargasController::class, 'index'])->name('dashboard.descargas')->middleware('permission:dashboard descargas');
    Route::get('/saidas',    [DashboardSaidasController::class,    'index'])->name('dashboard.saidas')->middleware('permission:dashboard saidas');
});

// ── Rotas protegidas ────────────────────────────────────────
Route::middleware('auth')->group(function () {

    // Contador de novidades (menu, separador e ícone da app)
    Route::get('/novidades', \App\Http\Controllers\NovidadesController::class)->name('novidades');

    // Perfil
    Route::get('/profile',    [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile',  [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Download de ficheiros de manutenção
    Route::get('/download-file/{id}', function ($id) {
        $file = \App\Models\MaintenanceFile::findOrFail($id);
        return response()->file(storage_path('app/public/' . $file->filepath));
    })->name('file.download')->middleware('permission:acesso manutencoes|acesso equipamentos');

    // ── Equipamentos / Máquinas ─────────────────────────────
    Route::middleware('permission:acesso equipamentos')->group(function () {
        Route::resource('machines', MachineController::class);
        Route::get('exportar-maquinas/export', [MachineController::class, 'export'])->name('machines.export');
        Route::get('maintenances/create-from-machine/{machine}', [MaintenanceController::class, 'createFromMachine'])
            ->name('maintenances.createFromMachine');
    });

    // ── Manutenções ─────────────────────────────────────────
    Route::middleware('permission:acesso manutencoes')->group(function () {
        Route::resource('maintenances', MaintenanceController::class);
    });

    // ── Stock ───────────────────────────────────────────────
    Route::middleware('permission:acesso stock')->group(function () {
        Route::resource('stock-items', StockItemController::class);
        Route::get('exportar-inventario', [StockItemController::class, 'export'])->name('stock-items.export');
    });

    // ── Movimentos de Armazém ───────────────────────────────
    Route::middleware('permission:acesso movimentos')->group(function () {
        Route::get('/movimentos/pdf',            [MovimentoArmazemController::class, 'exportPdf'])->name('movimentos.pdf');
        Route::get('/movimentos',                [MovimentoArmazemController::class, 'index'])    ->name('movimentos.index');
        Route::post('/movimentos',               [MovimentoArmazemController::class, 'store'])    ->name('movimentos.store');
        Route::put('/movimentos/{movimento}',    [MovimentoArmazemController::class, 'update'])   ->name('movimentos.update');
        Route::delete('/movimentos/{movimento}', [MovimentoArmazemController::class, 'destroy'])  ->name('movimentos.destroy');
        Route::get('/api/produtos/{produto}/stock', [MovimentoArmazemController::class, 'stockAtual'])->name('api.produto.stock');
    });

    // ── Viaturas ────────────────────────────────────────────
    Route::middleware('permission:acesso viaturas')->group(function () {
        Route::get('/viaturas/export', [ViaturaController::class, 'export'])->name('viaturas.export');
        Route::delete('/viaturas/documento/{documento}', [ViaturaController::class, 'destroyDocumento'])->name('viaturas.documento.destroy');
        Route::resource('viaturas', ViaturaController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // ── Pedidos / Requisições ───────────────────────────────
    Route::middleware('permission:acesso pedidos')->group(function () {
        Route::patch('compras/items/{item}/status', [MaterialPurchaseController::class, 'updateItemStatus'])->name('compras.items.status');
        Route::resource('compras', MaterialPurchaseController::class);
        Route::patch('compras/{compra}/status', [MaterialPurchaseController::class, 'updateStatus'])->name('compras.status');
        Route::get('compras/{compra}/conversa', [MaterialPurchaseController::class, 'conversa'])->name('compras.conversa');
        Route::post('compras/pendentes/justificar', [MaterialPurchaseController::class, 'justificar'])->name('compras.justificar');
        Route::post('compras/pendentes/agora-nao', [MaterialPurchaseController::class, 'agoraNao'])->name('compras.agora-nao');
        Route::post('compras/{compra}/mensagens', [MaterialPurchaseController::class, 'mensagem'])->name('compras.mensagem')->middleware('throttle:30,1');
    });
    Route::middleware('permission:acesso fornecedores')->group(function () {
        Route::resource('suppliers', SupplierController::class);
    });
    Route::middleware('permission:acesso requisicoes')->group(function () {
        Route::get('/requisicoes',                 [RequisitionController::class, 'index'])   ->name('requisicoes.index');
        Route::get('/requisicoes/novo',            [RequisitionController::class, 'create'])  ->name('requisicoes.create');
        Route::post('/requisicoes/store',          [RequisitionController::class, 'store'])   ->name('requisicoes.store');
        Route::get('/requisicoes/{id}/json',       [RequisitionController::class, 'showJson'])->name('requisicoes.json');
        Route::get('/requisicoes/{id}/pdf',        [RequisitionController::class, 'gerarPdf'])->name('requisicoes.pdf');
        Route::delete('/requisicoes/{requisicao}', [RequisitionController::class, 'destroy']) ->name('requisicoes.destroy');
        Route::get('/requisicoes/{id}/edit',       [RequisitionController::class, 'edit'])    ->name('requisicoes.edit');
        Route::put('/requisicoes/{id}',            [RequisitionController::class, 'update'])  ->name('requisicoes.update');
    });

    // ── Combustível ─────────────────────────────────────────
    Route::middleware('permission:acesso combustivel')->group(function () {
        Route::get('/combustivel',                 [FuelController::class, 'index'])           ->name('fuel.index');
        Route::post('/combustivel',                [FuelController::class, 'store'])           ->name('fuel.store');
        Route::post('/combustivel/entrada',        [FuelController::class, 'storeEntry'])      ->name('fuel.storeEntry');
        Route::post('/combustivel/store',          [FuelController::class, 'store'])           ->name('fuel.store.alt');
        Route::post('/combustivel/entry',          [FuelController::class, 'storeEntry'])      ->name('fuel.entry.store');
        Route::post('/combustivel/tanks/store',          [FuelTankController::class, 'store'])    ->name('fuel.tanks.store');
        Route::get('/combustivel/tanks/historico',       [FuelTankController::class, 'historico'])->name('fuel.tanks.history');
        Route::put('/combustivel/tanks/{tank}',          [FuelTankController::class, 'update'])   ->name('fuel.tanks.update');
        Route::delete('/combustivel/tanks/{tank}',       [FuelTankController::class, 'destroy'])  ->name('fuel.tanks.destroy');
        Route::post('/combustivel/tanks/{id}/reactivar', [FuelTankController::class, 'restore'])  ->name('fuel.tanks.restore');
        Route::get('/combustivel/pedidos',                   [FuelRequestController::class, 'index'])   ->name('fuel.requests.index');
        Route::get('/combustivel/pedidos/contagem',          [FuelRequestController::class, 'contagem'])->name('fuel.requests.count');
        Route::get('/combustivel/pedidos/historico',         [FuelRequestController::class, 'historico'])->name('fuel.requests.history');
        Route::post('/combustivel/pedidos/{pedido}/atender', [FuelRequestController::class, 'atender']) ->name('fuel.requests.fulfil');
        Route::post('/combustivel/pedidos/{pedido}/recusar', [FuelRequestController::class, 'recusar']) ->name('fuel.requests.refuse');
    });
    Route::get('/combustivel/aprovacoes',                   [FuelRequestController::class, 'aprovacoes'])->name('fuel.aprovacoes')->middleware('can:aprovar-combustivel');
    Route::middleware('can:aprovar-combustivel')->group(function () {
        Route::get('/combustivel/aprovacoes/contagem',          [FuelRequestController::class, 'porAprovar'])->name('fuel.aprovacoes.count');
        Route::post('/combustivel/aprovacoes/{pedido}/aprovar', [FuelRequestController::class, 'aprovar'])->name('fuel.aprovacoes.aprovar');
        Route::post('/combustivel/aprovacoes/{pedido}/recusar', [FuelRequestController::class, 'recusarAprovacao'])->name('fuel.aprovacoes.recusar');
    });
    Route::middleware('permission:combustivel medias')->group(function () {
        Route::get('/combustivel/medias/sinal',              [FuelMediasController::class, 'sinal'])->name('fuel.medias.sinal');
        Route::get('/combustivel/medias/{grupo}',            [FuelMediasController::class, 'index'])->name('fuel.medias')->whereIn('grupo', ['camioes', 'viaturas', 'maquinas']);
        Route::get('/combustivel/medias/{grupo}/folha',       [FuelMediasController::class, 'folha'])->name('fuel.medias.folha')->whereIn('grupo', ['camioes', 'viaturas', 'maquinas']);
        Route::get('/combustivel/medias/{grupo}/excel',      [FuelMediasController::class, 'excel'])->name('fuel.medias.excel')->whereIn('grupo', ['camioes', 'viaturas', 'maquinas']);
        Route::get('/combustivel/medias/{grupo}/selecionados', [FuelMediasController::class, 'selecionados'])->name('fuel.medias.selecionados')->whereIn('grupo', ['camioes', 'viaturas', 'maquinas']);
    });
    // Motoristas: dados e passaporte (dados pessoais) só para quem gere a frota
    Route::middleware('permission:combustivel frota')->prefix('combustivel/motoristas')->name('motoristas.')->group(function () {
        Route::get('/',                         [\App\Http\Controllers\MotoristaController::class, 'index'])->name('index');
        Route::post('/',                        [\App\Http\Controllers\MotoristaController::class, 'store'])->name('store');
        Route::get('/{motorista}',              [\App\Http\Controllers\MotoristaController::class, 'show'])->name('show');
        Route::put('/{motorista}',              [\App\Http\Controllers\MotoristaController::class, 'update'])->name('update');
        Route::delete('/{motorista}',           [\App\Http\Controllers\MotoristaController::class, 'destroy'])->name('destroy');
        Route::get('/{motorista}/passaporte',   [\App\Http\Controllers\MotoristaController::class, 'passaporte'])->name('passaporte');
        Route::get('/{motorista}/foto',         [\App\Http\Controllers\MotoristaController::class, 'foto'])->name('foto');
    });
    // Presenças: cartões de acesso com QR, mapa mensal, férias e bafómetro
    Route::middleware('permission:acesso presencas')->prefix('presencas')->name('presencas.')->group(function () {
        $P = \App\Http\Controllers\Presencas\PresencaController::class;
        $M = \App\Http\Controllers\Presencas\PresencaMapaController::class;
        $B = \App\Http\Controllers\Presencas\PresencaBafometroController::class;
        Route::get('/',                              [$P, 'index'])->name('index');
        Route::get('/pessoas',                       [$P, 'pessoas'])->name('pessoas');
        Route::post('/pessoas',                      [$P, 'storePessoa'])->name('pessoas.store');
        Route::get('/pessoas/{pessoa}',              [$P, 'ficha'])->name('pessoas.ficha');
        Route::put('/pessoas/{pessoa}',              [$P, 'updatePessoa'])->name('pessoas.update');
        Route::post('/pessoas/{pessoa}/toggle',      [$P, 'toggle'])->name('pessoas.toggle');
        Route::post('/pessoas/{pessoa}/novo-cartao', [$P, 'novoCartao'])->name('pessoas.novo-cartao');
        Route::post('/pessoas/{pessoa}/registar',    [$P, 'registarManual'])->name('pessoas.registar');
        Route::get('/pessoas/{pessoa}/foto',         [$P, 'foto'])->name('pessoas.foto');
        Route::put('/registos/{registo}',            [$P, 'corrigirRegisto'])->name('registos.corrigir');
        Route::get('/cartoes',                       [$P, 'cartoes'])->name('cartoes');
        Route::get('/empresas',                      [$P, 'empresas'])->name('empresas');
        Route::post('/empresas',                     [$P, 'storeEmpresa'])->name('empresas.store');
        Route::put('/empresas/{empresa}',            [$P, 'updateEmpresa'])->name('empresas.update');
        Route::get('/mapa',                          [$M, 'mapa'])->name('mapa');
        Route::get('/mapa/pdf',                      [$M, 'pdf'])->name('mapa.pdf');
        Route::get('/mapa/excel',                    [$M, 'excel'])->name('mapa.excel');
        Route::post('/notas',                        [$M, 'nota'])->name('notas');
        Route::post('/ausencias',                    [$M, 'storeAusencia'])->name('ausencias.store');
        Route::delete('/ausencias/{ausencia}',       [$M, 'destroyAusencia'])->name('ausencias.destroy');
        Route::get('/bafometro',                     [$B, 'index'])->name('bafometro');
        Route::post('/bafometro',                    [$B, 'store'])->name('bafometro.store');
        Route::get('/bafometro/{teste}/auto',        [$B, 'auto'])->name('bafometro.auto');
        Route::post('/bafometro/{teste}/documento',  [$B, 'documento'])->name('bafometro.documento');
        Route::get('/bafometro/{teste}/documento',   [$B, 'verDocumento'])->name('bafometro.ver-documento');
        $V = \App\Http\Controllers\Presencas\PresencaVisitanteController::class;
        Route::get('/visitantes',                    [$V, 'index'])->name('visitantes');
        Route::post('/visitantes/cartoes',           [$V, 'gerar'])->name('visitantes.gerar');
        Route::get('/visitantes/cartoes/pdf',        [$V, 'pdf'])->name('visitantes.pdf');
        Route::post('/visitantes/{visita}/saida',    [$V, 'saida'])->name('visitantes.saida');
        Route::get('/visitantes/{visita}/foto',      [$V, 'foto'])->name('visitantes.foto');
    });
    Route::middleware('permission:combustivel frota')->group(function () {
        Route::get('/combustivel/equipamentos',               [FuelEquipamentoController::class, 'index'])->name('fuel.equipamentos');
        Route::get('/combustivel/equipamentos/modelo',        [FuelEquipamentoController::class, 'modelo'])->name('fuel.equipamentos.modelo');
        Route::post('/combustivel/equipamentos/lista',        [FuelEquipamentoController::class, 'ler'])->name('fuel.equipamentos.ler');
        Route::post('/combustivel/equipamentos/confirmar',    [FuelEquipamentoController::class, 'confirmar'])->name('fuel.equipamentos.confirmar');
        Route::put('/combustivel/equipamentos/{equipamento}', [FuelEquipamentoController::class, 'update'])->name('fuel.equipamentos.update');
    });
    Route::middleware('permission:acesso combustivel')->group(function () {
        Route::get('/combustivel/exportar/json',    [FuelController::class, 'exportarJson'])    ->name('fuel.export.json');
        Route::get('/combustivel/exportar/excel',   [FuelController::class, 'exportarExcel'])   ->name('fuel.export.excel');
        Route::post('/combustivel/fuel-settlement',[FuelController::class, 'storeSettlement']) ->name('fuel.settlement.store');
        Route::put('/fuel-log/{id}',               [FuelController::class, 'updateLog'])       ->name('fuel.log.update');
        Route::delete('/fuel-log/{id}',            [FuelController::class, 'destroyLog'])      ->name('fuel.log.destroy');
        Route::put('/fuel-entry/{id}',             [FuelController::class, 'updateEntry'])     ->name('fuel.entry.update');
        Route::delete('/fuel-entry/{id}',          [FuelController::class, 'destroyEntry'])    ->name('fuel.entry.destroy');
        Route::get('/fuel-log/{id}/json',          [FuelController::class, 'getLogJson'])      ->name('fuel.log.json');
        Route::get('/fuel-entry/{id}/json',        [FuelController::class, 'getEntryJson'])    ->name('fuel.entry.json');

        Route::get('/fuel',            [FuelApiController::class, 'index']);
        Route::post('/fuel/saidas',    [FuelApiController::class, 'storeSaida']);
        Route::post('/fuel/entradas',  [FuelApiController::class, 'storeEntrada']);
    });

    // ── Caixa e Bancos ──────────────────────────────────────
    Route::middleware('permission:acesso caixa')->group(function () {
        Route::get('/caixa-bancos', fn() => view('caixa-bancos.index'))->name('caixa.index');
    });

    // ── Discharges / Operações de descarga ──────────────────
    // Arquivo: a lista, e abrir, ver o relatório ou reactivar uma operação. Vem ANTES do resource.
    Route::get('operations/archive', [DischargeOperationController::class, 'archive'])->name('operations.archive')->middleware('permission:acesso arquivo');
    Route::middleware('permission:acesso discharges|acesso arquivo')->group(function () {
        Route::get('operations/{operation}/relatorio', [DischargeOperationController::class, 'report'])->name('operations.report');
        Route::patch('operations/{operation}/restaurar', [DischargeOperationController::class, 'restore'])->name('operations.restore');
    });

    Route::middleware('permission:acesso discharges')->group(function () {

        // 'sinal' tem de vir ANTES do resource.

        // Sinal leve para o auto-refresh (muda sempre que há alteração em operações ou camiões)
        Route::get('operations/sinal', function () {
            // Dentro de uma operação só interessam as mudanças dessa operação
            $id  = request()->integer('operacao');
            $ops = \App\Models\DischargeOperation::query()->when($id, fn ($q) => $q->whereKey($id));
            $cam = \App\Models\Discharge::query()->when($id, fn ($q) => $q->where('operation_id', $id));

            $sinal = md5(implode('|', [
                (clone $ops)->count(), $ops->max('updated_at'),
                (clone $cam)->count(), $cam->max('updated_at'),
            ]));

            return response()->json(['s' => $sinal])
                ->header('Cache-Control', 'no-store');
        })->name('operations.sinal');

        // Operações (navios)
        Route::resource('operations', DischargeOperationController::class)
            ->except(['create', 'edit'])
            ->parameters(['operations' => 'operation']);
        Route::get('operations/{operation}/relatorio-cargas', [DischargeOperationController::class, 'reportCargas'])->name('operations.report.cargas');
        Route::patch('operations/{operation}/iniciar',   [DischargeOperationController::class, 'start'])           ->name('operations.start');
        Route::patch('operations/{operation}/arquivar',  [DischargeOperationController::class, 'archiveOperation'])->name('operations.archiveOperation');
        Route::patch('operations/{operation}/conferencia/{acao}', [DischargeOperationController::class, 'conferencia'])->name('operations.conferencia');
        Route::patch('discharges/{discharge}/conferido', [DischargeOperationController::class, 'conferido'])->name('discharges.conferido');

        // Camiões (descargas) de cada operação
        Route::resource('discharges', DischargeController::class);
        Route::get('discharges/{discharge}/ticket', [DischargeController::class, 'ticket'])->name('discharges.ticket');
        Route::patch('discharges/{discharge}/confirm', [DischargeController::class, 'confirm'])->name('discharges.confirm');
        Route::patch('discharges/{discharge}/saida-porto', [DischargeController::class, 'sairDoPorto'])->name('discharges.saida-porto');


// dentro de Route::middleware('permission:acesso discharges')->group(...)
Route::get('operations/{operation}/carta-nova', [CartaNovaApiController::class, 'index'])->name('operations.carta-nova.index');
Route::post('operations/{operation}/carta-nova', [CartaNovaApiController::class, 'store'])->name('operations.carta-nova.store');
Route::get('operations/{operation}/carta-nova/verificar', [CartaNovaApiController::class, 'verificar'])->name('operations.carta-nova.verificar');
Route::get('operations/{operation}/carta-nova/pesquisar', [CartaNovaApiController::class, 'pesquisar'])->name('operations.carta-nova.pesquisar');
Route::delete('operations/{operation}/carta-nova/{cartaNova}', [CartaNovaApiController::class, 'destroy'])->name('operations.carta-nova.destroy');

    });

    // ── Contentores ─────────────────────────────────────────
    Route::middleware('permission:acesso contentores')->group(function () {
        Route::resource('contentores', ContentorController::class)
            ->parameters(['contentores' => 'contentor'])
            ->except(['show', 'create', 'edit']);
    });

    // ── Saídas de carga (cada saída = uma operação de carga) ─
    Route::middleware('permission:acesso saidas')
        ->prefix('saidas')
        ->name('saidas.')
        ->group(function () {

            // Lista, criação, exportação e modelo Excel (antes de {saida})
            Route::get('/',               [SaidaController::class, 'index'])   ->name('index');
            Route::post('/',              [SaidaController::class, 'store'])   ->name('store');
            Route::get('exportar',        [SaidaController::class, 'exportar'])->name('exportar');
            Route::get('modelo/{saida?}', [SaidaController::class, 'modelo'])  ->name('modelo');

            // Camiões registados (acções sobre uma linha)
            Route::patch('camioes/{camiao}/carregar', [SaidaCargaController::class, 'carregar'])->name('camioes.carregar');
            Route::patch('camioes/{camiao}/devolver', [SaidaCargaController::class, 'devolver'])->name('camioes.devolver');
            Route::delete('camioes/{camiao}',         [SaidaCargaController::class, 'destroy']) ->name('camioes.destroy');

            // Pesagens e ticket de cada camião
            Route::patch('camioes/{camiao}/pesagem-vazio',  [SaidaPesagemController::class, 'vazio'])->name('camioes.vazio');
            Route::patch('camioes/{camiao}/pesagem-cheio',  [SaidaPesagemController::class, 'cheio'])->name('camioes.cheio');
            Route::patch('camioes/{camiao}/anular-pesagem', [SaidaPesagemController::class, 'anular'])->name('camioes.anular');
            Route::get('camioes/{camiao}/ticket',           [SaidaPesagemController::class, 'ticket'])->name('camioes.ticket');

            // Uma saída
            Route::get('{saida}',             [SaidaController::class, 'show'])     ->name('show');
            Route::put('{saida}',             [SaidaController::class, 'update'])   ->name('update');
            Route::delete('{saida}',          [SaidaController::class, 'destroy'])  ->name('destroy');
            Route::patch('{saida}/fechar',    [SaidaController::class, 'fechar'])   ->name('fechar');
            Route::patch('{saida}/reabrir',   [SaidaController::class, 'reabrir'])  ->name('reabrir');
            Route::get('{saida}/relatorio',   [SaidaController::class, 'relatorio'])->name('relatorio');
            Route::post('{saida}/importar',   [SaidaController::class, 'importar']) ->name('importar');
            Route::post('{saida}/camioes',    [SaidaCargaController::class, 'store'])->name('camioes.store');
        });

    // ── Administração ───────────────────────────────────────
    Route::middleware('role:super-admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users',                [UserController::class, 'index'])       ->name('users.index');
        Route::post('/users',               [UserController::class, 'store'])       ->name('users.store');
        Route::put('/users/{user}',         [UserController::class, 'update'])      ->name('users.update');
        Route::post('/users/{user}/toggle', [UserController::class, 'toggleAdmin']) ->name('users.toggle');
        Route::post('/users/{user}/boas-vindas', [UserController::class, 'reenviarEmail'])->name('users.boas-vindas');
        Route::delete('/users/{user}',      [UserController::class, 'destroy'])     ->name('users.destroy');
        Route::get('/backup',               [BackupController::class, 'index'])     ->name('backup.index');
        Route::get('/backup/download',      [BackupController::class, 'download'])  ->name('backup.download');
        Route::post('/backup/restore',      [BackupController::class, 'restore'])   ->name('backup.restore');
        Route::get('/backup/copias/{nome}', [BackupController::class, 'ficheiro'])  ->name('backup.ficheiro')->where('nome', '[\w.-]+\.sqlite');
    });

    // ── Requisições de Material ─────────────────────────────
    Route::middleware('permission:requisicoes-material')->group(function () {

        Route::get(
            'requisicoes-material/{requisicaoMaterial}/pdf',
            [RequisicaoMaterialController::class, 'pdf']
        )->name('requisicoes-material.pdf');

        Route::post(
            'requisicoes-material/{requisicaoMaterial}/confirmar-carga',
            [RequisicaoMaterialController::class, 'confirmarCarga']
        )->name('requisicoes-material.confirmar-carga');

        Route::resource('requisicoes-material', RequisicaoMaterialController::class)
            ->parameters(['requisicoes-material' => 'requisicaoMaterial']);

        Route::patch(
            'requisicoes-material/{requisicaoMaterial}/editar-carga',
            [RequisicaoMaterialController::class, 'editarCarga']
        )->name('requisicoes-material.editar-carga');
    });

    Route::get('/consumo', [App\Http\Controllers\ConsumptionController::class, 'index'])->name('consumption.index')->middleware('permission:acesso consumo');
});

require __DIR__.'/auth.php';