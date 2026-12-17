<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cargas por transportadora — {{ $operation->navio }}</title>

    @php
        $n     = fn ($v, $d = 0) => number_format((float) $v, $d, ',', '.');
        $q     = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        $mz    = fn ($t, $f = 'd/m/Y H:i') => $t ? \Illuminate\Support\Carbon::parse($t)->timezone('Africa/Maputo')->format($f) : '—';
        $refDoc = 'CARGAS-' . str_pad($operation->id, 4, '0', STR_PAD_LEFT) . '/' . now('Africa/Maputo')->format('Y');
        $maxCargas = max(1, (int) $porTransp->max('cargas'));
        $stLbl = \App\Models\Discharge::$statusLabels;
        $extras = $operation->transportadorasExtra();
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

        .toolbar { position: sticky; top: 0; z-index: 10; background: #0e1015; color: #fff; padding: 10px 24px;
                   display: flex; justify-content: space-between; align-items: center; }
        .toolbar a, .toolbar button { font: inherit; font-size: 12px; color: #fff; text-decoration: none; cursor: pointer;
                   background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.2); border-radius: 6px; padding: 6px 14px; }
        .toolbar button.primary { background: #c60a1a; border-color: #c60a1a; font-weight: 600; }

        .page { background: #fff; max-width: 1180px; margin: 18px auto; padding: 26px 30px; box-shadow: 0 2px 14px rgba(0,0,0,.08); }

        .doc-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #c60a1a; padding-bottom: 12px; margin-bottom: 14px; }
        .doc-org { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: #64748b; }
        .doc-title { font-size: 20px; font-weight: 800; margin: 2px 0 0; letter-spacing: -.3px; }
        .doc-sub { font-size: 12px; color: #475569; margin-top: 2px; }
        .doc-meta { text-align: right; font-size: 10px; color: #64748b; line-height: 1.6; }
        .doc-meta b { color: #1e293b; }

        h2 { font-size: 11px; letter-spacing: 1.2px; text-transform: uppercase; color: #fff; background: #1e293b;
             padding: 5px 10px; margin: 18px 0 8px; border-radius: 3px; page-break-after: avoid; }
        h2 span { color: #fca5a5; margin-right: 6px; }
        .sec { page-break-inside: avoid; }

        .crit { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .crit .chip { background: #e7f1ff; color: #0d6efd; border: 1px solid #b6d0ff; border-radius: 20px; padding: 2px 10px; font-size: 10px; font-weight: 600; }
        .crit .chip.none { background: #f1f5f9; color: #64748b; border-color: #e2e8f0; }
        .regra { margin-top: 8px; font-size: 10.5px; color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 6px 10px; }

        .cards { display: grid; grid-template-columns: repeat(6, 1fr); gap: 8px; }
        .card { border: 1px solid #e2e8f0; border-left: 4px solid var(--c, #1a56db); border-radius: 4px; padding: 8px 10px; }
        .card .l { font-size: 8.5px; text-transform: uppercase; letter-spacing: .8px; color: #94a3b8; font-weight: 700; }
        .card .v { font-size: 19px; font-weight: 800; line-height: 1.15; margin-top: 2px; }
        .card .s { font-size: 9px; color: #64748b; margin-top: 1px; }

        table { width: 100%; border-collapse: collapse; }
        th { background: #f1f5f9; color: #475569; font-size: 8.5px; text-transform: uppercase; letter-spacing: .6px;
             padding: 5px 6px; border: 1px solid #e2e8f0; text-align: left; }
        td { padding: 5px 6px; border: 1px solid #e2e8f0; font-size: 10.5px; vertical-align: middle; }
        tr { page-break-inside: avoid; }
        thead { display: table-header-group; }
        .r { text-align: right; } .c { text-align: center; } .nw { white-space: nowrap; }
        tfoot td { background: #f8fafc; font-weight: 700; }
        .mut { color: #94a3b8; } .neg { color: #dc3545; font-weight: 700; } .pos { color: #198754; font-weight: 700; }
        .big { font-size: 13px; font-weight: 800; }
        .cn { color: #1a56db; } .cl { color: #dc3545; }

        .stack { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: #eef1f5; min-width: 120px; }
        .stack i { display: block; height: 100%; }
        .stack .sn { background: #1a56db; } .stack .sl { background: #dc3545; } .stack .sd { background: #cbd5e1; }

        .tag { display: inline-block; font-size: 8.5px; font-weight: 700; padding: 1px 7px; border-radius: 20px; }
        .tag.normal { background: #e8f0fe; color: #1a56db; }
        .tag.link   { background: #fde8e8; color: #dc3545; }
        .tag.nd     { background: #f1f5f9; color: #64748b; }
        .tag.extra  { background: #fd7e14; color: #fff; }
        .tag.warn   { background: #fff3cd; color: #856404; }
        tr.inc td { background: #fff7e6; }
        .prod { display: block; white-space: nowrap; }

        .nota { font-size: 9px; color: #94a3b8; margin-top: 8px; }
        .assin { display: grid; grid-template-columns: repeat(3, 1fr); gap: 40px; margin-top: 34px; page-break-inside: avoid; }
        .assin div { border-top: 1px solid #1e293b; padding-top: 4px; text-align: center; font-size: 10px; color: #475569; }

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
        [data-sec][hidden], [data-sec-nota][hidden] { display: none !important; }
    </style>
</head>
<body>

<div class="toolbar">
    <a href="{{ route('operations.show', $operation) }}">← Voltar à operação</a>
    <div>
        <span style="font-size:11px;opacity:.7;margin-right:12px;">Para guardar em PDF, escolha “Guardar como PDF” no destino da impressão</span>
        <button class="primary" onclick="relPerguntar()">Imprimir / Guardar PDF</button>
    </div>
</div>

{{-- Pergunta antes de imprimir: que secções entram (escolha só neste ecrã) --}}
<div id="relPergunta" class="rel-perg" hidden>
    <div class="rel-perg-caixa" role="dialog" aria-modal="true" aria-labelledby="relPergTit">
        <div id="relPergTit" class="rel-perg-tit">O que quer incluir no relatório?</div>
        <div class="rel-perg-sub">Escolha as secções. O cabeçalho e as assinaturas aparecem sempre.</div>
        <div class="rel-ops">
        @foreach([
            'criterios'  => ['Critérios deste relatório', 'Filtros usados e a regra do atrelado.'],
            'resumo'     => ['Resumo', 'Total de cargas, normal/link, sacos e cargas a rever.'],
            'plano'      => ['Plano por produto', 'Plano, lançado e confirmado de cada produto.'],
            'transp'     => ['Por transportadora', 'Cargas, atrelados, sacos e pesos por transportadora.'],
            'motoristas' => ['Viagens por motorista', 'Quantas viagens fez cada motorista e com que camiões.'],
            'camioes'    => ['Viagens por camião', 'Quantas viagens fez cada matrícula e com que motoristas.'],
            'detalhe'    => ['Detalhe das cargas', 'Uma linha por carga.'],
        ] as $k => [$tit, $desc])
            <label class="rel-op"><input type="checkbox" class="rel-sec" value="{{ $k }}" checked>
                <span><b>{{ $tit }}</b>{{ $desc }}</span></label>
        @endforeach
        </div>
        <div class="rel-todas"><button type="button" onclick="relTodas(true)">Marcar todas</button> · <button type="button" onclick="relTodas(false)">Desmarcar todas</button></div>
        <div class="rel-perg-bts">
            <button type="button" class="nao" onclick="relFechar()">Cancelar</button>
            <button type="button" class="sim" onclick="relGerar()">Imprimir / Guardar PDF</button>
        </div>
        <button type="button" class="rel-perg-x" aria-label="Fechar" onclick="relFechar()">×</button>
    </div>
</div>
<script>
    function relPerguntar() { document.getElementById('relPergunta').hidden = false; }
    function relFechar() { document.getElementById('relPergunta').hidden = true; }
    function relTodas(v) { document.querySelectorAll('.rel-sec').forEach(function (c) { c.checked = v; }); }
    function relAplicar() {
        var ver = {};
        document.querySelectorAll('.rel-sec').forEach(function (c) { ver[c.value] = c.checked; });
        var n = 0;
        document.querySelectorAll('[data-sec]').forEach(function (s) {
            var on = ver[s.dataset.sec] !== false;
            s.hidden = !on;
            if (on) { n++; var e = s.querySelector('.sec-n'); if (e) e.textContent = n; }
        });
        document.querySelectorAll('[data-sec-nota]').forEach(function (s) {
            s.hidden = !s.dataset.secNota.split(' ').some(function (k) { return ver[k] !== false; });
        });
    }
    function relGerar() { relAplicar(); relFechar(); setTimeout(function () { window.print(); }, 100); }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') relFechar(); });
</script>

<div class="page">

    {{-- CABEÇALHO --}}
    <div class="doc-head">
        <div>
            <div class="doc-org">SGO - GRUPO FEM</div>
            <div class="doc-title">Cargas por transportadora e tipo de atrelado</div>
            <div class="doc-sub">Navio {{ $operation->navio }} · {{ $operation->empresa }}@if($operation->bl) · BL {{ $operation->bl }}@endif</div>
        </div>
        <div class="doc-meta">
            <div>Ref.: <b>{{ $refDoc }}</b></div>
            <div>Emitido em: <b>{{ $mz(now()) }}</b></div>
            <div>Emitido por: <b>{{ auth()->user()->name }}</b></div>
        </div>
    </div>

    {{-- 1. CRITÉRIOS --}}
    <div data-sec="criterios" class="sec">
        <h2><span class="sec-n">1</span>Critérios deste relatório</h2>
        <div class="crit">
            @forelse($criterios as $c)
                <span class="chip">{{ $c }}</span>
            @empty
                <span class="chip none">Sem filtros: todas as cargas da operação</span>
            @endforelse
        </div>
        <div class="regra">
            <b>Regra do atrelado (definido no porto):</b>
            <b class="cn">Normal</b> = até {{ $limite }} &nbsp;·&nbsp;
            <b class="cl">Link</b> = mais de {{ $limite }} (peso estimado: sacos × kg do plano).
            Se o tipo escolhido não bate certo com o peso, a carga aparece assinalada a amarelo.
        </div>
    </div>

    {{-- 2. RESUMO --}}
    <div data-sec="resumo" class="sec">
        <h2><span class="sec-n">2</span>Resumo</h2>
        <div class="cards">
            <div class="card" style="--c:#1e293b;"><div class="l">Total de cargas</div><div class="v">{{ $resumo['cargas'] }}</div><div class="s">{{ $resumo['transportadoras'] }} transportadora(s)</div></div>
            <div class="card" style="--c:#1a56db;"><div class="l">Atrelado normal</div><div class="v cn">{{ $resumo['normal'] }}</div><div class="s">até {{ $limite }}</div></div>
            <div class="card" style="--c:#dc3545;"><div class="l">Atrelado link</div><div class="v cl">{{ $resumo['link'] }}</div><div class="s">mais de {{ $limite }}</div></div>
            <div class="card" style="--c:#94a3b8;"><div class="l">Tipo não definido</div><div class="v">{{ $resumo['nd'] }}</div><div class="s">registos sem tipo</div></div>
            <div class="card" style="--c:#6f42c1;"><div class="l">Total de sacos</div><div class="v">{{ $n($resumo['sacos']) }}</div><div class="s">{{ $n($resumo['estimado_kg'] / 1000, 1) }} t estimadas</div></div>
            <div class="card" style="--c:{{ $resumo['inconsistentes'] ? '#fd7e14' : '#198754' }};"><div class="l">Tipo vs. peso</div>
                <div class="v">{{ $resumo['inconsistentes'] }}</div><div class="s">{{ $resumo['inconsistentes'] ? 'cargas a rever' : 'tudo coerente' }}</div></div>
        </div>
    </div>

    {{-- 3. PLANO POR PRODUTO (igual à página da operação) --}}
    @php
        $tonDe = fn ($pi, $qtd) => $pi->unidade === 'saco'
            ? ((float) $qtd * (float) $pi->peso_unitario_kg) / 1000
            : (float) $qtd;
        $esperadoPlano = $planItems->sum(fn ($pi) => $tonDe($pi, $pi->quantidade));
        $esperado = $esperadoPlano > 0 ? round($esperadoPlano, 3) : (float) $operation->quantidade_esperada;
        $recebido = round($planItems->sum(fn ($pi) => $tonDe($pi, $pi->registado ?? 0)), 3);
        $faltaT   = round($esperado - $recebido, 3);
        $pctOp    = $esperado > 0 ? round($recebido / $esperado * 100, 1) : 0;
    @endphp
    <div data-sec="plano" class="sec">
        <h2><span class="sec-n">3</span>Plano por produto</h2>
        <table>
            <thead>
                <tr>
                    <th>Produto</th>
                    <th class="r">Plano</th>
                    <th class="r">No porto</th>
                    <th class="r">Confirmado</th>
                    <th class="r">Falta lançar</th>
                    <th class="c">Lançado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($planItems as $pi)
                @php
                    $reg = (float) ($pi->registado ?? 0);
                    $conf = (float) ($pi->confirmado ?? 0);
                    $sal = round((float) $pi->quantidade - $reg, 3);
                    $pp  = $pi->quantidade > 0 ? round($reg / $pi->quantidade * 100, 1) : 0;
                @endphp
                <tr>
                    <td><b>{{ $pi->nome }}</b>
                        <span class="mut">@if($pi->unidade === 'saco') sacos de {{ $q($pi->peso_unitario_kg) }} kg @else a granel @endif</span></td>
                    <td class="r">{{ $q($pi->quantidade) }} {{ $pi->unidade_label }}</td>
                    <td class="r">{{ $q($reg) }}</td>
                    <td class="r" style="color:#198754;">{{ $q($conf) }}</td>
                    <td class="r {{ $sal > 0 ? 'neg' : '' }}" style="font-weight:700;{{ $sal > 0 ? '' : 'color:#198754;' }}">{{ $q($sal) }}</td>
                    <td class="c">{{ $n($pp, 1) }}%</td>
                </tr>
                @empty
                <tr><td colspan="6" class="c mut">A operação não tem plano por produto.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="nota">
            <b>{{ $n($recebido, 1) }} t</b> descarregadas (sacos × kg por saco do BL) de {{ $n($esperado, 1) }} t esperadas ({{ $n($pctOp, 1) }}%) ·
            {{ $faltaT > 0 ? 'Faltam ' . $n($faltaT, 1) . ' t' : ($faltaT < 0 ? 'Excesso de ' . $n(abs($faltaT), 1) . ' t' : 'Quantidade completa') }}.
            Toda a operação, sem os filtros. “Confirmado” = quantidade confirmada na balança (camiões confirmados e a pesar).
        </div>
    </div>

    {{-- 3. POR TRANSPORTADORA --}}
    <div data-sec="transp" class="sec">
        <h2><span class="sec-n">4</span>Por transportadora</h2>
        <table>
            <thead>
                <tr>
                    <th>Transportadora</th>
                    <th class="c">Cargas</th>
                    <th class="c">Normal</th>
                    <th class="c">Link</th>
                    <th class="c">Sem tipo</th>
                    <th style="width:140px;">Normal / Link</th>
                    <th class="c">% link</th>
                    <th class="r">Sacos</th>
                    <th class="r">Média sacos/carga</th>
                    <th class="r">Peso estimado (kg)</th>
                    <th class="r">Peso líquido (kg)</th>
                    <th class="c">A rever</th>
                </tr>
            </thead>
            <tbody>
                @forelse($porTransp as $t)
                <tr>
                    <td><b>{{ $t['nome'] }}</b>@if($t['extra']) <span class="tag extra">{!! \App\Support\Icone::img('aviso', '#b45309', 9) !!} fora da lista</span>@endif</td>
                    <td class="c big">{{ $t['cargas'] }}</td>
                    <td class="c big cn">{{ $t['normal'] }}</td>
                    <td class="c big cl">{{ $t['link'] }}</td>
                    <td class="c {{ $t['nd'] ? '' : 'mut' }}">{{ $t['nd'] }}</td>
                    <td>
                        <div class="stack" title="{{ $t['normal'] }} normal · {{ $t['link'] }} link · {{ $t['nd'] }} sem tipo">
                            <i class="sn" style="width:{{ $t['cargas'] ? $t['normal'] / $maxCargas * 100 : 0 }}%"></i>
                            <i class="sl" style="width:{{ $t['cargas'] ? $t['link']   / $maxCargas * 100 : 0 }}%"></i>
                            <i class="sd" style="width:{{ $t['cargas'] ? $t['nd']     / $maxCargas * 100 : 0 }}%"></i>
                        </div>
                    </td>
                    <td class="c">{{ $t['pct_link'] }}%</td>
                    <td class="r">{{ $n($t['sacos']) }}</td>
                    <td class="r">{{ $n($t['media_sacos'], 1) }}</td>
                    <td class="r">{{ $n($t['estimado_kg']) }}</td>
                    <td class="r">{{ $n($t['liquido_kg']) }}</td>
                    <td class="c {{ $t['inconsistentes'] ? 'neg' : 'mut' }}">{{ $t['inconsistentes'] }}</td>
                </tr>
                @empty
                <tr><td colspan="12" class="c mut">Nenhuma carga corresponde aos filtros escolhidos.</td></tr>
                @endforelse
            </tbody>
            @if($porTransp->isNotEmpty())
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="c big">{{ $resumo['cargas'] }}</td>
                    <td class="c big cn">{{ $resumo['normal'] }}</td>
                    <td class="c big cl">{{ $resumo['link'] }}</td>
                    <td class="c">{{ $resumo['nd'] }}</td>
                    <td></td>
                    <td class="c">{{ $resumo['cargas'] ? round($resumo['link'] / $resumo['cargas'] * 100) : 0 }}%</td>
                    <td class="r">{{ $n($resumo['sacos']) }}</td>
                    <td class="r">{{ $resumo['cargas'] ? $n($resumo['sacos'] / $resumo['cargas'], 1) : 0 }}</td>
                    <td class="r">{{ $n($resumo['estimado_kg']) }}</td>
                    <td class="r">{{ $n($resumo['liquido_kg']) }}</td>
                    <td class="c">{{ $resumo['inconsistentes'] }}</td>
                </tr>
            </tfoot>
            @endif
        </table>
        <div class="nota">A barra mostra normal (azul), link (vermelho) e sem tipo (cinza) em relação à transportadora com mais cargas. “Peso líquido” soma só as cargas já confirmadas na balança.</div>
    </div>

    {{-- 5. VIAGENS POR MOTORISTA --}}
    <div data-sec="motoristas" class="sec">
        <h2><span class="sec-n">5</span>Viagens por motorista ({{ $porMotorista->count() }})</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:28px;" class="c">#</th>
                    <th>Motorista</th>
                    <th class="c">Viagens</th>
                    <th style="width:120px;"></th>
                    <th class="c">Normal</th>
                    <th class="c">Link</th>
                    <th>Camiões usados</th>
                    <th>Transportadora</th>
                    <th class="r">Sacos</th>
                    <th class="r">Peso líquido (kg)</th>
                    <th class="nw">1.ª → última</th>
                </tr>
            </thead>
            <tbody>
                @php $maxV = max(1, $porMotorista->max('viagens') ?? 1); @endphp
                @forelse($porMotorista as $v)
                <tr>
                    <td class="c mut">{{ $loop->iteration }}</td>
                    <td class="nw"><b>{{ $v['nome'] }}</b></td>
                    <td class="c big">{{ $v['viagens'] }}</td>
                    <td><div class="stack"><i class="sn" style="width:{{ $v['viagens'] / $maxV * 100 }}%"></i></div></td>
                    <td class="c {{ $v['normal'] ? 'cn' : 'mut' }}">{{ $v['normal'] }}</td>
                    <td class="c {{ $v['link'] ? 'cl' : 'mut' }}">{{ $v['link'] }}</td>
                    <td>{{ implode(', ', $v['camioes']) ?: '—' }}</td>
                    <td>{{ implode(', ', $v['transp']) ?: '—' }}</td>
                    <td class="r">{{ $n($v['sacos']) }}</td>
                    <td class="r">{{ $v['liquido_kg'] ? $n($v['liquido_kg']) : '—' }}</td>
                    <td class="nw">{{ $v['primeira'] ? \Carbon\Carbon::parse($v['primeira'])->format('d/m') : '—' }}@if($v['ultima'] && $v['ultima'] != $v['primeira']) → {{ \Carbon\Carbon::parse($v['ultima'])->format('d/m') }}@endif</td>
                </tr>
                @empty
                <tr><td colspan="11" class="c mut">Nenhuma carga corresponde aos filtros escolhidos.</td></tr>
                @endforelse
            </tbody>
            @if($porMotorista->isNotEmpty())
            <tfoot>
                <tr>
                    <td></td>
                    <td>Total</td>
                    <td class="c big">{{ $resumo['cargas'] }}</td>
                    <td colspan="5"></td>
                    <td class="r">{{ $n($resumo['sacos']) }}</td>
                    <td class="r">{{ $n($resumo['liquido_kg']) }}</td>
                    <td></td>
                </tr>
            </tfoot>
            @endif
        </table>
    </div>

    {{-- 6. VIAGENS POR CAMIÃO --}}
    <div data-sec="camioes" class="sec">
        <h2><span class="sec-n">6</span>Viagens por camião ({{ $porCamiao->count() }})</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:28px;" class="c">#</th>
                    <th>Matrícula</th>
                    <th class="c">Viagens</th>
                    <th style="width:120px;"></th>
                    <th class="c">Normal</th>
                    <th class="c">Link</th>
                    <th>Motoristas</th>
                    <th>Transportadora</th>
                    <th class="r">Sacos</th>
                    <th class="r">Peso líquido (kg)</th>
                    <th class="nw">1.ª → última</th>
                </tr>
            </thead>
            <tbody>
                @php $maxV = max(1, $porCamiao->max('viagens') ?? 1); @endphp
                @forelse($porCamiao as $v)
                <tr>
                    <td class="c mut">{{ $loop->iteration }}</td>
                    <td class="nw"><b>{{ $v['matricula'] }}</b></td>
                    <td class="c big">{{ $v['viagens'] }}</td>
                    <td><div class="stack"><i class="sn" style="width:{{ $v['viagens'] / $maxV * 100 }}%"></i></div></td>
                    <td class="c {{ $v['normal'] ? 'cn' : 'mut' }}">{{ $v['normal'] }}</td>
                    <td class="c {{ $v['link'] ? 'cl' : 'mut' }}">{{ $v['link'] }}</td>
                    <td>{{ implode(', ', $v['motoristas']) ?: '—' }}</td>
                    <td>{{ implode(', ', $v['transp']) ?: '—' }}</td>
                    <td class="r">{{ $n($v['sacos']) }}</td>
                    <td class="r">{{ $v['liquido_kg'] ? $n($v['liquido_kg']) : '—' }}</td>
                    <td class="nw">{{ $v['primeira'] ? \Carbon\Carbon::parse($v['primeira'])->format('d/m') : '—' }}@if($v['ultima'] && $v['ultima'] != $v['primeira']) → {{ \Carbon\Carbon::parse($v['ultima'])->format('d/m') }}@endif</td>
                </tr>
                @empty
                <tr><td colspan="11" class="c mut">Nenhuma carga corresponde aos filtros escolhidos.</td></tr>
                @endforelse
            </tbody>
            @if($porCamiao->isNotEmpty())
            <tfoot>
                <tr>
                    <td></td>
                    <td>Total</td>
                    <td class="c big">{{ $resumo['cargas'] }}</td>
                    <td colspan="5"></td>
                    <td class="r">{{ $n($resumo['sacos']) }}</td>
                    <td class="r">{{ $n($resumo['liquido_kg']) }}</td>
                    <td></td>
                </tr>
            </tfoot>
            @endif
        </table>
    </div>

    <div class="nota" data-sec-nota="motoristas camioes" style="margin-top:-8px;">O mesmo nome ou matrícula escrito de formas diferentes (espaços, hífenes, maiúsculas) conta como um só. “Peso líquido” soma só as cargas já confirmadas na balança.</div>

    {{-- 7. DETALHE --}}
    <div data-sec="detalhe">
        <h2><span class="sec-n">7</span>Detalhe das cargas ({{ $discharges->count() }})</h2>
        <table>
            <thead>
                <tr>
                    <th>Nº / Data</th><th>Guia</th><th>Transportadora</th><th>Motorista</th><th>Matrícula</th>
                    <th class="c">Atrelado</th><th class="r">Sacos</th><th>Produtos</th>
                    <th class="r">Peso est. (kg)</th><th class="r">Líquido (kg)</th><th class="c">Estado</th><th>Alerta</th>
                </tr>
            </thead>
            <tbody>
                @forelse($discharges as $d)
                @php $inc = $d->atreladoInconsistente($operation->limiteAtreladoT()); @endphp
                <tr class="{{ $inc ? 'inc' : '' }}">
                    <td class="nw"><b>#{{ $d->id }}</b> · {{ $d->data->format('d/m/Y') }}</td>
                    <td class="nw"><b>{{ $d->numero_guia }}</b></td>
                    <td>{{ $d->transportadora }}@if(in_array(mb_strtolower($d->transportadora), $extras, true)) <span class="tag extra">{!! \App\Support\Icone::img('aviso', '#b45309', 9) !!}</span>@endif</td>
                    <td>{{ $d->motorista }}</td>
                    <td class="nw">{{ $d->matricula }}</td>
                    <td class="c"><span class="tag {{ $d->tipo_atrelado ?: 'nd' }}">{{ $d->tipo_atrelado ? strtoupper($d->tipo_atrelado) : 'SEM TIPO' }}</span></td>
                    <td class="r"><b>{{ $d->total_sacos }}</b></td>
                    <td>
                        @foreach($d->items as $l)
                            <span class="prod">{{ $l->operationItem->nome }}: {{ $q($l->quantidade) }}</span>
                        @endforeach
                    </td>
                    <td class="r">{{ $n($d->peso_total_estimado) }}</td>
                    <td class="r">{{ $d->peso_liquido !== null ? $n($d->peso_liquido) : '—' }}</td>
                    <td class="c">{{ $stLbl[$d->status] ?? $d->status }}</td>
                    <td>
                        @if($inc)
                            <span class="tag warn">{{ $d->tipo_atrelado === 'normal' ? 'Normal com mais de ' . $limite : 'Link com ' . $limite . ' ou menos' }}</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="12" class="c mut">Sem cargas para os filtros escolhidos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="assin">
        <div>Elaborado por<br><b>{{ auth()->user()->name }}</b></div>
        <div>Verificado por</div>
        <div>Aprovado por</div>
    </div>
    <div class="nota" style="text-align:center;">SGO - GRUPO FEM · {{ $refDoc }} · {{ $mz(now()) }}</div>

</div>
</body>
</html>