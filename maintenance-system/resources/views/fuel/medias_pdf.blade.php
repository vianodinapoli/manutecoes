@php
    use App\Services\MediasCombustivel as M;
    $un  = M::unidade($emHoras);
    $dia = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '—';
    $n   = $porEmpresa->sum(fn ($e) => $e['linhas']->count());
    $periodo = $f['de'] || $f['ate'] ? $dia($f['de']) . ' a ' . $dia($f['ate']) : 'Todo o período';
@endphp
<!doctype html>
<html lang="pt">
<head>
<meta charset="utf-8">
<title>Médias de consumo: {{ $titulo }}</title>
<style>
    @page { margin: 14mm 11mm 14mm; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 8px; color: #1e293b; }
    h1 { font-size: 14px; margin: 0; }
    h2 { font-size: 11px; margin: 14px 0 6px; }
    .sub { color: #64748b; margin: 2px 0 10px; }
    .emp { background: #1e293b; color: #fff; padding: 4px 6px; font-weight: bold; font-size: 9px; margin-top: 10px; }
    .emp span { float: right; font-weight: normal; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #f1f5f9; text-align: left; padding: 3px 4px; font-size: 7px; text-transform: uppercase; color: #475569; border-bottom: 1px solid #cbd5e1; }
    td { padding: 3px 4px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .r { text-align: right; }
    .b { font-weight: bold; }
    .tot td { background: #f8fafc; font-weight: bold; border-top: 1px solid #1e293b; }
    .alerta { color: #b91c1c; font-weight: bold; }
    .ok { color: #15803d; }
    .sem { color: #94a3b8; }

    /* Cartão de cada camião: cabem vários por folha */
    .card { border: 1px solid #cbd5e1; margin-bottom: 7px; page-break-inside: avoid; }
    .card-cab { background: #f1f5f9; padding: 4px 7px; border-bottom: 1px solid #cbd5e1; }
    .card-cab .mat { font-size: 11px; font-weight: bold; }
    .card-cab .dir { float: right; color: #64748b; padding-top: 2px; }
    .card td { border: 0; }
    .c-foto { width: 64px; padding: 6px 0 6px 7px; }
    .foto { width: 60px; height: 72px; border: 1px solid #cbd5e1; }
    .sem-foto { width: 60px; height: 72px; background: #ecfdf5; color: #15803d; font-size: 20px; font-weight: bold; text-align: center; line-height: 72px; }
    .c-dados { width: 190px; padding: 6px 8px; }
    .nome { font-size: 10px; font-weight: bold; margin-bottom: 3px; }
    .dl td { padding: 1px 0; font-size: 7.5px; }
    .dl .k { color: #64748b; font-size: 6.5px; text-transform: uppercase; width: 48%; }
    .c-graf { padding: 5px 7px 4px 0; }
    .stats td { padding: 0 6px 3px 0; }
    .stats .k { color: #64748b; font-size: 6.5px; text-transform: uppercase; }
    .stats .v { font-size: 12px; font-weight: bold; }
    .stats small { font-size: 6.5px; color: #64748b; font-weight: normal; }
    .notas { border-top: 1px dotted #cbd5e1; padding: 4px 7px; min-height: 14px; }
    .notas .k { color: #64748b; font-size: 6.5px; text-transform: uppercase; }
    .rod { position: fixed; bottom: -9mm; left: 0; right: 0; color: #94a3b8; font-size: 6.5px; }
</style>
</head>
<body>
    <h1>Médias de consumo: {{ $titulo }} selecionados</h1>
    <div class="sub">
        {{ $periodo }} · {{ $n }} {{ $n === 1 ? ['Camiões' => 'camião', 'Viaturas' => 'viatura', 'Máquinas' => 'máquina'][$titulo] : mb_strtolower($titulo) }}
        · Média geral&nbsp;<b>{{ M::med($total) }} {{ $un }}</b>
    </div>

    @foreach($porEmpresa as $e)
    <div class="emp">{{ $e['nome'] }} <span>{{ $e['linhas']->count() }} · média {{ M::med($e['media']) }} {{ $un }}</span></div>
    <table>
        <thead><tr>
            <th>Matrícula</th><th>Proprietário</th><th>{{ $emHoras ? 'Operadores' : 'Motoristas' }}</th>
            <th class="r">Abast.</th><th class="r">Litros</th><th class="r">{{ $emHoras ? 'Horas' : 'Km' }}</th>
            <th class="r">Média</th><th class="r">Último</th><th>Estado</th>
        </tr></thead>
        <tbody>
        @foreach($e['linhas'] as $r)
            <tr>
                <td class="b">{{ $r['equipamento']->matricula }}</td>
                <td>{{ $r['equipamento']->proprietario ?? '—' }}</td>
                <td>{{ implode(', ', $r['motoristas']) ?: '—' }}</td>
                <td class="r">{{ $r['abastecimentos'] }}</td>
                <td class="r">{{ M::num($r['abastecido'], 0) }}</td>
                <td class="r">{{ M::num($r['feito'], $emHoras ? 1 : 0) }}</td>
                <td class="r b">{{ M::med($r['media']) }}</td>
                <td class="r">{{ M::med($r['ultima']) }}</td>
                <td class="{{ $r['alerta'] || $r['avisos'] ? 'alerta' : ($r['media'] === null ? 'sem' : 'ok') }}">{{ \App\Exports\MediasSelecionadosXlsx::estado($r) }}</td>
            </tr>
        @endforeach
            <tr class="tot">
                <td colspan="4">Total {{ $e['nome'] }}</td>
                <td class="r">{{ M::num($e['abastecido'], 0) }}</td>
                <td class="r">{{ M::num($e['feito'], $emHoras ? 1 : 0) }}</td>
                <td class="r">{{ M::med($e['media']) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
    @endforeach

    @if(! empty($paginas) && count($paginas))
    <h2>{{ $emHoras ? 'Operadores' : 'Motoristas' }} e média de cada {{ ['Camiões' => 'camião', 'Viaturas' => 'viatura', 'Máquinas' => 'máquina'][$titulo] }}</h2>
    @foreach($paginas as $p)
    @php $l = $p['linha']; $mo = $p['motorista']; @endphp
    <div class="card">
        <div class="card-cab"><span class="dir">{{ $p['empresa'] }}{{ $l['equipamento']->proprietario ? ' · ' . $l['equipamento']->proprietario : '' }}</span>
            <span class="mat">{{ $l['equipamento']->matricula }}</span></div>
        <table><tr>
            <td class="c-foto">
                @if($p['foto'])<img src="{{ $p['foto'] }}" class="foto" alt="">
                @else<div class="sem-foto">{{ \App\Models\Motorista::iniciaisDe($p['nome']) }}</div>@endif
            </td>
            <td class="c-dados">
                <div class="nome">{{ $p['nome'] ?? 'Sem motorista' }}</div>
                @if($mo)
                <table class="dl">
                    <tr><td class="k">Passaporte</td><td class="b">{{ $mo->passaporte_numero ?? '—' }}</td></tr>
                    <tr><td class="k">Validade</td><td class="{{ $mo->passaporteExpirado() ? 'alerta' : '' }}">{{ $mo->passaporte_validade?->format('d/m/Y') ?? '—' }}{{ $mo->passaporteExpirado() ? ' · expirado' : '' }}</td></tr>
                    <tr><td class="k">Carta de condução</td><td class="b">{{ $mo->carta_conducao ?? '—' }}</td></tr>
                    <tr><td class="k">Validade da carta</td><td class="{{ $mo->cartaExpirada() ? 'alerta' : '' }}">{{ $mo->carta_validade?->format('d/m/Y') ?? '—' }}{{ $mo->cartaExpirada() ? ' · expirada' : '' }}</td></tr>
                    <tr><td class="k">Telefone</td><td>{{ $mo->telefone ?? '—' }}</td></tr>
                    <tr><td class="k">Nacionalidade</td><td>{{ $mo->nacionalidade ?? '—' }}</td></tr>
                </table>
                @else
                <div class="sem">{{ $p['nome'] ? 'Motorista ainda não registado.' : 'Os abastecimentos não têm o nome do motorista.' }}</div>
                @endif
                @if(count($l['motoristas']) > 1)<div class="sem" style="margin-top:3px;">Também: {{ implode(', ', array_slice(array_values(array_filter($l['motoristas'], fn ($x) => $x !== $p['nome'])), 0, 3)) }}</div>@endif
            </td>
            <td class="c-graf">
                <table class="stats"><tr>
                    <td><div class="k">{{ $emHoras ? 'Equipamento' : 'Camião' }}</div><div class="v" style="color:#2563eb;">{{ M::med($l['media']) }} <small>{{ $un }}</small></div></td>
                    @if(! $emHoras && $mo)<td><div class="k">Motorista</div><div class="v" style="color:#16a34a;">{{ M::med($p['mediaDele']) }}</div></td>@endif
                    <td><div class="k">Frota</div><div class="v">{{ M::med($p['frota']) }}</div></td>
                    <td><div class="k">Diferença</div><div class="v {{ $p['acima'] === null ? 'sem' : ($p['acima'] > 10 ? 'alerta' : ($p['acima'] < -5 ? 'ok' : '')) }}">{{ $p['acima'] === null ? '—' : ($p['acima'] > 0 ? '+' : '') . $p['acima'] . '%' }}</div></td>
                    <td><div class="k">Abast. · Litros</div><div class="v" style="font-size:10px;">{{ $l['abastecimentos'] }} · {{ M::num($l['abastecido'], 0) }}</div></td>
                </tr></table>
                @if($p['grafico'])<img src="{{ $p['grafico'] }}" style="width:100%;" alt="">
                @else<div class="sem" style="padding:22px 0;text-align:center;">Sem médias no período: faltam leituras de {{ $emHoras ? 'horas' : 'km' }}.</div>@endif
            </td>
        </tr></table>
        <div class="notas"><span class="k">Notas&nbsp;</span>{{ $mo?->notas }}</div>
    </div>
    @endforeach
    @endif

    <div class="rod">Média = litros ÷ {{ $emHoras ? 'horas trabalhadas' : 'km percorridos × 100' }} ({{ $un }}). Gerado em {{ now('Africa/Maputo')->format('d/m/Y H:i') }}.</div>
</body>
</html>
