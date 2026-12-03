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
        $this->avisar($op, "Nova operação planeada: {$op->navio}", [
            $op->empresa,
            $op->data_chegada ? 'chegada ' . $op->data_chegada->format('d/m/Y') : null,
        ]);
    }

    public function updated(DischargeOperation $op): void
    {
        if (! $op->wasChanged('status')) {
            return;
        }
        $antes = $op->getOriginal('status');

        match (true) {
            $op->status === 'active' && $antes === 'planned' => $this->avisar($op, "Descarga iniciada: {$op->navio}", [
                $op->empresa, $this->esperado($op), 'Já se podem registar camiões',
            ]),
            $op->status === 'active' && $antes === 'archived' => $this->avisar($op, "Operação reactivada: {$op->navio}", [
                $op->empresa, 'Já se podem registar camiões',
            ]),
            $op->status === 'archived' => $this->avisar($op, "Descarga terminada: {$op->navio}", [
                $op->empresa, $this->balanco($op), 'Operação arquivada',
            ]),
            default => null,
        };
    }

    private function avisar(DischargeOperation $op, string $titulo, array $corpo): void
    {
        $quem = auth()->id();
        dispatch(fn () => app(NotificacoesPush::class)->operacao($op, $titulo, $corpo, $quem))->afterResponse();
    }

    private function esperado(DischargeOperation $op): ?string
    {
        $t = (float) $op->quantidade_esperada;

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
