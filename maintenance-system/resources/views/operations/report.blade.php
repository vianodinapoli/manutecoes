<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relatório — {{ $operation->navio }}</title>

    @php
        $n    = fn ($v, $d = 0) => number_format((float) $v, $d, ',', '.');
        $q    = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        $ton  = fn ($kg) => number_format(((float) $kg) / 1000, 3, ',', '.');
        $sinal = fn ($v, $d = 0) => ($v > 0 ? '+' : '') . number_format((float) $v, $d, ',', '.');
        $mz   = fn ($t, $f = 'd/m/Y H:i') => $t ? \Illuminate\Support\Carbon::parse($t)->timezone('Africa/Maputo')->format($f) : '—';
        $refDoc = 'REL-' . str_pad($operation->id, 4, '0', STR_PAD_LEFT) . '/' . now()->format('Y');

        $estado = match ($operation->status) {
            'active'   => ['EM CURSO',  '#0aa2c0'],
            'archived' => ['ARQUIVADA', '#64748b'],
            default    => [$operation->status_label, '#64748b'],
        };
        $kgStatus = fn ($s) => \App\Models\Discharge::$statusLabels[$s] ?? $s;
        $extras = $operation->transportadorasExtra();
        $motivosAtraso = $discharges->filter(fn ($d) => $d->atrasoJustificado());
        $semJustificar = $discharges->filter(fn ($d) => $d->atrasoSemJustificacao());
    @endphp

    <style>
        @page {
            size: A4 landscape;
            margin: 12mm 12mm 14mm 12mm;
            @bottom-left  { content: "{{ $refDoc }} · {{ $operation->navio }}"; font-size: 8px; color: #888; }
            @bottom-right { content: "Página " counter(page) " de " counter(pages); font-size: 8px; color: #888; }
        }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: -apple-system, "Segoe UI", Helvetica, Arial, sans-serif; color: #1e293b; margin: 0;
               background: #eef1f5; font-size: 11px; line-height: 1.4; }

        /* barra de ferramentas (não imprime) */
        .toolbar { position: sticky; top: 0; z-index: 10; background: #0e1015; color: #fff; padding: 10px 24px;
                   display: flex; justify-content: space-between; align-items: center; }
        .toolbar a, .toolbar button { font: inherit; font-size: 12px; color: #fff; text-decoration: none; cursor: pointer;
                   background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.2); border-radius: 6px; padding: 6px 14px; }
        .toolbar button.primary { background: #c60a1a; border-color: #c60a1a; font-weight: 600; }
        .toolbar a:hover, .toolbar button:hover { opacity: .85; }

        .page { background: #fff; max-width: 1180px; margin: 18px auto; padding: 26px 30px; box-shadow: 0 2px 14px rgba(0,0,0,.08); }

        /* cabeçalho */
        .doc-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #c60a1a; padding-bottom: 12px; margin-bottom: 14px; }
        .doc-org { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: #64748b; }
        .doc-title { font-size: 20px; font-weight: 800; margin: 2px 0 0; letter-spacing: -.3px; }
        .doc-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .doc-meta { text-align: right; font-size: 10px; color: #64748b; line-height: 1.6; }
        .doc-meta b { color: #1e293b; }
        .estado { display: inline-block; color: #fff; font-weight: 700; font-size: 9px; letter-spacing: .8px;
                  padding: 2px 9px; border-radius: 20px; vertical-align: middle; margin-left: 8px; }

        /* secções */
        h2 { font-size: 11px; letter-spacing: 1.2px; text-transform: uppercase; color: #fff; background: #1e293b;
             padding: 5px 10px; margin: 18px 0 8px; border-radius: 3px; page-break-after: avoid; }
        h2 span { color: #fca5a5; margin-right: 6px; }
        .sec { page-break-inside: avoid; }

        /* ficha de identificação */
        .ficha { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0; border: 1px solid #e2e8f0; border-radius: 4px; }
        .ficha > div { padding: 7px 10px; border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; }
        .ficha > div:nth-child(4n) { border-right: none; }
        .ficha .l { font-size: 8.5px; text-transform: uppercase; letter-spacing: .8px; color: #94a3b8; font-weight: 600; }
        .ficha .v { font-size: 11.5px; font-weight: 600; margin-top: 1px; }

        /* cartões de resumo */
        .cards { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; }
        .card { border: 1px solid #e2e8f0; border-left: 4px solid var(--c, #1a56db); border-radius: 4px; padding: 8px 10px; }
        .card .l { font-size: 8.5px; text-transform: uppercase; letter-spacing: .8px; color: #94a3b8; font-weight: 700; }
        .card .v { font-size: 17px; font-weight: 800; line-height: 1.15; margin-top: 2px; }
        .card .s { font-size: 9px; color: #64748b; margin-top: 1px; }

        .bar { height: 9px; background: #e9edf2; border-radius: 5px; overflow: hidden; margin: 10px 0 3px; position: relative; }
        .bar .a { position: absolute; inset: 0 auto 0 0; background: #cbd5e1; }
        .bar .b { position: absolute; inset: 0 auto 0 0; background: linear-gradient(90deg,#1a56db,#0dcaf0); }
        .bar-leg { display: flex; justify-content: space-between; font-size: 9.5px; color: #64748b; }
        .dot { display: inline-block; width: 8px; height: 8px; border-radius: 2px; margin-right: 4px; }

        /* tabelas */
        table { width: 100%; border-collapse: collapse; }
        th { background: #f1f5f9; color: #475569; font-size: 8.5px; text-transform: uppercase; letter-spacing: .6px;
             padding: 5px 6px; border: 1px solid #e2e8f0; text-align: left; }
        td { padding: 4px 6px; border: 1px solid #e2e8f0; font-size: 10px; vertical-align: top; }
        tr { page-break-inside: avoid; }
        thead { display: table-header-group; }
        .r { text-align: right; } .c { text-align: center; }
        .nw { white-space: nowrap; }
        tfoot td { background: #f8fafc; font-weight: 700; }
        tr.div td { background: #fff7e6; }
        .pos { color: #198754; font-weight: 700; } .neg { color: #dc3545; font-weight: 700; } .mut { color: #94a3b8; }

        .tag { display: inline-block; font-size: 8.5px; font-weight: 700; padding: 1px 7px; border-radius: 20px; }
        .tag.ok   { background: #e6f4ec; color: #198754; }
        .tag.tr   { background: #e0f7fc; color: #0aa2c0; }
        .tag.pe   { background: #fff3cd; color: #856404; }
        .tag.dv   { background: #fd7e14; color: #fff; }
        .tag.extra{ background: #fd7e14; color: #fff; }
        .tag.atr { background: #fdecea; color: #b3261e; white-space: normal; display: inline-block; max-width: 170px; border-radius: 6px; margin-top: 2px; }
        .tag.atr-sem { background: #b3261e; color: #fff; margin-top: 2px; }
        .tag.cen  { background: #e8f0fe; color: #1a56db; }
        .facts { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-top: 8px; font-size: 10px; color: #475569; }
        .facts b { color: #0f172a; }
        .leg { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 18px; font-size: 9.5px; color: #475569; }
        .leg b { color: #0f172a; }
        td.cen-sem { color: #1a56db; font-style: italic; text-align: center; }
        .rel-perg { position: fixed; inset: 0; z-index: 50; background: rgba(15,23,42,.45); display: flex; align-items: center; justify-content: center; padding: 16px; }
        .rel-perg[hidden] { display: none; }
        .rel-perg-caixa { position: relative; background: #fff; border-radius: 14px; padding: 22px 22px 18px; max-width: 430px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
        .rel-perg-tit { font-size: 16px; font-weight: 800; color: #0f172a; margin-bottom: 6px; padding-right: 20px; }
        .rel-op { display: flex; gap: 10px; align-items: flex-start; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; cursor: pointer; font-size: 12px; color: #64748b; line-height: 1.4; }
        .rel-op:hover { background: #f8fafc; }
        .rel-perg-sub { font-size: 12px; color: #64748b; margin: -4px 0 10px; }
        .rel-ops { max-height: 58vh; overflow-y: auto; margin-right: -6px; padding-right: 6px; }
        .rel-ops .rel-op { padding: 8px 10px; margin-bottom: 6px; }
        .rel-todas { font-size: 11.5px; color: #94a3b8; margin: 4px 0 2px; }
        .rel-todas button { background: none; border: 0; padding: 0; color: #1a56db; font-size: 11.5px; cursor: pointer; }
        .rel-op input { width: 17px; height: 17px; margin-top: 1px; accent-color: #1a56db; flex-shrink: 0; }
        .rel-op b { display: block; font-size: 13px; color: #0f172a; margin-bottom: 1px; }
        .rel-perg-bts { margin-top: 14px; }
        .rel-perg-caixa p { font-size: 12.5px; color: #475569; margin: 0 0 16px; line-height: 1.45; }
        .rel-perg-bts { display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
        .rel-perg-bts button { font: inherit; font-size: 13px; font-weight: 600; border-radius: 8px; padding: 8px 14px; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #334155; }
        .rel-perg-bts .sim { background: #1a56db; border-color: #1a56db; color: #fff; }
        .rel-perg-x { position: absolute; top: 10px; right: 12px; border: 0; background: none; font-size: 22px; line-height: 1; color: #94a3b8; cursor: pointer; }
        @media print { .rel-perg { display: none !important; } }
        .meta { display: inline-block; background: #f1f5f9; border-radius: 3px; padding: 1px 7px; margin: 2px 4px 0 0; font-size: 9.5px; }
        .prod { display: block; white-space: nowrap; }

        .tl { margin: 0; padding: 0; list-style: none; border-left: 2px solid #e2e8f0; }
        .tl li { position: relative; padding: 2px 0 6px 14px; font-size: 10.5px; }
        .tl li::before { content: ""; position: absolute; left: -5px; top: 6px; width: 8px; height: 8px; border-radius: 50%; background: #1a56db; }
        .tl .w { color: #94a3b8; font-size: 9.5px; margin-right: 6px; }

        .assin { display: grid; grid-template-columns: repeat(3, 1fr); gap: 40px; margin-top: 34px; page-break-inside: avoid; }
        .assin div { border-top: 1px solid #1e293b; padding-top: 4px; text-align: center; font-size: 10px; color: #475569; }
        .nota { font-size: 9px; color: #94a3b8; margin-top: 8px; }

        /* ecrã pequeno (não afecta a impressão) */
        @media screen and (max-width: 1023.98px) { .page { overflow-x: auto; } }
        @media screen and (max-width: 767.98px) {
            .toolbar { flex-wrap: wrap; gap: 8px; padding: 10px 14px; }
            .toolbar > div { display: flex; flex-wrap: wrap; gap: 8px; }
            .toolbar > div > span { display: none; }
            .page { margin: 0; padding: 16px 14px; overflow-x: auto; }
            .doc-head { flex-wrap: wrap; gap: 10px; }
            .doc-meta { text-align: left; }
            .ficha, .cards { grid-template-columns: repeat(2, 1fr); }
            .assin { grid-template-columns: 1fr; gap: 34px; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .page { box-shadow: none; margin: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <a href="{{ route('operations.show', $operation) }}">← Voltar à operação</a>
    <div>
        <span style="font-size:11px;opacity:.7;margin-right:12px;">Para guardar em PDF, escolha “Guardar como PDF” no destino da impressão</span>
        <button type="button" onclick="relPerguntar('xlsx')" style="background:#198754;border-color:#198754;font-weight:600;margin-right:8px;">Exportar Excel</button>
        <button type="button" class="primary" onclick="relPerguntar('pdf')">Imprimir / Guardar PDF</button>
    </div>
</div>

{{-- Pergunta antes de gerar: o que incluir no relatório --}}
<div id="relPergunta" class="rel-perg" hidden>
    <div class="rel-perg-caixa" role="dialog" aria-modal="true" aria-labelledby="relPergTit">
        <div id="relPergTit" class="rel-perg-tit">O que quer incluir no relatório?</div>
        <div class="rel-perg-sub">A identificação da operação aparece sempre. Escolha as outras secções:</div>
        <div class="rel-ops">
        @foreach(\App\Http\Controllers\DischargeOperationController::SECOES_RELATORIO as $k => [$tit, $desc])
            <label class="rel-op"><input type="checkbox" class="rel-sec" value="{{ $k }}" @checked($secoes[$k])>
                <span><b>{{ $tit }}</b>{{ $desc }}</span></label>
        @endforeach
        </div>
        <div class="rel-todas"><button type="button" onclick="relTodas(true)">Marcar todas</button> · <button type="button" onclick="relTodas(false)">Desmarcar todas</button></div>
        <div class="rel-perg-bts">
            <button type="button" class="nao" onclick="relFechar()">Cancelar</button>
            <button type="button" class="sim" id="relGerarBt" onclick="relGerar()">Gerar</button>
        </div>
        <button type="button" class="rel-perg-x" aria-label="Fechar" onclick="relFechar()">×</button>
    </div>
</div>
<script>
    var relFormato = 'pdf';
    var relActual = @json($secoes);
    function relPerguntar(f) {
        relFormato = f;
        document.getElementById('relGerarBt').textContent = f === 'xlsx' ? 'Exportar Excel' : 'Imprimir / Guardar PDF';
        document.getElementById('relPergunta').hidden = false;
    }
    function relFechar() { document.getElementById('relPergunta').hidden = true; }
    function relTodas(v) { document.querySelectorAll('.rel-sec').forEach(function (c) { c.checked = v; }); }
    function relGerar() {
        var u = new URL(location.href), igual = true;
        document.querySelectorAll('.rel-sec').forEach(function (c) {
            u.searchParams.set(c.value, c.checked ? '1' : '0');
            if (c.checked !== relActual[c.value]) igual = false;
        });
        relFechar();
        if (relFormato === 'xlsx') { u.searchParams.set('formato', 'xlsx'); u.searchParams.delete('imprimir'); location.href = u; return; }
        if (igual) { window.print(); return; }
        u.searchParams.set('imprimir', '1');
        location.href = u;
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') relFechar(); });
    // Depois de mudar a escolha, imprime logo
    window.addEventListener('load', function () {
        var u = new URL(location.href);
        if (u.searchParams.get('imprimir') === '1') {
            u.searchParams.delete('imprimir'); history.replaceState(null, '', u);
            setTimeout(function () { window.print(); }, 300);
        }
    });
</script>

<div class="page">

    {{-- CABEÇALHO --}}
    <div class="doc-head">
        <div>
            <div class="doc-org">SGO - GRUPO FEM</div>
            <div class="doc-title">Relatório de Descarga — {{ $operation->navio }}
                <span class="estado" style="background:{{ $estado[1] }};">{{ $estado[0] }}</span>
            </div>
            <div class="doc-sub">{{ $operation->empresa }}@if($operation->bl) · BL {{ $operation->bl }}@endif @if($operation->factura) · Factura {{ $operation->factura }}@endif</div>
        </div>
        <div class="doc-meta">
            <div>Ref.: <b>{{ $refDoc }}</b></div>
            <div>Emitido em: <b>{{ $mz(now()) }}</b></div>
            <div>Emitido por: <b>{{ auth()->user()->name }}</b></div>
        </div>
    </div>

    {{-- 1. IDENTIFICAÇÃO (sempre); as outras secções só se escolhidas ao gerar --}}
    @php $ns = 1; @endphp
    <div class="sec">
        <h2><span>1</span>Identificação da operação</h2>
        <div class="ficha">
            <div><div class="l">Navio</div><div class="v">{{ $operation->navio }}</div></div>
            <div><div class="l">Empresa</div><div class="v">{{ $operation->empresa }}</div></div>
            <div><div class="l">BL</div><div class="v">{{ $operation->bl ?: '—' }}</div></div>
            <div><div class="l">Factura</div><div class="v">{{ $operation->factura ?: '—' }}</div></div>
            <div><div class="l">Data de chegada</div><div class="v">{{ $operation->data_chegada?->format('d/m/Y') ?? '—' }}</div></div>
            <div><div class="l">Atrelado normal até</div><div class="v">{{ $operation->limiteAtreladoTexto() }} <span class="mut">(acima: link)</span></div></div>
            <div><div class="l">Início da descarga</div><div class="v">{{ $mz($operation->started_at) }}</div></div>
            <div><div class="l">Primeiro / último camião</div>
                <div class="v">{{ $discharges->first()?->data?->format('d/m') ?? '—' }} → {{ $discharges->last()?->data?->format('d/m/Y') ?? '—' }}</div></div>
            <div><div class="l">Arquivada em</div><div class="v">{{ $mz($operation->archived_at) }}</div></div>
            <div><div class="l">Operação criada em</div><div class="v">{{ $mz($operation->created_at) }}</div></div>
            <div><div class="l">Iniciada por</div><div class="v">{{ $operation->startedBy?->name ?? '—' }}</div></div>
            <div><div class="l">Arquivada por</div><div class="v">{{ $operation->archivedBy?->name ?? '—' }}</div></div>
            <div><div class="l">Total de sacos lançados</div><div class="v">{{ $n($resumo['sacos']) }}</div></div>
            <div style="grid-column: span 2;"><div class="l">Locais previstos</div>
                <div class="v">{{ $operation->locations->map(fn ($l) => $l->nome . ($l->pivot->principal ? ' (principal)' : ''))->implode(', ') ?: '—' }}</div></div>
            <div style="grid-column: span 2;"><div class="l">Transportadoras previstas</div>
                <div class="v">{{ collect($operation->transportadoras ?? [])->reject(fn ($t) => !empty($t['extra']))->pluck('nome')->implode(', ') ?: '—' }}</div></div>
        </div>

        @if(!empty($operation->metadata))
            <div style="margin-top:6px;">
                @foreach($operation->metadata as $k => $v)
                    <span class="meta"><b>{{ $k }}:</b> {{ $v }}</span>
                @endforeach
            </div>
        @endif
        @if($operation->observacoes)
            <div style="margin-top:6px;font-size:10.5px;color:#475569;"><b>Observações:</b> {{ $operation->observacoes }}</div>
        @endif
    </div>

    {{-- 2. RESUMO --}}
    @if($secoes['resumo']) @php $ns++; @endphp
    <div class="sec">
        <h2><span>{{ $ns }}</span>Resumo executivo</h2>
        <div class="cards">
            <div class="card" style="--c:#1a56db;"><div class="l">Esperado</div><div class="v">{{ $n($resumo['esperado_ton'], 1) }} t</div><div class="s">segundo o plano</div></div>
            <div class="card" style="--c:#6f42c1;"><div class="l">Lançado no porto</div><div class="v">{{ $n($resumo['porto_ton'], 1) }} t</div><div class="s">{{ $resumo['lancado_pct'] }}% do plano (estimado)</div></div>
            <div class="card" style="--c:#198754;"><div class="l">Pesado na balança</div><div class="v">{{ $n($resumo['balanca_ton'], 1) }} t</div><div class="s">{{ $resumo['progresso'] }}% do plano (líquido)</div></div>
            <div class="card" style="--c:{{ $resumo['falta_ton'] > 0 ? '#dc3545' : '#198754' }};">
                <div class="l">{{ $resumo['falta_ton'] >= 0 ? 'Em falta' : 'Excesso' }}</div>
                <div class="v">{{ $n(abs($resumo['falta_ton']), 1) }} t</div><div class="s">plano − balança</div></div>
            <div class="card" style="--c:#0aa2c0;"><div class="l">Camiões</div><div class="v">{{ $resumo['camioes'] }}</div>
                <div class="s">{{ $resumo['confirmados'] }} confirmados · {{ $resumo['por_confirmar'] }} por confirmar</div></div>
            <div class="card" style="--c:{{ $resumo['divergencias'] > 0 ? '#fd7e14' : '#198754' }};"><div class="l">Divergências</div>
                <div class="v">{{ $resumo['divergencias'] }}</div>
                <div class="s">{{ $resumo['tempo_medio'] !== null ? 'Tempo médio: ' . $resumo['tempo_medio'] . ' min' : 'Sem tempos registados' }}</div></div>
        </div>

        <div class="bar"><div class="a" style="width:{{ $resumo['lancado_pct'] }}%"></div><div class="b" style="width:{{ $resumo['progresso'] }}%"></div></div>
        <div class="bar-leg">
            <span><i class="dot" style="background:#1a56db;"></i>Pesado na balança {{ $resumo['progresso'] }}%
                &nbsp; <i class="dot" style="background:#cbd5e1;"></i>Lançado no porto {{ $resumo['lancado_pct'] }}%</span>
            <span>Diferença pesado vs. estimado (camiões confirmados):
                <b class="{{ $resumo['dif_peso_kg'] < 0 ? 'neg' : 'pos' }}">{{ $sinal($resumo['dif_peso_kg']) }} kg</b></span>
        </div>
        <div class="facts">
            <span>Por estado: @foreach($resumo['por_estado'] as $e)<b>{{ $e['n'] }}</b> {{ mb_strtolower($e['rotulo']) }}@if(!$loop->last) · @endif @endforeach</span>
            <span>Tablet (4 tempos): <b>{{ $resumo['camioes'] - $resumo['central'] }}</b></span>
            <span>Lançados da central: <b>{{ $resumo['central'] }}</b></span>
            <span>Assinados pelo motorista: <b>{{ $resumo['assinados'] }}</b> de {{ $resumo['camioes'] }}</span>
            <span>Atrasos: <b>{{ $resumo['atraso_just'] }}</b> justificados · <b class="{{ $resumo['atraso_sem'] ? 'neg' : '' }}">{{ $resumo['atraso_sem'] }}</b> sem justificação</span>
            <span>Ciclo médio ①→④: <b>{{ $resumo['ciclo_medio'] !== null ? $resumo['ciclo_medio'] . ' min' : '—' }}</b></span>
            <span>Líquido médio por camião: <b>{{ $resumo['liquido_medio'] !== null ? $n($resumo['liquido_medio']) . ' kg' : '—' }}</b></span>
            <span>Editados depois do registo: <b>{{ $resumo['editados'] }}</b></span>
            @if($operation->conferencia)
            <span>Conferência: <b>{{ $operation->conferencia === 'concluida' ? 'conferida em ' . $operation->conferencia_fim_em?->copy()->setTimezone('Africa/Maputo')->format('d/m/Y H:i') : 'em curso' }}</b> · {!! \App\Support\Icone::visto(11) !!} <b>{{ $discharges->whereNotNull('conferido_em')->count() }}</b> de {{ $discharges->count() }} camiões conferidos</span>
            @endif
        </div>
    </div>
    @endif

    {{-- 3. PLANO VS REALIZADO --}}
    @if($secoes['produtos']) @php $ns++; @endphp
    <div class="sec">
        <h2><span>{{ $ns }}</span>Plano vs. realizado, por produto</h2>
        <table>
            <thead>
                <tr>
                    <th>Produto</th><th class="r">Peso/saco</th>
                    <th class="r">Plano</th><th class="r">No porto</th><th class="r">Confirmado</th>
                    <th class="r">Falta lançar</th><th class="r">Dif. balança vs. porto</th>
                    <th class="r">Plano (t)</th><th class="r">Porto (t)</th><th class="r">Balança (t)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($porProduto as $p)
                @php $it = $p['item']; @endphp
                <tr>
                    <td><b>{{ $it->nome }}</b></td>
                    <td class="r nw">{{ $it->unidade === 'saco' ? $q($it->peso_unitario_kg) . ' kg' : 'granel' }}</td>
                    <td class="r">{{ $q($p['plano']) }} {{ $it->unidade_label }}</td>
                    <td class="r">{{ $q($p['registado']) }}</td>
                    <td class="r">{{ $q($p['confirmado']) }}</td>
                    <td class="r {{ $p['falta'] > 0 ? 'neg' : 'pos' }}">{{ $q($p['falta']) }}</td>
                    <td class="r {{ abs($p['dif']) > 0.0005 ? 'neg' : 'mut' }}">{{ abs($p['dif']) > 0.0005 ? $sinal($p['dif'], 3) : '0' }}</td>
                    <td class="r">{{ $ton($p['plano_kg']) }}</td>
                    <td class="r">{{ $ton($p['porto_kg']) }}</td>
                    <td class="r">{{ $ton($p['confirmado_kg']) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="7" class="r">Total</td>
                    <td class="r">{{ $ton($porProduto->sum('plano_kg')) }}</td>
                    <td class="r">{{ $ton($porProduto->sum('porto_kg')) }}</td>
                    <td class="r">{{ $ton($porProduto->sum('confirmado_kg')) }}</td>
                </tr>
            </tfoot>
        </table>
        <div class="nota">“Balança (t)” usa a quantidade confirmada × peso por saco; o peso líquido real da pesagem está no resumo e no detalhe dos camiões.</div>
    </div>
    @endif

    {{-- 4. TRANSPORTADORAS --}}
    @if($secoes['transportadoras']) @php $ns++; @endphp
    <div class="sec">
        <h2><span>{{ $ns }}</span>Transportadoras</h2>
        <table>
            <thead>
                <tr>
                    <th>Transportadora</th><th class="c">Camiões</th><th class="c">Confirmados</th><th class="c">Atrelado normal</th><th class="c">Atrelado link</th><th class="r">Sacos</th>
                    <th class="r">Peso estimado (kg)</th><th class="r">Peso líquido (kg)</th>
                    <th class="c">Tempo médio</th><th class="c">Divergências</th>
                </tr>
            </thead>
            <tbody>
                @forelse($porTransp as $t)
                <tr>
                    <td><b>{{ $t['nome'] }}</b>
                        @if($t['extra'])<span class="tag extra">{!! \App\Support\Icone::img('aviso', '#b45309', 9) !!} fora da lista prevista</span>@endif</td>
                    <td class="c">{{ $t['camioes'] }}</td>
                    <td class="c">{{ $t['confirmados'] }}</td>
                    <td class="c">{{ $t['normal'] }}</td>
                    <td class="c">{{ $t['link'] }}</td>
                    <td class="r">{{ $n($t['sacos']) }}</td>
                    <td class="r">{{ $n($t['estimado_kg']) }}</td>
                    <td class="r">{{ $n($t['liquido_kg']) }}</td>
                    <td class="c">{{ $t['tempo_medio'] !== null ? $t['tempo_medio'] . ' min' : '—' }}</td>
                    <td class="c {{ $t['divergencias'] ? 'neg' : 'mut' }}">{{ $t['divergencias'] }}</td>
                </tr>
                @empty
                <tr><td colspan="10" class="c mut">Sem camiões registados.</td></tr>
                @endforelse
            </tbody>
            @if($porTransp->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="c">{{ $porTransp->sum('camioes') }}</td>
                    <td class="c">{{ $porTransp->sum('confirmados') }}</td>
                    <td class="c">{{ $porTransp->sum('normal') }}</td>
                    <td class="c">{{ $porTransp->sum('link') }}</td>
                    <td class="r">{{ $n($porTransp->sum('sacos')) }}</td>
                    <td class="r">{{ $n($porTransp->sum('estimado_kg')) }}</td>
                    <td class="r">{{ $n($porTransp->sum('liquido_kg')) }}</td>
                    <td></td>
                    <td class="c">{{ $porTransp->sum('divergencias') }}</td>
                </tr>
            </tfoot>
            @endif
        </table>
        @if($semCamioes->isNotEmpty())
            <div class="nota">Previstas na operação sem camiões: {{ $semCamioes->implode(', ') }}.</div>
        @endif
    </div>
    @endif

    {{-- 5. DETALHE DOS CAMIÕES --}}
    @if($secoes['camioes']) @php $ns++; @endphp
    <div>
        <h2><span>{{ $ns }}</span>Detalhe dos camiões ({{ $discharges->count() }})</h2>
        <table>
            <thead>
                <tr>
                    <th>Nº / Data</th><th>Guia</th><th>Motorista / Matrícula</th><th>Transportadora</th>
                    <th>Saída → Chegada</th><th>Carga (porto → balança)</th>
                    <th class="r">Estimado (kg)</th><th class="r">Bruto</th><th class="r">Tara</th>
                    <th class="r">Líquido (kg)</th><th class="r">Dif. (kg)</th><th class="c">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($discharges as $d)
                @php
                    $dv  = $d->hasDivergence();
                    $dif = $d->status === 'confirmed' && $d->peso_liquido !== null ? (float) $d->peso_liquido - (float) $d->peso_total_estimado : null;
                    $tpExtra = in_array(mb_strtolower($d->transportadora), $extras, true);
                @endphp
                <tr class="{{ $dv ? 'div' : '' }}">
                    <td class="nw">@if($d->conferido_em){!! \App\Support\Icone::visto(13) !!} @endif<b>#{{ $d->id }}</b><br>{{ $d->data->format('d/m/Y') }}</td>
                    <td class="nw"><b>{{ $d->numero_guia }}</b>@if($d->ticket_balanca)<br><span class="mut">Ticket {{ $d->ticket_balanca }}</span>@endif</td>
                    <td>{{ $d->motorista }}<br><span class="mut">{{ $d->matricula }}@if($d->tipo_atrelado) · {{ strtoupper($d->tipo_atrelado) }}@endif</span>
                        @if($d->localTexto())<br><span class="mut">Local: {{ $d->localTexto() }}</span>@endif</td>
                    <td>{{ $d->transportadora }}@if($tpExtra)<br><span class="tag extra">{!! \App\Support\Icone::img('aviso', '#b45309', 9) !!} fora da lista</span>@endif</td>
                    <td class="nw">{{ $d->hora_saida_porto ? substr((string) $d->hora_saida_porto, 0, 5) : '—' }} → {{ $d->hora_chegada_balanca ? substr((string) $d->hora_chegada_balanca, 0, 5) : '—' }}
                        @if($d->tempo_transporte)<br><span class="mut">{{ $d->tempo_transporte }} min</span>@endif
                        @if($d->atrasoJustificado())<br><span class="tag atr">Atraso: {{ $d->atrasoMotivoTexto() }}</span>
                        @elseif($d->atrasoSemJustificacao())<br><span class="tag atr-sem">Atraso sem justificação</span>@endif</td>
                    <td>
                        @foreach($d->items as $l)
                            @php $dif1 = $l->quantidade_confirmada !== null && abs($l->quantidade_confirmada - $l->quantidade) > 0.0005; @endphp
                            <span class="prod">{{ $l->operationItem->nome }}:
                                {{ $q($l->quantidade) }}
                                @if($l->quantidade_confirmada !== null)
                                    → <b class="{{ $dif1 ? 'neg' : 'pos' }}">{{ $q($l->quantidade_confirmada) }}</b>
                                @endif
                            </span>
                        @endforeach
                    </td>
                    <td class="r">{{ $n($d->peso_total_estimado) }}</td>
                    <td class="r">{{ $d->peso_bruto !== null ? $n($d->peso_bruto) : '—' }}</td>
                    <td class="r">{{ $d->tara !== null ? $n($d->tara) : '—' }}</td>
                    <td class="r"><b>{{ $d->peso_liquido !== null ? $n($d->peso_liquido) : '—' }}</b></td>
                    <td class="r {{ $dif === null ? 'mut' : (abs($dif) > 0.5 ? ($dif < 0 ? 'neg' : 'pos') : 'mut') }}">
                        {{ $dif === null ? '—' : $sinal($dif) }}</td>
                    <td class="c">
                        <span class="tag {{ ['confirmed' => 'ok', 'in_transit' => 'tr'][$d->status] ?? 'pe' }}">{{ $kgStatus($d->status) }}</span>
                        @if($dv)<br><span class="tag dv">Divergência</span>@endif
                        @if($d->lancado_central)<br><span class="tag cen">Lançado da central</span>@endif
                        <div class="mut" style="font-size:8.5px;margin-top:2px;">Reg.: {{ $d->registeredBy?->name ?? '—' }}@if($d->confirmedBy)<br>Conf.: {{ $d->confirmedBy->name }}@endif @if($d->edicoes->isNotEmpty())<br>Editado {{ $d->edicoes->count() }}×@endif</div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="12" class="c mut">Sem camiões registados nesta operação.</td></tr>
                @endforelse
            </tbody>
            @if($discharges->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="6" class="r">Totais ({{ $discharges->count() }} camiões)</td>
                    <td class="r">{{ $n($discharges->sum('peso_total_estimado')) }}</td>
                    <td class="r">{{ $n($discharges->sum('peso_bruto')) }}</td>
                    <td class="r">{{ $n($discharges->sum('tara')) }}</td>
                    <td class="r">{{ $n($discharges->sum('peso_liquido')) }}</td>
                    <td class="r">{{ $sinal($resumo['dif_peso_kg']) }}</td>
                    <td></td>
                </tr>
            </tfoot>
            @endif
        </table>
        <div class="nota">“Dif. (kg)” = peso líquido da balança − peso estimado no porto, só nos camiões confirmados. Linhas a amarelo têm divergência entre o registado no porto e a balança.</div>
    </div>
    @endif

    {{-- 6. OS 4 TEMPOS (só se pedido ao gerar o relatório) --}}
    @if($comTempos) @php $ns++; @endphp
    @php $mins = fn ($a, $b) => $a && $b ? (int) $a->diffInMinutes($b) : null; $hm = fn ($t) => $t ? $t->copy()->timezone('Africa/Maputo')->format('d/m H:i') : '—'; @endphp
    <div>
        <h2><span>{{ $ns }}</span>Os 4 tempos de cada camião</h2>
        <table>
            <thead>
                <tr>
                    <th>Camião</th><th>Guia</th>
                    <th>① Carregado</th><th>② Saiu do porto</th><th>③ Chegou à balança</th><th>④ Saiu da descarga</th>
                    <th class="c">①→② min</th><th class="c">②→③ min</th><th class="c">③→④ min</th><th class="c">Ciclo ①→④</th>
                </tr>
            </thead>
            <tbody>
            @forelse($discharges as $d)
                <tr>
                    <td class="nw"><b>#{{ $d->id }}</b> · {{ $d->matricula }}@if($d->lancado_central && $d->carregado_em)<br><span class="tag cen">Lançado da central</span>@endif</td>
                    <td class="nw">{{ $d->numero_guia }}</td>
                    @if($d->lancado_central && ! $d->carregado_em)
                        <td colspan="8" class="cen-sem">Lançado directamente da central: não passou pelos 4 tempos.</td>
                    @else
                        @foreach(\App\Models\Discharge::ETAPAS as $e)
                            <td class="nw">{{ $hm($d->{$e . '_em'}) }}@if($d->{$e . '_por'})<br><span class="mut">{{ $nomesEtapas[$d->{$e . '_por'}] ?? '—' }}</span>@endif</td>
                        @endforeach
                        <td class="c">{{ $mins($d->carregado_em, $d->saiu_porto_em) ?? '—' }}</td>
                        <td class="c">{{ $mins($d->saiu_porto_em, $d->chegou_balanca_em) ?? '—' }}</td>
                        <td class="c">{{ $mins($d->chegou_balanca_em, $d->saiu_descarga_em) ?? '—' }}</td>
                        <td class="c"><b>{{ $d->cicloMinutos() ?? '—' }}</b></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="10" class="c mut">Sem camiões registados.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="nota">Hora do servidor (Maputo) e, por baixo, quem marcou. “—” = ainda não aconteceu.</div>
    </div>
    @endif

    {{-- 7. DIVERGÊNCIAS E OBSERVAÇÕES --}}
    @php
        $comDiv  = $discharges->filter(fn ($d) => $d->hasDivergence());
        $comObs  = $discharges->filter(fn ($d) => filled($d->observacoes));
        $comAtraso = $discharges->filter(fn ($d) => $d->atrasoJustificado() || $d->atrasoSemJustificacao());
    @endphp
    @if($secoes['divergencias']) @php $ns++; @endphp
    <div class="sec">
        <h2><span>{{ $ns }}</span>Divergências, atrasos e observações</h2>
        @if($motivosAtraso->isNotEmpty() || $semJustificar->isNotEmpty())
            <div style="margin-bottom:6px;font-size:10.5px;">
                <b>Atrasos (sinal vermelho):</b> {{ $motivosAtraso->count() }} justificado(s)
                @foreach($motivosAtraso->groupBy('atraso_motivo') as $m => $g)
                    · {{ \App\Models\Discharge::ATRASO_MOTIVOS[$m] ?? $m }}: {{ $g->count() }}
                @endforeach
                @if($semJustificar->isNotEmpty()) · <b class="neg">{{ $semJustificar->count() }} sem justificação</b>@endif
            </div>
        @endif
        @if($comDiv->isEmpty() && $comObs->isEmpty() && $comAtraso->isEmpty())
            <div style="color:#198754;font-weight:600;">{!! \App\Support\Icone::img('check-circle', '#198754', 11) !!} Sem divergências, atrasos nem observações registadas.</div>
        @else
            <table>
                <thead><tr><th>Camião</th><th>Guia</th><th>Motorista</th><th>Divergência por produto (porto → balança)</th><th>Observações</th><th>Atraso (porto → balança)</th><th>Confirmado por</th></tr></thead>
                <tbody>
                @foreach($comDiv->merge($comObs)->merge($comAtraso)->unique('id')->sortBy('id') as $d)
                    <tr>
                        <td class="nw">#{{ $d->id }} · {{ $d->data->format('d/m/Y') }}</td>
                        <td class="nw">{{ $d->numero_guia }}</td>
                        <td>{{ $d->motorista }} <span class="mut">({{ $d->matricula }})</span></td>
                        <td>
                            @forelse($d->items->filter(fn ($l) => $l->quantidade_confirmada !== null && abs($l->quantidade_confirmada - $l->quantidade) > 0.0005) as $l)
                                <span class="prod">{{ $l->operationItem->nome }}: {{ $q($l->quantidade) }} → <b class="neg">{{ $q($l->quantidade_confirmada) }}</b>
                                    ({{ $sinal($l->quantidade_confirmada - $l->quantidade, 3) }})</span>
                            @empty <span class="mut">—</span> @endforelse
                        </td>
                        <td>{{ $d->observacoes ?: '—' }}</td>
                        <td>
                            @if($d->atrasoJustificado())
                                <b class="neg">{{ $d->atrasoMinutos() }} min</b> · {{ $d->atrasoMotivoTexto() }}
                                <br><span class="mut">{{ $d->atrasoJustificadoPor?->name ?? '—' }}@if($d->atraso_justificado_em) · {{ $mz($d->atraso_justificado_em, 'd/m H:i') }}@endif</span>
                            @elseif($d->atrasoSemJustificacao())
                                <b class="neg">{{ $d->atrasoMinutos() }} min</b> · <span class="neg">sem justificação</span>
                            @else
                                <span class="mut">—</span>
                            @endif
                        </td>
                        <td>{{ $d->confirmedBy->name ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @endif

    {{-- 8. HISTÓRICO --}}
    @if($secoes['historico']) @php $ns++; @endphp
    <div class="sec">
        <h2><span>{{ $ns }}</span>Histórico da operação</h2>
        <ul class="tl">
            @foreach($historico as $h)
                <li><span class="w">{{ $mz($h['quando']) }}</span>{{ $h['texto'] }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    {{-- 9. LEGENDA (só se pedida ao gerar o relatório) --}}
    @if($comLegenda) @php $ns++; @endphp
    <div class="sec">
        <h2><span>{{ $ns }}</span>Legenda</h2>
        <div class="leg">
            @foreach(\App\Exports\RelatorioOperacaoXlsx::legendaItens() as [$termo, $sig])
                <div><b>{{ $termo }}:</b> {{ $sig }}</div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- 10. ASSINATURAS --}}
    <div class="assin">
        <div>Elaborado por<br><b>{{ auth()->user()->name }}</b></div>
        <div>Verificado por</div>
        <div>Aprovado por</div>
    </div>
    <div class="nota" style="text-align:center;">SGO - GRUPO FEM · {{ $refDoc }} · {{ $mz(now()) }}</div>

</div>
</body>
</html>