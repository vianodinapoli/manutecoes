<?php

namespace App\Observers;

use App\Models\Discharge;
use App\Services\NotificacoesPush;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Avisos nos telemóveis quando um camião muda de estado, venha a mudança da central ou do tablet. */
class DischargeObserver implements ShouldHandleEventsAfterCommit
{
    public function updated(Discharge $d): void
    {
        // Só a mudança de estado: corrigir os pesos de um camião já confirmado não volta a avisar
        if (! $d->wasChanged('status') || ! in_array($d->status, ['in_transit', 'confirmed'], true)) {
            return;
        }

        $estado = $d->status;
        dispatch(fn () => $estado === 'confirmed'
            ? app(NotificacoesPush::class)->descargaConcluida($d)
            : app(NotificacoesPush::class)->saiuDoPorto($d)
        )->afterResponse();
    }
}
