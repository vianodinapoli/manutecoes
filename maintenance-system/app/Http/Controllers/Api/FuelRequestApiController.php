<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FuelRequest;
use App\Services\NotificacoesPush;
use App\Services\PedidosCombustivel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pedidos de combustível no tablet.
 *   GET  /fuel/pedidos                 os meus pedidos
 *   POST /fuel/pedidos                 fazer um pedido (qualquer utilizador com sessão)
 *   POST /fuel/pedidos/{id}/cancelar   cancelar um pedido meu
 *   GET  /fuel/pedidos/pendentes       por atender            (só 'acesso combustivel')
 *   POST /fuel/pedidos/{id}/atender    preencher e abastecer  (só 'acesso combustivel')
 *   POST /fuel/pedidos/{id}/recusar    recusar com motivo     (só 'acesso combustivel')
 */
class FuelRequestApiController extends Controller
{
    public function __construct(private PedidosCombustivel $pedidos) {}

    public function meus(Request $request): JsonResponse
    {
        return response()->json([
            'pedidos' => FuelRequest::with('fuelLog')->where('pedido_por', $request->user()->id)
                ->latest('id')->limit(30)->get()->map->payload(),
            'locais'  => FuelRequest::distinct()->orderBy('local')->limit(100)->pluck('local'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        [$pedido, $duplicado] = $this->pedidos->criar($request);

        // Depois da resposta: quem pede não espera pelas notificações. Um reenvio não avisa outra vez.
        if (! $duplicado) {
            dispatch(fn () => app(NotificacoesPush::class)->novoPedido($pedido))->afterResponse();
        }

        return response()->json([
            'success'   => true,
            'message'   => "Pedido nº {$pedido->id} enviado ao operador da bomba.",
            'pedido'    => $pedido->payload(),
            'duplicado' => $duplicado,
        ], $duplicado ? 200 : 201);
    }

    public function cancelar(Request $request, FuelRequest $pedido): JsonResponse
    {
        $this->pedidos->cancelar($request, $pedido);

        return response()->json(['success' => true, 'message' => "Pedido nº {$pedido->id} cancelado."]);
    }

    public function pendentes(): JsonResponse
    {
        return response()->json([
            'pedidos' => FuelRequest::pendentes()->oldest('id')->get()
                ->map(fn ($p) => $p->payload() + ['ultimo_km' => $p->ultimoKm()]),
        ]);
    }

    public function atender(Request $request, FuelRequest $pedido): JsonResponse
    {
        $log = $this->pedidos->atender($request, $pedido);

        return response()->json(['success' => true, 'message' => "Pedido nº {$pedido->id} atendido: " . number_format((float) $log->quantity, 0, ',', '.') . 'L.']);
    }

    public function recusar(Request $request, FuelRequest $pedido): JsonResponse
    {
        $this->pedidos->recusar($request, $pedido);

        return response()->json(['success' => true, 'message' => "Pedido nº {$pedido->id} recusado."]);
    }
}
