<?php

namespace App\Http\Controllers;

use App\Exports\RelatorioConfirmadosXlsx;
use App\Models\DischargeOperation;
use Carbon\Carbon;
use Illuminate\Http\Request;

class OperationReportController extends Controller
{
    /** Horas em trânsito (desde a saída do porto) a partir das quais o camião conta como atrasado. */
    private const HORAS_ATRASO = 4;

    public function confirmed(Request $request, DischargeOperation $operation)
    {
        $data = $request->validate([
            'de'      => ['required', 'date'],
            'ate'     => ['required', 'date', 'after_or_equal:de'],
            'formato' => ['nullable', 'in:xlsx'],
        ]);

        // A hora escolhida é hora de Maputo; converte para o fuso da aplicação
        // (onde os datetimes estão guardados).
        $appTz = config('app.timezone');
        $de  = Carbon::parse($data['de'], 'Africa/Maputo')->setTimezone($appTz);
        $ate = Carbon::parse($data['ate'], 'Africa/Maputo')->setTimezone($appTz);

        // Confirmado = pesagem completa. A hora de confirmação é a mais tardia
        // entre peso_bruto_em e tara_em, e tem de cair dentro do intervalo.
        $q = $operation->discharges()
            ->where('status', 'confirmed')
            ->whereNotNull('peso_bruto_em')
            ->whereNotNull('tara_em')
            ->where('peso_bruto_em', '<=', $ate)
            ->where('tara_em', '<=', $ate)
            ->where(function ($w) use ($de) {
                $w->where('peso_bruto_em', '>=', $de)
                  ->orWhere('tara_em', '>=', $de);
            });

        $tot = (clone $q)->selectRaw(
            'COUNT(*) as camioes,
             COALESCE(SUM(COALESCE(sacos_confirmados, total_sacos)), 0) as sacos,
             COALESCE(SUM(peso_liquido), 0) as peso_kg'
        )->first();

        // Estado ACTUAL dos camiões da operação (não depende do intervalo).
        $porEstado = $operation->discharges()
            ->selectRaw('status, COUNT(*) as n')
            ->whereIn('status', ['loaded', 'in_transit', 'weighing'])
            ->groupBy('status')
            ->pluck('n', 'status');

        $emTransito = $operation->discharges()->where('status', 'in_transit')->get();

        // Atrasados: em trânsito há mais de HORAS_ATRASO horas.
        $limiteAtraso = now()->subHours(self::HORAS_ATRASO);
        $atrasados = $emTransito->filter(
            fn ($d) => $d->saiu_porto_em && Carbon::parse($d->saiu_porto_em)->lt($limiteAtraso)
        )->count();

        // Camiões confirmados no intervalo (carregados uma só vez para
        // divergências, produtos e Excel).
        $confirmados = (clone $q)->with(['items.operationItem'])->get();

        // Divergências: camiões confirmados no intervalo com divergência na balança
        // (mesma regra do modelo e do relatório da operação).
        $divergencias = $confirmados
            ->filter(fn ($d) => $d->hasDivergence())
            ->count();

        // Tipo de carga: produtos definidos no plano da operação, com a quantidade
        // confirmada de cada um nos camiões do intervalo.
        $linhas = $confirmados->flatMap(fn ($d) => $d->items);

        // Lançado no porto (hora de carregamento; se faltar, a do registo):
        // no intervalo e acumulado até ao fim do intervalo.
        $tD = (new \App\Models\Discharge)->getTable();
        $tI = (new \App\Models\DischargeItem)->getTable();
        $horaPorto = "COALESCE($tD.carregado_em, $tD.created_at)";
        $porto = fn ($ate2, $de2 = null) => \App\Models\DischargeItem::query()
            ->join($tD, "$tD.id", '=', "$tI.discharge_id")
            ->where("$tD.operation_id", $operation->id)
            ->whereRaw("$horaPorto <= ?", [$ate2])
            ->when($de2, fn ($w) => $w->whereRaw("$horaPorto >= ?", [$de2]))
            ->selectRaw("$tI.operation_item_id as id, SUM($tI.quantidade) as q")
            ->groupBy("$tI.operation_item_id")
            ->pluck('q', 'id');
        $portoIntervalo = $porto($ate, $de);
        $portoAcumulado = $porto($ate);

        $produtos = $operation->items()->get()->map(function ($p) use ($linhas, $portoIntervalo, $portoAcumulado) {
            $qtd = $linhas
                ->filter(fn ($i) => (int) $i->operation_item_id === (int) $p->id)
                ->sum(fn ($i) => (float) ($i->quantidade_confirmada ?? $i->quantidade ?? 0));

            // Peso pelo plano: sacos × kg de cada saco (a granel já está em toneladas)
            $kg = $p->unidade === 'saco' ? (float) $p->peso_unitario_kg : 1000.0;
            $plano = (float) $p->quantidade;
            $acum = (float) ($portoAcumulado[$p->id] ?? 0);

            return [
                'id'            => $p->id,
                'nome'          => $p->nome,
                'unidade'       => $p->unidade,
                'unidade_label' => $p->unidade_label ?? ($p->unidade === 'saco' ? 'sacos' : 'toneladas'),
                'kg_unidade'    => $kg,
                'plano'         => round($plano, 3),
                'porto'         => round((float) ($portoIntervalo[$p->id] ?? 0), 3),
                'porto_acumulado' => round($acum, 3),
                'quantidade'    => round($qtd, 3),          // confirmado no intervalo
                'falta'         => round($plano - $acum, 3), // por lançar até ao fim do intervalo
                'peso_kg'       => round($qtd * $kg, 3),
                'plano_ton'     => round($plano * $kg / 1000, 3),
                'porto_ton'     => round((float) ($portoIntervalo[$p->id] ?? 0) * $kg / 1000, 3),
                'acumulado_ton' => round($acum * $kg / 1000, 3),
            ];
        })->values();

        $resultado = [
            'camioes'   => (int) $tot->camioes,
            'sacos'     => (int) $tot->sacos,
            'toneladas' => round(((float) $tot->peso_kg) / 1000, 3),

            'carregados'  => (int) ($porEstado['loaded'] ?? 0),
            'em_transito' => (int) ($porEstado['in_transit'] ?? 0),
            'a_pesar'     => (int) ($porEstado['weighing'] ?? 0),

            'esperada_ton'    => $operation->quantidade_esperada !== null ? (float) $operation->quantidade_esperada : null,
            'em_transito_ton' => round(((float) $emTransito->sum('peso_total_estimado')) / 1000, 3),

            'atrasados'    => $atrasados,
            'divergencias' => $divergencias,

            'produtos' => $produtos,
            // Recebido pelo plano (soma de quantidade × kg de cada produto), para comparar com a balança
            'recebido_plano_ton' => round($produtos->sum('peso_kg') / 1000, 3),
            // Lançado no porto, pelo plano (sacos × kg do BL)
            'porto_ton'      => round($produtos->sum('porto_ton'), 3),
            'acumulado_ton'  => round($produtos->sum('acumulado_ton'), 3),
            'plano_ton'      => round($produtos->sum('plano_ton'), 3),
        ];

        // Exportar para Excel: o mesmo balanço, organizado em folhas.
        if (($data['formato'] ?? null) === 'xlsx') {
            return RelatorioConfirmadosXlsx::gerar($resultado, [
                'navio'       => $operation->navio,
                'empresa'     => $operation->empresa,
                'de'          => $data['de'],
                'ate'         => $data['ate'],
                'confirmados' => $confirmados,
            ]);
        }

        return $resultado;
    }
}