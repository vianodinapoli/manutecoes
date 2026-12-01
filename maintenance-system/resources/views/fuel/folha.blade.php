@php
    use App\Services\MediasCombustivel as M;
    $fez  = $emHoras ? 'Horas' : 'Kms';
    $dia  = \Carbon\Carbon::parse($data);
    $casas = $emHoras ? 1 : 0;
    $rota = fn (array $x = []) => route('fuel.medias.folha', ['grupo' => $grupo] + array_filter($x + ['data' => $data, 'empresa' => $empresa], fn ($v) => $v !== '' && $v !== null));
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .md-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .md-lbl{font-size:.68rem;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6c757d;margin-bottom:4px}
    .folha{width:100%;border-collapse:collapse;background:#fff}
    .folha caption{caption-side:top;text-align:center;color:#111827;font-weight:700;font-size:1.05rem;padding:8px;border:1px solid #adb5bd;border-bottom:0}
    .folha caption small{display:block;font-weight:600;font-size:.85rem}
    .folha th{background:#2e8b47;color:#fff;font-size:.74rem;text-align:center;vertical-align:middle;padding:8px 6px}
    .folha th,.folha td{border:1px solid #adb5bd}
    .folha td{text-align:center;font-size:.86rem;padding:6px;white-space:nowrap}
    .folha td.nota{white-space:normal;font-size:.74rem;text-align:left;min-width:120px}
    .folha tfoot td{font-weight:700;background:#f1f5f9}
    @media (pointer:coarse){.md-page .btn,.md-page .form-control,.md-page .form-select{min-height:42px}}
    @media print{
        @page{size:A4 landscape;margin:10mm}
        .no-print,#sidebar,header,nav{display:none !important}
        body,.md-page{background:#fff !important;padding:0 !important}
        main,.layout-main,.content,#main-content{margin:0 !important;padding:0 !important}
        .folha{page-break-inside:avoid}
        .folha th{-webkit-print-color-adjust:exact;print-color-adjust:exact}
        .table-responsive{overflow:visible !important}
    }
</style>

<div class="container-fluid py-3 px-3 px-md-4 md-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <div>
            <h1 class="h5 fw-bold mb-0"><i class="bi bi-calendar-day me-2 text-success"></i>Folha do dia: {{ $titulo }}</h1>
            <a href="{{ route('fuel.medias', $grupo) }}" style="font-size:.78rem;">← Médias de consumo</a>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-dark btn-sm fw-bold" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimir</button>
            <a href="{{ $rota(['excel' => 1]) }}" class="btn btn-outline-success btn-sm fw-bold"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
        </div>
    </div>

    <form method="GET" action="{{ route('fuel.medias.folha', $grupo) }}" class="md-card p-3 mb-3 no-print">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-5 col-md-4"><label class="md-lbl" for="fl_data">Data</label>
                <div class="input-group input-group-sm">
                    <a class="btn btn-outline-secondary" href="{{ $rota(['data' => $dia->copy()->subDay()->toDateString()]) }}" aria-label="Dia anterior"><i class="bi bi-chevron-left"></i></a>
                    <input type="date" id="fl_data" name="data" class="form-control" value="{{ $data }}">
                    <a class="btn btn-outline-secondary" href="{{ $rota(['data' => $dia->copy()->addDay()->toDateString()]) }}" aria-label="Dia seguinte"><i class="bi bi-chevron-right"></i></a>
                </div></div>
            <div class="col-12 col-sm-4 col-md-4"><label class="md-lbl" for="fl_emp">Empresa</label>
                <select id="fl_emp" name="empresa" class="form-select form-select-sm"><option value="">Todas</option>
                    @foreach($nomes as $n)<option value="{{ $n }}" @selected(\App\Services\DividasCombustivel::chave($n) === \App\Services\DividasCombustivel::chave($empresa))>{{ $n }}</option>@endforeach
                </select></div>
            <div class="col-12 col-sm-3 col-md-2"><button class="btn btn-primary btn-sm w-100">Ver</button></div>
        </div>
    </form>

    @forelse($empresas as $e)
    <div class="table-responsive mb-4">
        <table class="folha">
            <caption>{{ $e['nome'] }}<small>Data {{ $dia->format('d/m/Y') }}</small></caption>
            <thead><tr><th>Matrícula</th><th>DESTINO</th><th>{{ $fez }} anterior</th><th>{{ $fez }} actual</th><th>{{ $fez }} {{ $emHoras ? 'feitas' : 'feitos' }}</th><th>Qtd. abastecida</th><th>Média {{ $emHoras ? 'Ltrs/h' : 'Ltrs/100' }}</th><th>{{ $emHoras ? 'OPERADOR' : 'MOTORISTA' }}</th><th>Proprietário</th><th>Nota</th></tr></thead>
            <tbody>
            @foreach($e['linhas'] as $l)
            <tr>
                <td class="fw-bold">{{ $l['equipamento']->matricula }}</td><td>{{ $l['destino'] ?? '—' }}</td>
                <td>{{ M::num($l['anterior'], $casas) }}</td><td>{{ M::num($l['actual'], $casas) }}</td><td>{{ M::num($l['feito'], $casas) }}</td>
                <td>{{ M::num($l['abastecido']) }}</td><td class="fw-bold">{{ M::med($l['media']) }}</td>
                <td>{{ $l['motorista'] ?? '—' }}</td><td>{{ $l['equipamento']->proprietario ?? '—' }}</td><td class="nota {{ $l['media'] === null ? 'text-danger' : 'text-muted' }}">{{ $l['nota'] }}</td>
            </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="4">TOTAL · {{ $e['linhas']->count() }}</td><td>{{ M::num($e['feito'], $casas) }}</td><td>{{ M::num($e['abastecido']) }}</td><td>{{ M::med($e['media']) }}</td><td colspan="3"></td></tr></tfoot>
        </table>
    </div>
    @empty
    <div class="md-card p-5 text-center text-muted">Sem abastecimentos de {{ mb_strtolower($titulo) }} em {{ $dia->format('d/m/Y') }}.</div>
    @endforelse
</div>
</x-app-layout>
