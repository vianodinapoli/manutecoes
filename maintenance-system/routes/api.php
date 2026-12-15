<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartaNovaApiController;
use App\Http\Controllers\Api\DischargeApiController;
use App\Http\Controllers\Api\FuelApiController;
use App\Http\Controllers\Api\FuelRequestApiController;
use App\Http\Controllers\Api\MachineController;
use App\Http\Controllers\Api\PushApiController;
use App\Http\Controllers\Api\RequisitionController;
use App\Http\Controllers\Api\StockController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Autenticaçã
Route::post('/login', [AuthController::class, 'login']);

// Rotas protegidas
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn(Request $request) => $request->user());
    Route::get('/eu', [AuthController::class, 'eu']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Contador de novidades: o número no ícone da app do tablet
    Route::get('/novidades', \App\Http\Controllers\NovidadesController::class);

    // Stock
    Route::middleware('can:acesso stock')->group(function () {
        Route::get('/stock', [StockController::class, 'index']);
        Route::get('/stock/{id}', [StockController::class, 'show']);
    });

    // Máquinas
    Route::middleware('can:acesso equipamentos')->group(function () {
        Route::get('/machines', [MachineController::class, 'index']);
        Route::get('/machines/{id}', [MachineController::class, 'show']);
    });

    // Requisições
    Route::middleware('can:acesso requisicoes')->group(function () {
        Route::get('/requisitions', [RequisitionController::class, 'index']);
        Route::get('/requisitions/{id}', [RequisitionController::class, 'show']);
    });

    // Presenças: ler cartões de acesso no tablet
    Route::middleware('can:presencas tablet')->prefix('presencas')->group(function () {
        Route::post('/scan', [\App\Http\Controllers\Api\PresencaApiController::class, 'scan']);
        Route::get('/hoje', [\App\Http\Controllers\Api\PresencaApiController::class, 'hoje']);
        Route::post('/registos/{registo}/viatura', [\App\Http\Controllers\Api\PresencaApiController::class, 'viatura']);
        Route::post('/bafometro', [\App\Http\Controllers\Api\PresencaApiController::class, 'bafometro']);
        Route::get('/visitas/pessoas', [\App\Http\Controllers\Api\PresencaApiController::class, 'pessoasParaVisita']);
        Route::post('/visitas', [\App\Http\Controllers\Api\PresencaApiController::class, 'atribuirVisitante']);
        Route::post('/visitas/{visita}/saida', [\App\Http\Controllers\Api\PresencaApiController::class, 'saidaVisitante']);
    });

    // Operações e descargas (mesma permissão que as páginas web)
    Route::middleware('can:acesso discharges')->group(function () {
        Route::get('/operations', [DischargeApiController::class, 'operations']);
        Route::get('/operations-arquivadas', [\App\Http\Controllers\Api\OperacaoArquivadaApiController::class, 'index']);
        Route::get('/operations-arquivadas/{operation}', [\App\Http\Controllers\Api\OperacaoArquivadaApiController::class, 'show']);
        Route::get('/operations/{operation}', [DischargeApiController::class, 'operation']);
        Route::get('/discharges/verificar-guia', [DischargeApiController::class, 'verificarGuia']);
        Route::get('/motoristas/sugestoes', [DischargeApiController::class, 'sugestoesMotorista']);
        Route::post('/discharges', [DischargeApiController::class, 'store']);
        Route::patch('/discharges/{discharge}/saida-porto', [DischargeApiController::class, 'saidaPorto']);
        Route::match(['post', 'patch'], '/discharges/{discharge}/saiu-porto', [DischargeApiController::class, 'saidaPorto']);

        // T1 — Carta nova (lista de camiões por DO)
        Route::get('/operations/{operation}/carta-nova', [CartaNovaApiController::class, 'index']);
        Route::post('/operations/{operation}/carta-nova', [CartaNovaApiController::class, 'store']);
        Route::get('/operations/{operation}/carta-nova/verificar', [CartaNovaApiController::class, 'verificar']);
        Route::delete('/operations/{operation}/carta-nova/{cartaNova}', [CartaNovaApiController::class, 'destroy']);
        Route::get('/operations/{operation}/carta-nova/pesquisar', [CartaNovaApiController::class, 'pesquisar']);

        Route::get('/discharges/{discharge}', [\App\Http\Controllers\Api\DischargeShowApiController::class, 'show']);
        Route::match(['post', 'patch'], '/discharges/{discharge}/editar', [\App\Http\Controllers\DischargeEditController::class, 'update']);
        Route::get('/operations/{operation}/discharges', [\App\Http\Controllers\Api\DischargeListApiController::class, 'index']);

        Route::get('/operations/{operation}/reports/confirmed', [\App\Http\Controllers\OperationReportController::class, 'confirmed']);
    });

    Route::get('/contentores', [\App\Http\Controllers\Api\ContentorApiController::class, 'index'])->middleware('can:acesso contentores');

    // Pedidos internos: cada um faz e vê os seus; a central responde
    Route::middleware('can:pedidos internos tablet')->prefix('pedidos-internos')->group(function () {
        Route::get('/',  [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'index']);
        Route::post('/', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'store']);
    });
    Route::middleware('permission:pedidos internos tablet|acesso pedidos')->prefix('pedidos-internos')->group(function () {
        Route::get('/pessoas', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'pessoas']);
        Route::middleware('can:acesso pedidos')->group(function () {
            Route::get('/pendentes', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'pendentes']);
            Route::get('/todos', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'todos']);
            Route::post('/{compra}/justificar', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'justificar'])->whereNumber('compra');
        });
        Route::get('/{compra}', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'show'])->whereNumber('compra');
        Route::post('/{compra}/mensagens', [\App\Http\Controllers\Api\PedidoInternoApiController::class, 'mensagem'])->whereNumber('compra')->middleware('throttle:30,1');
    });

    // Notificações nos telemóveis
    Route::middleware('permission:acesso discharges|pedidos internos tablet|acesso pedidos|' . implode('|', array_keys(\App\Support\Paginas::GRUPOS['Combustível'])))->prefix('push')->group(function () {
        Route::get('/chave',       [PushApiController::class, 'chave']);
        Route::post('/activar',    [PushApiController::class, 'activar']);
        Route::post('/desligar',   [PushApiController::class, 'desligar']);
        Route::post('/teste',      [PushApiController::class, 'teste'])->middleware('throttle:5,1');
    });

    // Combustível
    Route::prefix('fuel')->group(function () {
        Route::get('/',         [FuelApiController::class, 'index']);
        Route::post('/saidas',  [FuelApiController::class, 'storeSaida']);
        Route::get('/pessoas',  [FuelApiController::class, 'pessoas']);
        Route::post('/entradas',[FuelApiController::class, 'storeEntrada']);

        // Pedidos: pede quem tem a página; o gestor aprova; a bomba atende
        Route::middleware('can:combustivel pedir')->group(function () {
            Route::get('/pedidos',  [FuelRequestApiController::class, 'meus']);
            Route::post('/pedidos', [FuelRequestApiController::class, 'store']);
        });
        Route::get('/pedidos/lista', [FuelRequestApiController::class, 'lista'])
            ->middleware('permission:combustivel pedir|combustivel lista|' . \App\Support\Paginas::APROVAR);
        Route::middleware('can:aprovar-combustivel')->group(function () {
            Route::get('/pedidos/por-aprovar',       [FuelRequestApiController::class, 'porAprovar']);
            Route::post('/pedidos/{pedido}/aprovar', [FuelRequestApiController::class, 'aprovar']);
        });
        Route::post('/pedidos/{pedido}/recusar', [FuelRequestApiController::class, 'recusar']); // quem pode, vê-se no serviço
        Route::post('/pedidos/{pedido}/cancelar', [FuelRequestApiController::class, 'cancelar']);
        Route::middleware('can:acesso combustivel')->group(function () {
            Route::get('/pedidos/pendentes',          [FuelRequestApiController::class, 'pendentes']);
            Route::post('/pedidos/{pedido}/atender',  [FuelRequestApiController::class, 'atender']);
        });
    });
});
