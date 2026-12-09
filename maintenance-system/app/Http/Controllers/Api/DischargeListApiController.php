<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DischargeOperation;
use Illuminate\Http\Request;

class DischargeListApiController extends Controller
{
    public function index(Request $request, DischargeOperation $operation)
    {
        $q = $operation->discharges();

        if ($s = trim((string) $request->query('q'))) {
            $like = '%' . mb_strtolower($s) . '%';
            $q->where(function ($w) use ($like) {
                $w->whereRaw('LOWER(matricula) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(motorista) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(numero_guia) LIKE ?', [$like])
                  ->orWhereRaw('LOWER(transportadora) LIKE ?', [$like]);
            });
        }

        $st = (string) $request->query('st');
        if ($st === 'por_confirmar') {
            // ainda não chegaram à balança: carregados + em trânsito
            $q->whereIn('status', ['loaded', 'pending', 'in_transit']);
        } elseif (in_array($st, ['loaded', 'pending', 'in_transit', 'weighing', 'confirmed'], true)) {
            $q->where('status', $st);
        }

        if ($tr = trim((string) $request->query('tr'))) {
            $q->whereRaw('LOWER(transportadora) = ?', [mb_strtolower($tr)]);
        }

        $at = (string) $request->query('at');
        if ($at === 'nd') {
            $q->whereNull('tipo_atrelado');
        } elseif (in_array($at, ['normal', 'link'], true)) {
            $q->where('tipo_atrelado', $at);
        }

        if ($de = $request->query('de'))   { $q->whereDate('data', '>=', $de); }
        if ($ate = $request->query('ate')) { $q->whereDate('data', '<=', $ate); }

        $porPagina = in_array((int) $request->query('pp'), [15, 30, 50], true) ? (int) $request->query('pp') : 15;

        $p = $q->with(['editor', 'items.operationItem'])->orderByDesc('id')->paginate($porPagina, ['*'], 'page', max(1, (int) $request->query('pagina', $request->query('page', 1))));

                $data = $p->getCollection()->map(function ($d) {
            // O atraso só conta depois de sair do porto (Carregado ainda não saiu).
            $emTransito = in_array($d->status, ['in_transit', 'pending', 'weighing', 'confirmed'], true);
            $minAtraso  = $emTransito ? $d->atrasoMinutos() : null;

            return [
                'id'                  => $d->id,
                'data'                => $d->data->format('Y-m-d'),
                'hora_saida_porto'    => $d->hora_saida_porto ? substr((string) $d->hora_saida_porto, 0, 5) : null,
                'motorista'           => $d->motorista,
                'matricula'           => $d->matricula,
                'transportadora'      => $d->transportadora,
                'numero_guia'         => $d->numero_guia,
                'tipo_atrelado'       => $d->tipo_atrelado,
                'matricula_atrelado_1'=> $d->matricula_atrelado_1,
                'matricula_atrelado_2'=> $d->matricula_atrelado_2,
                'status'              => $d->status,
                'total_sacos'         => (int) $d->total_sacos,
                // tipo de carga (produtos com quantidade, ex. «ALTA» ou «ALTA / BAIXA»)
                'tipo_carga'          => $d->items
                    ->filter(fn ($i) => (float) ($i->quantidade_confirmada ?? $i->quantidade) > 0)
                    ->map(fn ($i) => $i->operationItem?->nome)
                    ->filter()->unique()->implode(' / ') ?: null,
                'peso_total_estimado' => (float) $d->peso_total_estimado,
                // pesagem na balança (null enquanto não pesar)
                'peso_bruto'          => $d->peso_bruto !== null ? (float) $d->peso_bruto : null,
                'tara'                => $d->tara !== null ? (float) $d->tara : null,
                'peso_liquido'        => $d->peso_liquido !== null ? (float) $d->peso_liquido : null,
                // os 4 tempos (ISO 8601, hora do servidor)
                'carregado_em'        => $d->carregado_em?->toIso8601String(),
                'saiu_porto_em'       => $d->saiu_porto_em?->toIso8601String(),
                'chegou_balanca_em'   => $d->chegou_balanca_em?->toIso8601String(),
                'saiu_descarga_em'    => $d->saiu_descarga_em?->toIso8601String(),
                // atraso até à balança: 'ok' (normal) | 'warn' (laranja) | 'danger' (vermelho)
                'atraso_minutos'      => $minAtraso,
                'nivel_atraso'        => $minAtraso === null ? null : ($d->nivelAtraso($minAtraso) ?: 'ok'),
                'observacoes'         => $d->observacoes,
                'ticket_balanca'      => $d->ticket_balanca,
                'lancado_central'     => (bool) $d->lancado_central,
                'editado_por_nome'    => $d->editor?->name,
                'editado_em'          => ($d->editado_em ? \Illuminate\Support\Carbon::parse($d->editado_em)->toIso8601String() : null),
                'atraso_motivo'       => $d->atrasoMotivoTexto(),
            ];
        })->values();

        $porEstado = $operation->discharges()
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return [
            'data' => $data,
            'meta' => [
                'pagina'    => $p->currentPage(),
                'ultima'    => $p->lastPage(),
                'por_pagina'=> $p->perPage(),
                'total'     => $p->total(),
                'de'        => $p->firstItem(),
                'ate'       => $p->lastItem(),
            ],
            'contagens' => [
                'todos'         => (int) $porEstado->sum(),
                'por_confirmar' => (int) (($porEstado['loaded'] ?? 0) + ($porEstado['pending'] ?? 0) + ($porEstado['in_transit'] ?? 0)),
                'loaded'        => (int) ($porEstado['loaded'] ?? 0),
                'in_transit'    => (int) (($porEstado['in_transit'] ?? 0) + ($porEstado['pending'] ?? 0)),
                'weighing'      => (int) ($porEstado['weighing'] ?? 0),
                'confirmed'     => (int) ($porEstado['confirmed'] ?? 0),
            ],
            'transportadoras' => $operation->discharges()
                ->select('transportadora')->distinct()->orderBy('transportadora')
                ->pluck('transportadora')->values(),
        ];
    }
}
