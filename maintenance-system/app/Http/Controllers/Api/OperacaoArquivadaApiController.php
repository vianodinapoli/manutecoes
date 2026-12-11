<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DischargeOperation;
use App\Services\ResumoOperacao;
use Carbon\Carbon;

/**
 * Operações arquivadas no tablet: lista em cards e o resumo de cada uma (só consulta).
 * Os números vêm de ResumoOperacao, os mesmos do relatório da central.
 */
class OperacaoArquivadaApiController extends Controller
{
    private const TZ = 'Africa/Maputo';

    public function index()
    {
        return DischargeOperation::archived()
            ->with('items')
            ->withCount('discharges')
            ->withSum(['discharges as liquido_kg' => fn ($q) => $q->where('status', 'confirmed')], 'peso_liquido')
            ->withMin('discharges as primeiro', 'data')
            ->withMax('discharges as ultimo', 'data')
            ->orderByDesc('archived_at')->orderByDesc('id')
            ->get()
            ->map(function (DischargeOperation $op) {
                $esperado = (float) $op->quantidade_esperada;
                $recebido = round((float) $op->liquido_kg / 1000, 1);

                return [
                    'id'           => $op->id,
                    'navio'        => $op->navio,
                    'empresa'      => $op->empresa,
                    'bl'           => $op->bl,
                    'arquivada_em' => $this->hora($op->archived_at),
                    'primeiro'     => $op->primeiro ? Carbon::parse($op->primeiro)->toDateString() : null,
                    'ultimo'       => $op->ultimo ? Carbon::parse($op->ultimo)->toDateString() : null,
                    'camioes'      => (int) $op->discharges_count,
                    'esperado_ton' => $esperado,
                    'recebido_ton' => $recebido,
                    'pct'          => $esperado > 0 ? round($recebido / $esperado * 100, 1) : 0,
                    'produtos'     => $op->items->pluck('nome')->values(),
                    'conferida'    => $op->conferencia === 'concluida',
                ];
            })
            ->values();
    }

    public function show(DischargeOperation $operation)
    {
        abort_unless($operation->isArchived(), 404, 'Esta operação não está arquivada.');

        $d = ResumoOperacao::calcular($operation);
        $r = $d['resumo'];
        $r1 = fn ($v) => round((float) $v, 1);

        return [
            'id'            => $operation->id,
            'navio'         => $operation->navio,
            'empresa'       => $operation->empresa,
            'bl'            => $operation->bl,
            'factura'       => $operation->factura,
            'data_chegada'  => $operation->data_chegada ? Carbon::parse($operation->data_chegada)->toDateString() : null,
            'iniciada_em'   => $this->hora($operation->started_at),
            'iniciada_por'  => $operation->startedBy?->name,
            'arquivada_em'  => $this->hora($operation->archived_at),
            'arquivada_por' => $operation->archivedBy?->name,
            'locais'        => $operation->locations->map(fn ($l) => $l->nome . ($l->pivot->principal ? ' (principal)' : ''))->values(),
            'conferencia'   => $operation->conferenciaPayload(),
            'observacoes'   => $operation->observacoes,
            'resumo'        => [
                'esperado_ton'  => $r1($r['esperado_ton']),
                'porto_ton'     => $r1($r['porto_ton']),
                'balanca_ton'   => $r1($r['balanca_ton']),
                'falta_ton'     => $r1($r['falta_ton']),
                'lancado_pct'   => $r['lancado_pct'],
                'progresso'     => $r['progresso'],
                'camioes'       => $r['camioes'],
                'confirmados'   => $r['confirmados'],
                'por_confirmar' => $r['por_confirmar'],
                'divergencias'  => $r['divergencias'],
                'atrasos_just'  => $r['atraso_just'],
                'atrasos_sem'   => $r['atraso_sem'],
                'editados'      => $r['editados'],
                'central'       => $r['central'],
                'tempo_medio'   => $r['tempo_medio'],
                'ciclo_medio'   => $r['ciclo_medio'],
                'liquido_medio' => $r['liquido_medio'],
                'dif_peso_kg'   => $r['dif_peso_kg'],
                'sacos'         => $r['sacos'],
                'primeiro'      => $r['primeiro'] ? Carbon::parse($r['primeiro'])->toDateString() : null,
                'ultimo'        => $r['ultimo'] ? Carbon::parse($r['ultimo'])->toDateString() : null,
            ],
            'produtos' => $d['porProduto']->map(fn ($p) => [
                'nome'           => $p['item']->nome,
                'unidade_label'  => $p['item']->unidade_label,
                'plano'          => $p['plano'],
                'registado'      => $p['registado'],
                'confirmado'     => $p['confirmado'],
                'dif'            => $p['dif'],
                'plano_ton'      => $r1($p['plano_kg'] / 1000),
                'porto_ton'      => $r1($p['porto_kg'] / 1000),
                'confirmado_ton' => $r1($p['confirmado_kg'] / 1000),
            ])->values(),
            'transportadoras' => $d['porTransp']->map(fn ($t) => [
                'nome'         => $t['nome'],
                'camioes'      => $t['camioes'],
                'confirmados'  => $t['confirmados'],
                'sacos'        => $t['sacos'],
                'porto_ton'    => $r1($t['estimado_kg'] / 1000),
                'balanca_ton'  => $r1($t['liquido_kg'] / 1000),
                'tempo_medio'  => $t['tempo_medio'],
                'divergencias' => $t['divergencias'],
            ])->values(),
        ];
    }

    private function hora($t): ?string
    {
        return $t ? Carbon::parse($t)->timezone(self::TZ)->toIso8601String() : null;
    }
}
