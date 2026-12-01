<?php

namespace App\Http\Controllers;

use App\Models\FuelEquipamento;
use App\Models\FuelRequest;
use App\Models\Tank;
use App\Services\NotificacoesPush;
use App\Services\PedidosCombustivel;
use Illuminate\Http\Request;

/** Pedidos de combustível na central. */
class FuelRequestController extends Controller
{
    public function __construct(private PedidosCombustivel $pedidos) {}

    /** Conteúdo da janela de pedidos. */
    public function index()
    {
        return view('fuel._pedidos', [
            'pendentes' => FuelRequest::aprovados()->oldest('aprovado_em')->oldest('id')->get(),
            'porAprovar' => FuelRequest::pendentes()->count(),
            'recentes'  => FuelRequest::with('fuelLog')->whereNotIn('estado', ['pendente', 'aprovado'])->latest('tratado_em')->limit(15)->get(),
            'tanques'   => Tank::orderBy('nome')->get(),
            'tipos'     => FuelEquipamento::pluck('tipo', 'chave'),
        ]);
    }

    /** Histórico de todos os pedidos, para a janela Histórico. */
    public function historico(Request $request)
    {
        $f = FuelRequest::filtros($request->query());
        $base = FuelRequest::query()->filtrar($f);

        return view('fuel._historico_pedidos', [
            'contagens' => (clone $base)->selectRaw('estado, COUNT(*) as n')->groupBy('estado')->pluck('n', 'estado'),
            'pedidos'   => $base->with('fuelLog')->when($f['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
                ->latest('id')->paginate(20)->withQueryString(),
            'f'         => $f,
        ]);
    }

    public function contagem()
    {
        return response()->json(['n' => FuelRequest::aprovados()->count()])->header('Cache-Control', 'no-store');
    }

    /* ── Aprovação (gestor ou super-admin) ── */

    public function aprovacoes()
    {
        return view('fuel.aprovacoes', [
            'pendentes' => FuelRequest::pendentes()->oldest('id')->get(),
            'recentes'  => FuelRequest::with('fuelLog')->where(fn ($q) => $q->whereNotNull('aprovado_em')->orWhere('estado', 'recusado'))->latest('updated_at')->limit(20)->get(),
        ]);
    }

    public function porAprovar()
    {
        return response()->json(['n' => FuelRequest::pendentes()->count()])->header('Cache-Control', 'no-store');
    }

    public function aprovar(Request $request, FuelRequest $pedido)
    {
        $this->pedidos->aprovar($request, $pedido);
        $this->avisar('pedidoAprovado', $pedido, $request);

        return redirect()->route('fuel.aprovacoes')->with('success', "Pedido nº {$pedido->id} aprovado: a bomba já o pode atender.");
    }

    public function recusarAprovacao(Request $request, FuelRequest $pedido)
    {
        $this->pedidos->recusar($request, $pedido);
        $this->avisar('pedidoRecusado', $pedido, $request);

        return redirect()->route('fuel.aprovacoes')->with('success', "Pedido nº {$pedido->id} recusado.");
    }

    public function atender(Request $request, FuelRequest $pedido)
    {
        [$log, $media] = $this->pedidos->atender($request, $pedido);
        $this->avisar('pedidoAtendido', $pedido, $request);
        session()->flash('success', "Pedido nº {$pedido->id} atendido: " . number_format((float) $log->quantity, 0, ',', '.') . "L. $media");

        return response()->json(['success' => true]);
    }

    public function recusar(Request $request, FuelRequest $pedido)
    {
        $this->pedidos->recusar($request, $pedido);
        $this->avisar('pedidoRecusado', $pedido, $request);
        session()->flash('success', "Pedido nº {$pedido->id} recusado.");

        return response()->json(['success' => true]);
    }

    /** Depois da resposta: quem fez a acção não espera pelas notificações. */
    private function avisar(string $aviso, FuelRequest $pedido, Request $request): void
    {
        [$id, $quem] = [$pedido->id, $request->user()->id];
        dispatch(fn () => app(NotificacoesPush::class)->$aviso(FuelRequest::findOrFail($id), $quem))->afterResponse();
    }
}
