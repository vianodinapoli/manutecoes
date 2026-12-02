<?php

namespace App\Services;

use App\Models\FuelRequest;
use App\Models\MaterialPurchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Throwable;

/**
 * Quantas coisas novas cada pessoa tem por ver: o número do menu, do separador e do ícone da app.
 *  - pedidos:     na central, pedidos internos com mensagem nova de quem pediu, ou acabados de chegar e ainda por abrir
 *  - meus:        pedidos internos desta pessoa onde a central escreveu ou mudou algo desde que os abriu
 *  - combustivel: pedidos de combustível por aprovar (para quem aprova)
 */
class Novidades
{
    public function contar(?User $u): array
    {
        $n = ['pedidos' => 0, 'meus' => 0, 'combustivel' => 0];
        if (! $u) {
            return $n + ['total' => 0];
        }

        // Cada parte falha sozinha: um contador nunca pode estragar a página
        try {
            if (PedidosInternos::eCentral($u)) {
                $n['pedidos'] = $this->paraCentral($u);
            }
        } catch (Throwable) {
        }
        try {
            $n['meus'] = $this->paraQuemPediu($u);
        } catch (Throwable) {
        }
        try {
            if ($u->can('aprovar-combustivel')) {
                $n['combustivel'] = FuelRequest::pendentes()->count();
            }
        } catch (Throwable) {
        }

        return $n + ['total' => array_sum($n)];
    }

    private function paraCentral(User $u): int
    {
        return MaterialPurchase::query()
            ->where('user_id', '!=', $u->id) // os pedidos que a própria pessoa fez contam em "meus"
            ->where(fn (Builder $q) => $q
                // Mensagem de quem pediu depois da última vez que a central abriu o pedido
                ->whereExists(fn (Query $e) => $this->eventos($e)
                    ->where('e.do_pedinte', true)->where('e.tipo', 'mensagem')
                    ->whereRaw('e.id > COALESCE(material_purchases.visto_central_ate, 0)'))
                // Pedido novo: nunca aberto na central e ainda ninguém da central lhe tocou
                ->orWhere(fn (Builder $w) => $w
                    ->whereNull('visto_central_ate')
                    ->whereExists(fn (Query $e) => $this->eventos($e)->where('e.tipo', 'criado'))
                    ->whereNotExists(fn (Query $e) => $this->eventos($e)->where('e.do_pedinte', false))))
            ->count();
    }

    private function paraQuemPediu(User $u): int
    {
        return MaterialPurchase::query()
            ->where('user_id', $u->id)
            ->whereExists(fn (Query $e) => $this->eventos($e)
                ->where('e.do_pedinte', false)->where('e.tipo', '!=', 'criado')
                ->whereRaw('e.id > COALESCE(material_purchases.visto_pedinte_ate, 0)'))
            ->count();
    }

    private function eventos(Query $q): Query
    {
        return $q->selectRaw('1')->from('material_purchase_eventos as e')
            ->whereColumn('e.material_purchase_id', 'material_purchases.id');
    }
}
