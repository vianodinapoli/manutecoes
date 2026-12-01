<?php

namespace App\Services;

use App\Models\Discharge;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Avisa quando um camião em viagem passa o limite laranja ou vermelho (config/operacoes.php). */
class AvisosDeAtraso
{
    /** Camiões esquecidos há mais tempo do que isto não avisam. */
    private const HORAS = 12;

    public function __construct(private NotificacoesPush $push) {}

    /** Devolve quantos camiões avisou. Nunca lança erro. */
    public function verificar(): int
    {
        if (! $this->push->configurado()) {
            return 0;
        }

        $avisados = 0;
        try {
            $camioes = Discharge::with('operation')
                ->whereIn('status', ['pending', 'in_transit'])
                ->where(fn ($q) => $q->whereNull('atraso_avisado')->orWhere('atraso_avisado', 'warn'))
                ->whereHas('operation', fn ($q) => $q->where('status', 'active'))
                ->get();

            foreach ($camioes as $d) {
                $minutos = $d->atrasoMinutos();
                $nivel   = $d->nivelAtraso($minutos);

                if ($nivel === '' || $nivel === $d->atraso_avisado || $minutos > self::HORAS * 60) {
                    continue;
                }

                // Só quem consegue marcar é que avisa: duas verificações ao mesmo tempo não repetem.
                // (sem mexer no updated_at, para os ecrãs não recarregarem por isto)
                $marcou = Discharge::whereKey($d->id)->where('atraso_avisado', $d->atraso_avisado)
                    ->toBase()->update(['atraso_avisado' => $nivel]);

                if ($marcou) {
                    $this->push->atraso($d, $minutos, $nivel);
                    $avisados++;
                }
            }
        } catch (Throwable $e) {
            Log::error('Avisos de atraso: ' . $e->getMessage());
        }

        return $avisados;
    }
}
