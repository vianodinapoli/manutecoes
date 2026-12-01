<?php

namespace App\Http\Controllers;

use App\Models\FuelRequest;
use App\Models\Tank;
use App\Services\PedidosCombustivel;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Pedidos de combustível na central. */
class FuelRequestController extends Controller
{
    public function __construct(private PedidosCombustivel $pedidos) {}

    /** Conteúdo da janela de pedidos. */
    public function index()
    {
        return view('fuel._pedidos', [
            'pendentes' => FuelRequest::pendentes()->oldest('id')->get(),
            'recentes'  => FuelRequest::with('fuelLog')->where('estado', '!=', 'pendente')->latest('tratado_em')->limit(15)->get(),
            'tanques'   => Tank::orderBy('nome')->get(),
        ]);
    }

    /** Histórico de todos os pedidos, para a janela Histórico. */
    public function historico(Request $request)
    {
        $f = validator($request->query(), [
            'estado' => 'nullable|in:pendente,atendido,recusado,cancelado',
            'q'      => 'nullable|string|max:100',
            'de'     => 'nullable|date_format:Y-m-d',
            'ate'    => 'nullable|date_format:Y-m-d',
        ])->valid();

        // O dia escolhido é o de Maputo; as datas estão guardadas no fuso da aplicação
        $dia = fn ($d, $fim) => Carbon::parse($d . ($fim ? ' 23:59:59' : ' 00:00:00'), 'Africa/Maputo')->setTimezone(config('app.timezone'));

        $base = FuelRequest::query()
            ->when($f['de'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $dia($d, false)))
            ->when($f['ate'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $dia($d, true)))
            ->when(trim($f['q'] ?? ''), fn ($q, $t) => $q->where(function ($w) use ($t) {
                foreach (['matricula', 'operador', 'referencia', 'local', 'pedido_por_nome', 'tratado_por_nome'] as $c) {
                    $w->orWhere($c, 'LIKE', "%{$t}%");
                }
            }));

        return view('fuel._historico_pedidos', [
            'contagens' => (clone $base)->selectRaw('estado, COUNT(*) as n')->groupBy('estado')->pluck('n', 'estado'),
            'pedidos'   => $base->with('fuelLog')->when($f['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
                ->latest('id')->paginate(20)->withQueryString(),
            'f'         => $f,
        ]);
    }

    public function contagem()
    {
        return response()->json(['n' => FuelRequest::pendentes()->count()])->header('Cache-Control', 'no-store');
    }

    public function atender(Request $request, FuelRequest $pedido)
    {
        $log = $this->pedidos->atender($request, $pedido);
        session()->flash('success', "Pedido nº {$pedido->id} atendido: " . number_format((float) $log->quantity, 0, ',', '.') . 'L.');

        return response()->json(['success' => true]);
    }

    public function recusar(Request $request, FuelRequest $pedido)
    {
        $this->pedidos->recusar($request, $pedido);
        session()->flash('success', "Pedido nº {$pedido->id} recusado.");

        return response()->json(['success' => true]);
    }
}
