<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FuelRequest;
use App\Services\NotificacoesPush;
use App\Services\PedidosCombustivel;
use App\Support\Paginas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pedidos de combustível no tablet.
 *   GET  /fuel/pedidos                 os meus pedidos
 *   GET  /fuel/pedidos/lista           lista com filtros: todos para 'combustivel lista' e quem aprova, senão só os meus
 *   POST /fuel/pedidos                 fazer um pedido (qualquer utilizador com sessão)
 *   POST /fuel/pedidos/{id}/cancelar   cancelar um pedido meu
 *   POST /fuel/pedidos/{id}/aprovar    aprovar                (gestor ou super-admin)
 *   GET  /fuel/pedidos/pendentes       aprovados, por atender          (só 'acesso combustivel')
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

    public function lista(Request $request): JsonResponse
    {
        $user  = $request->user();
        $todos = $user->can('combustivel lista') || Paginas::podeAprovar($user);
        $f     = FuelRequest::filtros($request->query());

        $base = FuelRequest::query()->filtrar($f)
            ->when(! $todos || $request->boolean('meus'), fn ($q) => $q->where('pedido_por', $user->id));

        $contagens = (clone $base)->selectRaw('estado, COUNT(*) as n')->groupBy('estado')->pluck('n', 'estado');
        $pagina    = $base->with('fuelLog')->when($f['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->latest('id')->paginate(20);

        return response()->json([
            'pedidos'   => collect($pagina->items())->map(fn ($p) => $p->payload() + ['passos' => $p->passos(), 'meu' => $p->pedido_por === $user->id]),
            'contagens' => (object) $contagens->all(),
            'total'     => $pagina->total(),
            'pagina'    => $pagina->currentPage(),
            'paginas'   => $pagina->lastPage(),
            'todos'     => $todos,
            'pode_aprovar' => Paginas::podeAprovar($user),
            'pode_atender' => $user->can('acesso combustivel'),
            'pode_pedir'   => $user->can('combustivel pedir'),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        [$pedido, $duplicado] = $this->pedidos->criar($request);

        // Depois da resposta: quem pede não espera pelas notificações. Um reenvio não avisa outra vez.
        if (! $duplicado) {
            $this->avisar('novoPedido', $pedido, $request);
        }

        return response()->json([
            'success'   => true,
            'message'   => "Pedido nº {$pedido->id} enviado para aprovação do gestor.",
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
            'pedidos' => FuelRequest::aprovados()->oldest('aprovado_em')->oldest('id')->get()
                ->map(fn ($p) => $p->payload() + ['ultimo_km' => $p->ultimoKm()]),
            'por_aprovar' => FuelRequest::pendentes()->count(),
        ]);
    }

    /** Contador do menu de quem aprova. */
    public function porAprovar(): JsonResponse
    {
        return response()->json(['n' => FuelRequest::pendentes()->count()])->header('Cache-Control', 'no-store');
    }

    public function aprovar(Request $request, FuelRequest $pedido): JsonResponse
    {
        $this->pedidos->aprovar($request, $pedido);
        $this->avisar('pedidoAprovado', $pedido, $request);

        return response()->json(['success' => true, 'message' => "Pedido nº {$pedido->id} aprovado: a bomba já o pode atender."]);
    }

    public function atender(Request $request, FuelRequest $pedido): JsonResponse
    {
        [$log, $media] = $this->pedidos->atender($request, $pedido);
        $this->avisar('pedidoAtendido', $pedido, $request);

        return response()->json(['success' => true, 'message' => "Pedido nº {$pedido->id} atendido: " . number_format((float) $log->quantity, 0, ',', '.') . "L. $media"]);
    }

    public function recusar(Request $request, FuelRequest $pedido): JsonResponse
    {
        $this->pedidos->recusar($request, $pedido);
        $this->avisar('pedidoRecusado', $pedido, $request);

        return response()->json(['success' => true, 'message' => "Pedido nº {$pedido->id} recusado."]);
    }

    /** Depois da resposta: quem fez a acção não espera pelas notificações. */
    private function avisar(string $aviso, FuelRequest $pedido, Request $request): void
    {
        [$id, $quem] = [$pedido->id, $request->user()->id];
        dispatch(fn () => app(NotificacoesPush::class)->$aviso(FuelRequest::findOrFail($id), $quem))->afterResponse();
    }
}
