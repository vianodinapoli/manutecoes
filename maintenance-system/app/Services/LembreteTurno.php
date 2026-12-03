<?php

namespace App\Services;

use App\Models\DischargeOperation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Às 07:00 e às 19:00 (hora de Maputo), em cada operação em curso, pede para conferir o turno
 * que acabou: camiões registados nas últimas 12 horas e os que ainda estão por confirmar.
 */
class LembreteTurno
{
    public const HORAS = [7, 19];
    public const TZ = 'Africa/Maputo';

    /** Envia o lembrete desta hora, se for hora e ainda não saiu. Devolve quantas operações avisou. */
    public function enviarSeForHora(?\DateTimeInterface $agora = null): int
    {
        $agora = Carbon::instance($agora ?? now())->setTimezone(self::TZ);
        if (! in_array($agora->hour, self::HORAS, true)) {
            return 0;
        }

        $turno = $agora->hour === 7 ? 'da noite' : 'do dia';
        $n = 0;
        foreach (DischargeOperation::where('status', 'active')->get() as $op) {
            // Uma vez por operação e por turno, mesmo que o agendador corra várias vezes nesta hora
            $chave = "turno:{$op->id}:" . $agora->format('Y-m-d-H');
            if (DB::table('lembretes')->insertOrIgnore(['chave' => $chave, 'enviado_em' => now()]) === 0) {
                continue;
            }

            $desde = $agora->copy()->subHours(12)->setTimezone(config('app.timezone'));
            $noTurno = $op->discharges()->where('created_at', '>=', $desde)->count();
            $porConfirmar = $op->discharges()->whereIn('status', ['loaded', 'pending', 'in_transit', 'weighing'])->count();

            app(NotificacoesPush::class)->conferirTurno(
                $op,
                "Conferir o turno {$turno}: {$op->navio}",
                implode(' · ', array_filter([
                    $noTurno . ($noTurno === 1 ? ' camião registado' : ' camiões registados') . ' no turno',
                    $porConfirmar > 0 ? "{$porConfirmar} por confirmar" : 'nenhum por confirmar',
                    'Toque para conferir',
                ])),
            );
            $n++;
        }

        return $n;
    }
}
