@php
    use App\Services\MediasCombustivel as M;
    $un  = M::unidade($emHoras);
    $dia = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '—';
@endphp
<!doctype html>
<html lang="pt">
<head>
<meta charset="utf-8">
<title>Médias de consumo: {{ $titulo }}</title>
<style>
    @page { margin: 18mm 12mm 16mm; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #1e293b; }
    h1 { font-size: 15px; margin: 0; }
    .sub { color: #64748b; margin: 2px 0 12px; }
    .emp { background: #1e293b; color: #fff; padding: 5px 8px; font-weight: bold; font-size: 10px; margin-top: 12px; }
    .emp span { float: right; font-weight: normal; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #f1f5f9; text-align: left; padding: 4px 6px; font-size: 8px; text-transform: uppercase; color: #475569; border-bottom: 1px solid #cbd5e1; }
    td { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .r { text-align: right; }
    .b { font-weight: bold; }
    .tot td { background: #f8fafc; font-weight: bold; border-top: 1px solid #1e293b; }
    .alerta { color: #b91c1c; font-weight: bold; }
    .ok { color: #15803d; }
    .sem { color: #94a3b8; }
    .pg { page-break-before: always; }
    .cab { border-bottom: 1.5px solid #1e293b; padding-bottom: 5px; margin-bottom: 10px; }
    .cab .mat { font-size: 16px; font-weight: bold; }
    .cab .dir { float: right; color: #64748b; font-size: 9px; padding-top: 4px; }
    .lado { width: 30%; vertical-align: top; padding-right: 12px; border-right: 1px solid #e2e8f0; }
    .meio { vertical-align: top; padding-left: 12px; }
    .foto { width: 110px; height: 130px; border: 1px solid #cbd5e1; }
    .sem-foto { width: 110px; height: 130px; background: #ecfdf5; color: #15803d; font-size: 34px; font-weight: bold; text-align: center; line-height: 130px; }
    .nome { font-size: 13px; font-weight: bold; margin: 8px 0 2px; }
    .dl { width: 100%; margin-top: 6px; }
    .dl td { border: 0; padding: 3px 0; font-size: 9px; }
    .dl .k { color: #64748b; font-size: 7.5px; text-transform: uppercase; width: 42%; }
    .stat { display: inline-block; width: 23%; vertical-align: top; }
    .stat .k { color: #64748b; font-size: 7.5px; text-transform: uppercase; }
    .stat .v { font-size: 17px; font-weight: bold; }
    .stat .v small { font-size: 8px; color: #64748b; font-weight: normal; }
    .notas { border: 1px solid #cbd5e1; padding: 6px 8px; margin-top: 8px; min-height: 60px; }
    .notas .k { color: #64748b; font-size: 7.5px; text-transform: uppercase; margin-bottom: 3px; }
    .linha-notas { border-bottom: 1px dotted #cbd5e1; height: 16px; }
    .rod { position: fixed; bottom: -10mm; left: 0; right: 0; color: #94a3b8; font-size: 7.5px; }
</style>
</head>
<body>
    <h1>Médias de consumo: {{ $titulo }} selecionados</h1>
    <div class="sub">
        {{ $f['de'] || $f['ate'] ? $dia($f['de']) . ' a ' . $dia($f['ate']) : 'Todo o período' }}
        @php $n = $porEmpresa->sum(fn ($e) => $e['linhas']->count()); @endphp
        · {{ $n }} {{ $n === 1 ? ['Camiões' => 'camião', 'Viaturas' => 'viatura', 'Máquinas' => 'máquina'][$titulo] : mb_strtolower($titulo) }}
        · Média geral <b>{{ M::med($total) }} {{ $un }}</b>
    </div>

    @foreach($porEmpresa as $e)
    <div class="emp">{{ $e['nome'] }} <span>{{ $e['linhas']->count() }} · média {{ M::med($e['media']) }} {{ $un }}</span></div>
    <table>
        <thead><tr>
            <th>Matrícula / ID</th><th>Proprietário</th><th>{{ $emHoras ? 'Operadores' : 'Motoristas' }}</th>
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

    @foreach($paginas ?? [] as $p)
    @php $l = $p['linha']; $mo = $p['motorista']; @endphp
    <div class="pg">
        <div class="cab"><span class="dir">{{ $p['empresa'] }} · {{ $f['de'] || $f['ate'] ? $dia($f['de']) . ' a ' . $dia($f['ate']) : 'Todo o período' }}</span>
            <span class="mat">{{ $l['equipamento']->matricula }}</span> <span style="color:#64748b;">{{ $l['equipamento']->proprietario }}</span></div>
        <table><tr>
            <td class="lado">
                @if($p['foto'])<img src="{{ $p['foto'] }}" class="foto" alt="">
                @else<div class="sem-foto">{{ \App\Models\Motorista::iniciaisDe($p['nome']) }}</div>@endif
                <div class="nome">{{ $p['nome'] ?? 'Sem motorista' }}</div>
                @if($mo)
                <table class="dl">
                    <tr><td class="k">Passaporte</td><td class="b">{{ $mo->passaporte_numero ?? '—' }}</td></tr>
                    <tr><td class="k">Validade</td><td class="{{ $mo->passaporteExpirado() ? 'alerta' : '' }}">{{ $mo->passaporte_validade?->format('d/m/Y') ?? '—' }}{{ $mo->passaporteExpirado() ? ' · expirado' : '' }}</td></tr>
                    <tr><td class="k">Carta de condução</td><td class="b">{{ $mo->carta_conducao ?? '—' }}</td></tr>
                    <tr><td class="k">Validade da carta</td><td class="{{ $mo->cartaExpirada() ? 'alerta' : '' }}">{{ $mo->carta_validade?->format('d/m/Y') ?? '—' }}{{ $mo->cartaExpirada() ? ' · expirada' : '' }}</td></tr>
                    <tr><td class="k">Nacionalidade</td><td>{{ $mo->nacionalidade ?? '—' }}</td></tr>
                    <tr><td class="k">Telefone</td><td>{{ $mo->telefone ?? '—' }}</td></tr>
                    <tr><td class="k">Empresa</td><td>{{ $mo->empresa ?? '—' }}</td></tr>
                </table>
                @else
                <div class="sem" style="margin-top:6px;">{{ $p['nome'] ? 'Motorista ainda não registado.' : 'Os abastecimentos não têm o nome do motorista.' }}</div>
                @endif
                @if(count($l['motoristas']) > 1)<div class="sem" style="margin-top:8px;">Também conduziram: {{ implode(', ', array_slice(array_values(array_filter($l['motoristas'], fn ($n) => $n !== $p['nome'])), 0, 4)) }}</div>@endif
            </td>
            <td class="meio">
                <div style="margin-bottom:6px;">
                    <div class="stat"><div class="k">Média do {{ $emHoras ? 'equipamento' : 'camião' }}</div><div class="v" style="color:#2563eb;">{{ M::med($l['media']) }} <small>{{ $un }}</small></div></div>
                    @if(! $emHoras && $mo)<div class="stat"><div class="k">Média do motorista</div><div class="v" style="color:#16a34a;">{{ M::med($p['mediaDele']) }} <small>{{ $un }}</small></div></div>@endif
                    <div class="stat"><div class="k">Média da frota</div><div class="v">{{ M::med($p['frota']) }} <small>{{ $un }}</small></div></div>
                    <div class="stat"><div class="k">Diferença</div><div class="v {{ $p['acima'] === null ? 'sem' : ($p['acima'] > 10 ? 'alerta' : ($p['acima'] < -5 ? 'ok' : '')) }}">{{ $p['acima'] === null ? '—' : ($p['acima'] > 0 ? '+' : '') . $p['acima'] . '%' }}</div></div>
                </div>
                @if($p['grafico'])<img src="{{ $p['grafico'] }}" style="width:100%;" alt="">
                @else<div class="sem" style="padding:40px 0;text-align:center;">Sem médias no período: faltam leituras de {{ $emHoras ? 'horas' : 'km' }}.</div>@endif
                @if($p['ultimos']->isNotEmpty())
                <table style="margin-top:6px;">
                    <thead><tr><th>Data</th><th>Motorista</th><th>Destino</th><th class="r">{{ $emHoras ? 'Horas' : 'Km' }}</th><th class="r">Litros</th><th class="r">Média</th></tr></thead>
                    <tbody>@foreach($p['ultimos'] as $i)<tr><td>{{ $dia($i['data']) }}</td><td>{{ $i['motorista'] ?: '—' }}</td><td>{{ $i['destino'] ?: '—' }}</td><td class="r">{{ M::num($i['feito'], $emHoras ? 1 : 0) }}</td><td class="r">{{ M::num($i['litros'], 0) }}</td><td class="r b">{{ M::med($i['media']) }}</td></tr>@endforeach</tbody>
                </table>
                @endif
                <div class="notas">
                    <div class="k">Notas</div>
                    @if($mo?->notas)<div style="white-space:pre-line;margin-bottom:4px;">{{ $mo->notas }}</div>@endif
                    <div class="linha-notas"></div><div class="linha-notas"></div>
                </div>
            </td>
        </tr></table>
    </div>
    @endforeach

    <div class="rod">Média = litros ÷ {{ $emHoras ? 'horas trabalhadas' : 'km percorridos × 100' }} ({{ $un }}). Gerado em {{ now('Africa/Maputo')->format('d/m/Y H:i') }}.</div>
</body>
</html>
