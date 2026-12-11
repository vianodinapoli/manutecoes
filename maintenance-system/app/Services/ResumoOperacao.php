<?php

namespace App\Services;

use App\Models\DischargeOperation;

/**
 * Números de uma operação: resumo, plano vs. realizado por produto e transportadoras.
 * Usado pelo relatório da central e pelo resumo das operações arquivadas no tablet.
 */
class ResumoOperacao
{
    /** @return array{discharges: \Illuminate\Support\Collection, nomesEtapas: \Illuminate\Support\Collection, resumo: array, porProduto: \Illuminate\Support\Collection, porTransp: \Illuminate\Support\Collection, semCamioes: \Illuminate\Support\Collection} */
    public static function calcular(DischargeOperation $operation): array
    {
            $operation->load(['items', 'startedBy', 'archivedBy', 'locations']);

            $discharges = $operation->discharges()
                ->with(['items.operationItem', 'registeredBy', 'confirmedBy', 'atrasoJustificadoPor', 'location', 'editor', 'edicoes'])
                ->withExists('signature as assinado')
                ->orderBy('data')->orderBy('id')
                ->get();

            // Quem marcou cada um dos 4 tempos (nomes de uma só vez)
            $idsEtapas = $discharges->flatMap(fn ($d) => collect(\App\Models\Discharge::ETAPAS)->map(fn ($e) => $d->{$e . '_por'}))->filter()->unique();
            $nomesEtapas = $idsEtapas->isNotEmpty() ? \App\Models\User::whereIn('id', $idsEtapas)->pluck('name', 'id') : collect();

            $kgUn        = fn ($it) => $it->unidade === 'tonelada' ? 1000 : (float) $it->peso_unitario_kg;
            $confirmadas = $discharges->where('status', 'confirmed');
            $pendentes   = $discharges->where('status', '!=', 'confirmed');

            // ── 1. Resumo ──
            $portoKg    = (float) $discharges->sum('peso_total_estimado');
            $balancaKg  = (float) $confirmadas->sum('peso_liquido');
            $estConfKg  = (float) $confirmadas->sum('peso_total_estimado');
            $esperadoKg = (float) $operation->quantidade_esperada * 1000;
            $tempo      = $discharges->whereNotNull('tempo_transporte')->avg('tempo_transporte');

            $resumo = [
                'esperado_ton'  => (float) $operation->quantidade_esperada,
                'porto_ton'     => round($portoKg / 1000, 3),
                'balanca_ton'   => round($balancaKg / 1000, 3),
                'falta_ton'     => round(($esperadoKg - $balancaKg) / 1000, 3),
                'lancado_pct'   => $esperadoKg > 0 ? min(100, round($portoKg / $esperadoKg * 100, 1)) : 0,
                'progresso'     => $esperadoKg > 0 ? min(100, round($balancaKg / $esperadoKg * 100, 1)) : 0,
                'camioes'       => $discharges->count(),
                'confirmados'   => $confirmadas->count(),
                'por_confirmar' => $pendentes->count(),
                'divergencias'  => $discharges->filter(fn ($d) => $d->hasDivergence())->count(),
                'tempo_medio'   => $tempo ? (int) round($tempo) : null,
                'dif_peso_kg'   => round($balancaKg - $estConfKg, 1),   // pesado vs estimado (só confirmados)
                // contagens extra, para não ficarem dúvidas
                'por_estado'    => collect(\App\Models\Discharge::$statusLabels)
                    ->map(fn ($rot, $st) => ['rotulo' => $rot, 'n' => $discharges->where('status', $st)->count()])
                    ->filter(fn ($e) => $e['n'] > 0)->values()->all(),
                'central'       => $discharges->where('lancado_central', true)->count(),
                'assinados'     => $discharges->where('assinado', true)->count(),
                'atraso_just'   => $discharges->filter(fn ($d) => $d->atrasoJustificado())->count(),
                'atraso_sem'    => $discharges->filter(fn ($d) => $d->atrasoSemJustificacao())->count(),
                'editados'      => $discharges->filter(fn ($d) => $d->edicoes->isNotEmpty())->count(),
                'ciclo_medio'   => ($c = $discharges->map(fn ($d) => $d->cicloMinutos())->filter(fn ($v) => $v !== null)->avg()) ? (int) round($c) : null,
                'liquido_medio' => $confirmadas->whereNotNull('peso_liquido')->count()
                    ? round((float) $confirmadas->whereNotNull('peso_liquido')->avg('peso_liquido')) : null,
                'sacos'         => (int) $discharges->sum('total_sacos'),
                'primeiro'      => $discharges->min('data'),
                'ultimo'        => $discharges->max('data'),
            ];

            // ── 2. Plano vs realizado por produto ──
            $porProduto = $operation->items->map(function ($it) use ($discharges, $kgUn) {
                $reg = $regConf = $conf = 0.0;

                foreach ($discharges as $d) {
                    foreach ($d->items as $l) {
                        if ($l->operation_item_id != $it->id) {
                            continue;
                        }
                        $reg += (float) $l->quantidade;
                        if ($d->status === 'confirmed') {
                            $regConf += (float) $l->quantidade;
                            $conf    += (float) $l->quantidade_confirmada;
                        }
                    }
                }

                $kg = $kgUn($it);

                return [
                    'item'          => $it,
                    'plano'         => (float) $it->quantidade,
                    'registado'     => $reg,
                    'confirmado'    => $conf,
                    'falta'         => round((float) $it->quantidade - $reg, 3),
                    'dif'           => round($conf - $regConf, 3),      // balança vs porto (confirmados)
                    'plano_kg'      => (float) $it->quantidade * $kg,
                    'porto_kg'      => $reg * $kg,
                    'confirmado_kg' => $conf * $kg,
                ];
            });

            // ── 3. Por transportadora ──
            $extras = $operation->transportadorasExtra();

            // Junta a mesma transportadora escrita com maiúsculas/espaços diferentes ("BOBBY" = "Bobby")
            $porTransp = $discharges
                ->groupBy(fn ($d) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $d->transportadora))))
                ->map(function ($g) use ($extras) {
                    $nome = $g->countBy(fn ($d) => trim((string) $d->transportadora))->sortDesc()->keys()->first();
                    $t = $g->whereNotNull('tempo_transporte')->avg('tempo_transporte');
                    return [
                        'nome'         => $nome,
                        'extra'        => in_array(mb_strtolower($nome), $extras, true),
                        'camioes'      => $g->count(),
                        'confirmados'  => $g->where('status', 'confirmed')->count(),
                        'normal'       => $g->where('tipo_atrelado', 'normal')->count(),
                        'link'         => $g->where('tipo_atrelado', 'link')->count(),
                        'sacos'        => (int) $g->sum('total_sacos'),
                        'estimado_kg'  => (float) $g->sum('peso_total_estimado'),
                        'liquido_kg'   => (float) $g->where('status', 'confirmed')->sum('peso_liquido'),
                        'tempo_medio'  => $t ? (int) round($t) : null,
                        'divergencias' => $g->filter(fn ($d) => $d->hasDivergence())->count(),
                    ];
                })
                ->sortByDesc('camioes')
                ->values();

            // transportadoras previstas que não tiveram camiões
            $usadas = $porTransp->pluck('nome')->map(fn ($n) => mb_strtolower($n))->all();
            $semCamioes = collect($operation->transportadoras ?? [])
                ->reject(fn ($t) => in_array(mb_strtolower($t['nome']), $usadas, true))
                ->pluck('nome');

        return compact('discharges', 'nomesEtapas', 'resumo', 'porProduto', 'porTransp', 'semCamioes');
    }
}
