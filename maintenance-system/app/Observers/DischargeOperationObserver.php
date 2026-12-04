<?php

namespace App\Observers;

use App\Models\DischargeOperation;
use App\Services\NotificacoesPush;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Avisos nos telemóveis quando uma operação é planeada, iniciada, terminada ou reactivada. */
class DischargeOperationObserver implements ShouldHandleEventsAfterCommit
{
    public function created(DischargeOperation $op): void
    {
        if ($op->status !== 'planned') {
            return;
        }
        // O texto faz-se depois de gravar: os produtos do plano entram na mesma transacção
        $this->avisar($op, "Nova operação planeada: {$op->navio}", fn (DischargeOperation $o) => [
            $o->empresa,
            $o->data_chegada ? 'chegada ' . $o->data_chegada->format('d/m/Y') : null,
            $this->produtos($o),
            $this->esperado($o),
        ]);
    }

    public function updated(DischargeOperation $op): void
    {
        if (! $op->wasChanged('status')) {
            return;
        }
        $antes = $op->getOriginal('status');

        match (true) {
            $op->status === 'active' && $antes === 'planned' => $this->avisar($op, "Descarga iniciada: {$op->navio}", fn ($o) => [
                $o->empresa, $this->esperado($o), 'Já se podem registar camiões',
            ]),
            $op->status === 'active' && $antes === 'archived' => $this->avisar($op, "Operação reactivada: {$op->navio}", fn ($o) => [
                $o->empresa, 'Já se podem registar camiões',
            ]),
            $op->status === 'archived' => $this->avisar($op, "Descarga terminada: {$op->navio}", fn ($o) => [
                $o->empresa, $this->balanco($o), 'Operação arquivada',
            ]),
            default => null,
        };
    }

    private function avisar(DischargeOperation $op, string $titulo, callable $corpo): void
    {
        dispatch(function () use ($op, $titulo, $corpo) {
            $o = $op->fresh() ?? $op;
            app(NotificacoesPush::class)->operacao($o, $titulo, $corpo($o));
        })->afterResponse();
    }

    private function produtos(DischargeOperation $op): ?string
    {
        $itens = $op->items()->get();
        if ($itens->isEmpty()) {
            return null;
        }
        $qtd = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');

        return $itens->map(fn ($i) => "{$i->nome} " . $qtd($i->quantidade) . ($i->unidade === 'tonelada' ? ' t' : ' sacos'))->implode(', ');
    }

    private function esperado(DischargeOperation $op): ?string
    {
        $t = (float) $op->quantidade_esperada ?: $op->calcPesoEsperadoTon();

        return $t > 0 ? 'previstas ' . self::ton($t) : null;
    }

    private function balanco(DischargeOperation $op): string
    {
        $camioes = $op->discharges()->count();
        $kg = (float) $op->discharges()->where('status', 'confirmed')->sum('peso_liquido');

        return "{$camioes} " . ($camioes === 1 ? 'camião' : 'camiões') . ', ' . self::ton($kg / 1000) . ' recebidas';
    }

    private static function ton(float $t): string
    {
        return rtrim(rtrim(number_format($t, 1, ',', '.'), '0'), ',') . ' t';
    }
}
