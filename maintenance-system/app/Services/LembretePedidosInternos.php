<?php

namespace App\Services;

use App\Models\MaterialPurchase;
use App\Models\MaterialPurchaseEvento;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Uma vez por dia (a partir das 08:00 de Maputo) avisa os super-admins dos pedidos internos
 * pendentes há mais de um dia. Quem trata os pedidos pode justificar porque ainda estão parados.
 */
class LembretePedidosInternos
{
    public const HORA = 8;
    public const TZ = 'Africa/Maputo';

    /** Pendentes há mais de um dia, os mais antigos primeiro. */
    public function atrasados(): Collection
    {
        return MaterialPurchase::with('items', 'user')->where('status', 'Pendente')
            ->where('created_at', '<=', now()->subDay())->oldest('created_at')->get();
    }

    /** Envia o lembrete de hoje, se ainda não saiu e se for hora. Devolve quantos pedidos tinha. */
    public function enviarSeForHora(?\DateTimeInterface $agora = null): int
    {
        $agora = \Illuminate\Support\Carbon::instance($agora ?? now())->setTimezone(self::TZ);
        if ($agora->hour < self::HORA) {
            return 0;
        }
        $pedidos = $this->atrasados();
        if ($pedidos->isEmpty()) {
            return 0;
        }
        // Só sai uma vez por dia, mesmo com vários servidores ou pedidos ao mesmo tempo
        if (DB::table('lembretes')->insertOrIgnore(['chave' => 'pedidos-internos:' . $agora->toDateString(), 'enviado_em' => now()]) === 0) {
            return 0;
        }

        $n = $pedidos->count();
        $velho = (int) $pedidos->first()->created_at->diffInDays(now());
        app(NotificacoesPush::class)->lembrete(
            fn () => PushSubscription::whereIn('user_id', self::superAdmins())->get(),
            $n === 1 ? '1 pedido interno pendente' : "{$n} pedidos internos pendentes",
            "O mais antigo tem {$velho} " . ($velho === 1 ? 'dia' : 'dias') . '. Toque para ver e justificar.',
            '/pedidos-internos/pendentes',
            'lembrete-internos',
        );

        return $n;
    }

    /** Justificação (opcional) de porque o pedido continua pendente. Avisa quem o fez. */
    public function justificar(MaterialPurchase $c, User $quem, string $texto): MaterialPurchaseEvento
    {
        $dias = (int) $c->created_at->diffInDays(now());
        $e = app(PedidosInternos::class)->registar($c, 'justificacao', $quem, trim($texto), ['dias' => $dias]);
        [$id, $ev] = [$c->id, $e->id];
        dispatch(fn () => app(NotificacoesPush::class)->pedidoInterno(MaterialPurchase::findOrFail($id), $ev))->afterResponse();

        return $e;
    }

    /** O que se mostra na janela e no tablet. */
    public function lista(): array
    {
        return $this->atrasados()->map(function ($c) {
            $ultima = MaterialPurchaseEvento::where('material_purchase_id', $c->id)->where('tipo', 'justificacao')->latest('id')->first();

            return [
                'id' => $c->id, 'pedido_por' => $c->user?->name, 'urgencia' => $c->urgencia,
                'dias' => (int) $c->created_at->diffInDays(now()), 'criado_em' => $c->created_at?->toIso8601String(),
                'artigos' => $c->items->map(fn ($i) => "{$i->quantity}× {$i->item_name}")->all(),
                'justificacao' => $ultima ? ['texto' => $ultima->texto, 'quem' => $ultima->quem, 'em' => $ultima->created_at?->toIso8601String()] : null,
            ];
        })->all();
    }

    public static function superAdmins(): array
    {
        return User::whereHas('roles', fn ($r) => $r->where('name', 'super-admin'))->pluck('id')->all();
    }
}
