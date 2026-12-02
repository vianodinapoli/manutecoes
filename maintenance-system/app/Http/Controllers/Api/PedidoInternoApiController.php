<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaterialPurchase;
use App\Services\NotificacoesPush;
use App\Services\PedidosInternos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pedidos internos no tablet e no telemóvel: cada pessoa vê só os seus.
 *   GET  /pedidos-internos                 os meus pedidos
 *   POST /pedidos-internos                 fazer um pedido
 *   GET  /pedidos-internos/{id}            o pedido, os artigos e a linha do tempo
 *   POST /pedidos-internos/{id}/mensagens  escrever à central
 */
class PedidoInternoApiController extends Controller
{
    public function __construct(private PedidosInternos $pedidos) {}

    public function index(Request $request): JsonResponse
    {
        $meus = MaterialPurchase::with('items', 'user')->where('user_id', $request->user()->id)->latest('id')->limit(100)->get();

        return response()->json([
            'pedidos'   => $meus->map(fn ($c) => $this->pedidos->payload($c, $request->user()))->values(),
            'destinos'  => \App\Models\MaterialPurchaseItem::whereHas('purchase', fn ($q) => $q->where('user_id', $request->user()->id))
                ->distinct()->orderBy('destino')->limit(50)->pluck('destino'),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        [$c, $duplicado] = $this->pedidos->criar($request);
        if (! $duplicado) {
            $this->avisar($c, $c->eventos()->where('tipo', 'criado')->value('id'));
        }

        return response()->json([
            'success'   => true,
            'message'   => "Pedido interno nº {$c->id} enviado à central.",
            'pedido'    => $this->pedidos->payload($c, $request->user()),
            'duplicado' => $duplicado,
        ], $duplicado ? 200 : 201);
    }

    /** Quem se pode escolher em "Avisar também". */
    public function pessoas(Request $request): JsonResponse
    {
        return response()->json(['pessoas' => PedidosInternos::pessoas()->reject(fn ($u) => $u->id === $request->user()->id)->values()]);
    }

    /** Pendentes há mais de um dia, para justificar. */
    public function pendentes(\App\Services\LembretePedidosInternos $lembrete): JsonResponse
    {
        return response()->json(['pedidos' => $lembrete->lista()])->header('Cache-Control', 'no-store');
    }

    /** Pedidos de todas as pessoas, por separador (pendentes, andamento, recusados, resolvidos, todos), com as contagens. */
    public function todos(Request $request): JsonResponse
    {
        $grupo = $request->validate(['grupo' => 'nullable|in:' . implode(',', array_keys(PedidosInternos::GRUPOS))])['grupo'] ?? 'todos';
        $estados = PedidosInternos::GRUPOS[$grupo];

        $porEstado = MaterialPurchase::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $contagens = collect(PedidosInternos::GRUPOS)->map(fn ($e) => (int) ($e === null ? $porEstado->sum() : $porEstado->only($e)->sum()));

        $lista = MaterialPurchase::with('items', 'user')
            ->when($estados, fn ($q) => $q->whereIn('status', $estados))
            ->latest('id')->limit(150)->get();

        return response()->json([
            'grupo'     => $grupo,
            'contagens' => $contagens,
            'pedidos'   => $lista->map(fn ($c) => $this->pedidos->payload($c, $request->user()))->values(),
        ])->header('Cache-Control', 'no-store');
    }

    public function justificar(Request $request, MaterialPurchase $compra, \App\Services\LembretePedidosInternos $lembrete): JsonResponse
    {
        $texto = $request->validate(['texto' => 'required|string|max:1000'], ['texto.required' => 'Escreva a justificação.'])['texto'];
        abort_unless($compra->status === 'Pendente', 422, 'Este pedido já não está pendente.');
        $lembrete->justificar($compra, $request->user(), $texto);

        return response()->json(['success' => true, 'message' => "Justificação do pedido nº {$compra->id} guardada."], 201);
    }

    public function show(Request $request, MaterialPurchase $compra): JsonResponse
    {
        abort_unless(PedidosInternos::podeVer($request->user(), $compra), 403, 'Este pedido não é seu.');
        $p = $this->pedidos->payload($compra, $request->user(), true);
        if ($compra->user_id === $request->user()->id) {
            $this->pedidos->viu($compra, $request->user());
        }

        return response()->json($p)->header('Cache-Control', 'no-store');
    }

    public function mensagem(Request $request, MaterialPurchase $compra): JsonResponse
    {
        abort_unless(PedidosInternos::podeVer($request->user(), $compra), 403, 'Este pedido não é seu.');
        $e = $this->pedidos->mensagem($request, $compra);
        $this->avisar($compra, $e->id);

        return response()->json(['success' => true, 'linha' => $this->pedidos->linha($compra, $request->user())], 201);
    }

    private function avisar(MaterialPurchase $c, ?int $evento): void
    {
        if ($evento) {
            [$id, $ev] = [$c->id, $evento];
            dispatch(fn () => app(NotificacoesPush::class)->pedidoInterno(MaterialPurchase::findOrFail($id), $ev))->afterResponse();
        }
    }
}
