<?php

namespace App\Services;

use App\Models\PresencaAusencia;
use App\Models\PresencaNotaDia;
use App\Models\PresencaPessoa;
use App\Models\PresencaRegisto;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Regras do módulo Presenças: leitura do cartão (entrada / saída), atrasos e mapa mensal.
 * As horas guardam-se em UTC; os dias e os horários contam em hora de Maputo.
 */
class Presencas
{
    public const TZ = 'Africa/Maputo';

    /** Segundos em que uma segunda leitura do mesmo cartão é ignorada. */
    public const REPETIDA_SEG = 120;

    /** Entrou tantos minutos depois da hora: conta como entrada a meio do dia (não como atraso normal). */
    public const MEIO_DIA_MIN = 180;

    /**
     * Lê o cartão de uma pessoa. A primeira leitura do dia é a entrada; as seguintes são a saída.
     * Devolve ['accao' => entrada|saida|repetida, 'registo' => PresencaRegisto, 'atrasado' => bool].
     */
    public function lerCartao(PresencaPessoa $p, ?Carbon $em = null, ?int $userId = null, ?int $viaturaId = null): array
    {
        $em    = ($em ?? now())->copy()->utc();
        $local = $em->copy()->setTimezone(self::TZ);
        $dia   = $local->toDateString();

        return DB::transaction(function () use ($p, $em, $local, $dia, $userId, $viaturaId) {
            $r = PresencaRegisto::where('pessoa_id', $p->id)->whereDate('data', $dia)->lockForUpdate()->first();

            if (! $r) {
                $atraso = $this->minutosDeAtraso($p, $local);
                $r = PresencaRegisto::create([
                    'pessoa_id'     => $p->id,
                    'data'          => $dia,
                    'entrada_em'    => $em,
                    'entrada_por'   => $userId,
                    'viatura_id'    => $viaturaId ?: $p->viatura_id,
                    'outra_viatura' => $viaturaId && $p->viatura_id && (int) $viaturaId !== (int) $p->viatura_id,
                    'atraso_min'    => $atraso,
                    'meio_dia'      => $atraso >= self::MEIO_DIA_MIN,
                ]);

                return ['accao' => 'entrada', 'registo' => $r, 'atrasado' => $this->atrasado($p, $atraso)];
            }

            $ultima = $r->saida_em ?? $r->entrada_em;
            if ($ultima && $em->lt($ultima->copy()->addSeconds(self::REPETIDA_SEG))) {
                return ['accao' => 'repetida', 'registo' => $r, 'atrasado' => false];
            }

            // Leituras atrasadas (sem rede) mais antigas que a saída já gravada não a substituem
            if (! $r->saida_em || $em->gt($r->saida_em)) {
                $r->update(['saida_em' => $em, 'saida_por' => $userId]);
            }

            return ['accao' => 'saida', 'registo' => $r, 'atrasado' => false];
        });
    }

    /** Minutos depois da hora de entrada (negativo = chegou cedo). */
    public function minutosDeAtraso(PresencaPessoa $p, Carbon $local): int
    {
        $hora = Carbon::parse($local->toDateString() . ' ' . $p->horaEntrada(), self::TZ);

        return (int) floor($hora->diffInMinutes($local, false));
    }

    /** Atrasado = passou da tolerância da empresa (e não é entrada a meio do dia). */
    public function atrasado(PresencaPessoa $p, int $atraso): bool
    {
        return $atraso > ($p->empresa->tolerancia_min ?? 10) && $atraso < self::MEIO_DIA_MIN;
    }

    /** Dados do cartão para o tablet (depois de ler). */
    public function resposta(PresencaPessoa $p, array $res): array
    {
        $r = $res['registo'];
        $p->loadMissing('empresa', 'viatura');

        return [
            'accao'    => $res['accao'],
            'atrasado' => $res['atrasado'],
            'pessoa'   => [
                'id'      => $p->id,
                'nome'    => $p->nome,
                'tipo'    => $p->tipo,
                'funcao'  => $p->funcao,
                'codigo'  => $p->cartao_codigo,
                'empresa' => $p->empresa->nome,
                'foto'    => $p->fotoDataUri(200),
                'viatura' => $p->viatura ? ['id' => $p->viatura->id, 'matricula' => $p->viatura->matricula] : null,
            ],
            'registo' => [
                'id'            => $r->id,
                'entrada'       => $r->entrada_em?->setTimezone(self::TZ)->format('H:i'),
                'saida'         => $r->saida_em?->setTimezone(self::TZ)->format('H:i'),
                'atraso_min'    => $r->atraso_min,
                'meio_dia'      => $r->meio_dia,
                'hora_entrada'  => $p->horaEntrada(),
                'viatura_id'    => $r->viatura_id,
                'outra_viatura' => $r->outra_viatura,
            ],
            // Viaturas da frota da mesma empresa (para escolher "outra viatura")
            'viaturas' => $p->viatura || $p->tipo === 'motorista' ? $this->viaturasPara($p) : [],
        ];
    }

    public function viaturasPara(PresencaPessoa $p): array
    {
        $empresa = mb_strtolower($p->empresa->nome);

        return \App\Models\FuelEquipamento::orderBy('matricula')->get(['id', 'matricula', 'empresa', 'tipo'])
            ->sortBy(fn ($v) => mb_strtolower((string) $v->empresa) === $empresa ? 0 : 1)
            ->map(fn ($v) => ['id' => $v->id, 'matricula' => $v->matricula, 'empresa' => $v->empresa, 'tipo' => $v->tipo])
            ->values()->all();
    }

    /**
     * Mapa do mês: para cada pessoa, o estado de cada dia e os totais.
     * Estados: ok, atraso, meio_dia, falta, ausencia (F/B/J/O), folga (fim de semana), hoje (ainda não chegou), futuro, antes (antes do cartão).
     */
    public function mapaMensal(Collection $pessoas, int $ano, int $mes): array
    {
        $ini  = Carbon::create($ano, $mes, 1, 0, 0, 0, self::TZ);
        $fim  = $ini->copy()->endOfMonth();
        $hoje = now(self::TZ)->startOfDay();
        $dias = collect(CarbonPeriod::create($ini, $fim))->map(fn ($d) => $d->copy());
        $ids  = $pessoas->pluck('id');

        $registos = PresencaRegisto::whereIn('pessoa_id', $ids)
            ->whereDate('data', '>=', $ini->toDateString())->whereDate('data', '<=', $fim->toDateString())->get()
            ->groupBy('pessoa_id')->map(fn ($g) => $g->keyBy(fn ($r) => $r->data->toDateString()));
        $ausencias = PresencaAusencia::whereIn('pessoa_id', $ids)
            ->whereDate('de', '<=', $fim->toDateString())->whereDate('ate', '>=', $ini->toDateString())->get()->groupBy('pessoa_id');
        $notas = PresencaNotaDia::whereIn('pessoa_id', $ids)
            ->whereDate('data', '>=', $ini->toDateString())->whereDate('data', '<=', $fim->toDateString())->get()
            ->groupBy('pessoa_id')->map(fn ($g) => $g->keyBy(fn ($n) => $n->data->toDateString()));

        $linhas = [];
        foreach ($pessoas as $p) {
            $criado = $p->created_at->copy()->setTimezone(self::TZ)->startOfDay();
            $tot = ['presentes' => 0, 'atrasos' => 0, 'min_atraso' => 0, 'faltas' => 0, 'ausencias' => 0, 'meio_dia' => 0, 'min_cedo' => 0, 'dias_cedo' => 0];
            $celulas = [];

            foreach ($dias as $d) {
                $k = $d->toDateString();
                $r = $registos[$p->id][$k] ?? null;
                $a = ($ausencias[$p->id] ?? collect())->first(fn ($x) => $d->between($x->de->copy()->startOfDay(), $x->ate->copy()->endOfDay()));
                $nota = $notas[$p->id][$k]->nota ?? null;

                if ($r) {
                    $estado = $r->meio_dia ? 'meio_dia' : ($this->atrasado($p, $r->atraso_min) ? 'atraso' : 'ok');
                    $tot['presentes']++;
                    if ($estado === 'atraso') { $tot['atrasos']++; $tot['min_atraso'] += $r->atraso_min; }
                    if ($estado === 'meio_dia') { $tot['meio_dia']++; }
                    if ($r->atraso_min < 0) { $tot['min_cedo'] += -$r->atraso_min; $tot['dias_cedo']++; }
                } elseif ($a) {
                    $estado = 'ausencia';
                    $tot['ausencias']++;
                } elseif ($d->gt($hoje)) {
                    $estado = 'futuro';
                } elseif ($d->eq($hoje)) {
                    $estado = 'hoje';   // ainda pode chegar: não conta como falta
                } elseif ($d->lt($criado)) {
                    $estado = 'antes';
                } elseif (! $p->trabalhaEm($d)) {
                    $estado = 'folga';
                } else {
                    $estado = 'falta';
                    $tot['faltas']++;
                }

                $celulas[$k] = [
                    'estado'  => $estado,
                    'entrada' => $r?->entrada_em?->setTimezone(self::TZ)->format('H:i'),
                    'saida'   => $r?->saida_em?->setTimezone(self::TZ)->format('H:i'),
                    'atraso'  => $r?->atraso_min,
                    'letra'   => $a ? PresencaAusencia::LETRA[$a->tipo] ?? 'O' : null,
                    'tipo_ausencia' => $a?->tipo,
                    'outra_viatura' => (bool) $r?->outra_viatura,
                    'nota'    => $nota,
                ];
            }

            $tot['media_cedo'] = $tot['dias_cedo'] ? (int) round($tot['min_cedo'] / $tot['dias_cedo']) : 0;
            $linhas[] = ['pessoa' => $p, 'dias' => $celulas, 'tot' => $tot];
        }

        return ['dias' => $dias, 'linhas' => $linhas, 'inicio' => $ini, 'fim' => $fim];
    }
}
