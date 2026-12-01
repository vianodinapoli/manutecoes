<?php

namespace App\Http\Controllers;

use App\Models\FuelRequest;
use App\Models\Tank;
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
            'pendentes' => FuelRequest::pendentes()->oldest('id')->get(),
            'recentes'  => FuelRequest::with('fuelLog')->where('estado', '!=', 'pendente')->latest('tratado_em')->limit(15)->get(),
            'tanques'   => Tank::orderBy('nome')->get(),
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
