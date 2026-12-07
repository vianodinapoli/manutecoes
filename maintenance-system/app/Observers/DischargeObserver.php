<?php

namespace App\Observers;

use App\Models\Discharge;
use App\Services\NotificacoesPush;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Avisos nos telemóveis quando um camião muda de estado, venha a mudança da central ou do tablet. */
class DischargeObserver implements ShouldHandleEventsAfterCommit
{
    /** Lançado na Central já com peso: avisa que está a pesar, ou que ficou concluído (os dois pesos). */
    public function created(Discharge $d): void
    {
        if (! $d->lancado_central) {
            return;
        }

        if ($d->status === 'weighing') {
            $this->avisar($d, 'weighing');
        } elseif ($d->status === 'confirmed' && $d->saiu_descarga_em !== null) {
            $this->avisar($d, 'confirmed');
        }
    }

    public function updated(Discharge $d): void
    {
        // Só a mudança de estado: corrigir os pesos de um camião já confirmado não volta a avisar
        if (! $d->wasChanged('status') || ! in_array($d->status, ['in_transit', 'weighing', 'confirmed'], true)) {
            return;
        }

        $this->avisar($d, $d->status);
    }

    private function avisar(Discharge $d, string $estado): void
    {
        dispatch(fn () => match ($estado) {
            'confirmed' => app(NotificacoesPush::class)->descargaConcluida($d),
            'weighing'  => app(NotificacoesPush::class)->aPesar($d),
            default     => app(NotificacoesPush::class)->saiuDoPorto($d),
        })->afterResponse();
    }
}
