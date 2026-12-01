@php
    $tipos = \App\Models\FuelEquipamento::TIPOS;
    $rotulos = ['tipo' => 'Tipo', 'empresa' => 'Empresa', 'proprietario' => 'Proprietário', 'leitura_inicial' => 'Leitura inicial'];
    $ver = fn ($campo, $v) => $v === null || $v === '' ? '—' : ($campo === 'tipo' ? ($tipos[$v] ?? $v) : $v);
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .md-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .md-lbl{font-size:.68rem;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6c757d;margin-bottom:4px}
    .md-tab th{font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;white-space:nowrap}
    .md-tab td{font-size:.84rem;vertical-align:middle}
    .md-rolar{max-height:320px;overflow:auto}
    @media (pointer:coarse){.md-page .btn,.md-page .form-control,.md-page .form-select{min-height:42px}}
</style>
<x-modais-rolar />

<div class="container-fluid py-3 px-3 px-md-4 md-page">
    <h1 class="h5 fw-bold mb-0"><i class="bi bi-people me-2 text-success"></i>Frota e proprietários</h1>
    <div class="text-muted mb-3" style="font-size:.78rem;">De quem é cada camião, viatura e máquina que abastece</div>

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first() }}</div>@endif
    @if($token && ! $previsao)<div class="alert alert-warning py-2" style="font-size:.84rem;">A lista já foi gravada ou expirou. Suba-a de novo.</div>@endif

    @if($previsao)
    @php $nMudar = count($previsao['novos']) + count($previsao['mudam']); @endphp
    <div class="md-card p-3 mb-3" style="border-color:#0d6efd;">
        <div class="fw-bold mb-1">Confirme a lista antes de gravar</div>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="badge bg-success">{{ count($previsao['novos']) }} novos</span>
            <span class="badge bg-primary">{{ count($previsao['mudam']) }} mudam</span>
            <span class="badge bg-secondary">{{ $previsao['iguais'] }} iguais</span>
            <span class="badge {{ $previsao['erros'] ? 'bg-danger' : 'bg-light text-dark border' }}">{{ count($previsao['erros']) }} com erro</span>
        </div>

        @if($previsao['erros'])
        <div class="md-lbl text-danger">Com erro: não vão ser gravadas</div>
        <div class="md-rolar mb-2"><table class="table table-sm md-tab mb-0"><thead><tr><th>Linha</th><th>Matrícula</th><th>Erro</th></tr></thead><tbody>
            @foreach($previsao['erros'] as $x)<tr><td>{{ $x['linha'] }}</td><td>{{ $x['matricula'] ?: '—' }}</td><td class="text-danger">{{ $x['erro'] }}</td></tr>@endforeach
        </tbody></table></div>
        @endif

        @if($previsao['mudam'])
        <div class="md-lbl">Mudam</div>
        <div class="md-rolar mb-2"><table class="table table-sm md-tab mb-0"><tbody>
            @foreach($previsao['mudam'] as $x)<tr><td class="fw-bold text-nowrap">{{ $x['matricula'] }}</td><td>@foreach($x['dados'] as $c => $v)<div>{{ $rotulos[$c] }}: <span class="text-muted text-decoration-line-through">{{ $ver($c, $x['antes'][$c]) }}</span> → <b>{{ $ver($c, $v) }}</b></div>@endforeach</td></tr>@endforeach
        </tbody></table></div>
        @endif

        @if($previsao['novos'])
        <div class="md-lbl">Novos</div>
        <div class="md-rolar mb-2"><table class="table table-sm md-tab mb-0"><thead><tr><th>Matrícula</th><th>Tipo</th><th>Empresa</th><th>Proprietário</th><th>Leitura inicial</th></tr></thead><tbody>
            @foreach($previsao['novos'] as $x)<tr><td class="fw-bold text-nowrap">{{ $x['matricula'] }}</td>@foreach(array_keys($rotulos) as $c)<td>{{ $ver($c, $x['dados'][$c] ?? null) }}</td>@endforeach</tr>@endforeach
        </tbody></table></div>
        @endif

        <form method="POST" action="{{ route('fuel.equipamentos.confirmar') }}" class="d-flex flex-wrap gap-2">
            @csrf <input type="hidden" name="lista" value="{{ $token }}">
            <button class="btn btn-success fw-bold" @disabled($nMudar === 0)><i class="bi bi-check-circle me-1"></i>{{ $nMudar === 0 ? 'Nada para gravar' : "Gravar $nMudar" }}</button>
            <a href="{{ route('fuel.equipamentos') }}" class="btn btn-light">Cancelar</a>
        </form>
    </div>
    @else
    <div class="md-card p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="fw-bold"><i class="bi bi-file-earmark-arrow-up me-1"></i>Subir a lista em Excel</div>
            <a href="{{ route('fuel.equipamentos.modelo') }}" class="btn btn-outline-success btn-sm fw-bold"><i class="bi bi-file-earmark-excel me-1"></i>Descarregar a lista actual</a>
        </div>
        <form method="POST" action="{{ route('fuel.equipamentos.ler') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
            @csrf
            <div class="col-12 col-md-6"><label class="md-lbl" for="l_fich">Ficheiro (.xlsx, .xls ou .csv)</label><input type="file" id="l_fich" name="ficheiro" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required></div>
            <div class="col-12 col-md-4"><label class="md-lbl" for="l_tipo">Se a linha não disser o tipo, é</label>
                <select id="l_tipo" name="tipo" class="form-select form-select-sm">@foreach($tipos as $k => $r)<option value="{{ $k }}">{{ $r }}</option>@endforeach<option value="">Fica por classificar</option></select></div>
            <div class="col-12 col-md-2"><button class="btn btn-primary btn-sm w-100">Ver o que muda</button></div>
        </form>
        <div class="text-muted mt-2" style="font-size:.76rem;">Colunas: <b>Matrícula</b> (obrigatória), <b>Tipo</b>, <b>Empresa</b>, <b>Proprietário</b> e <b>Leitura inicial</b> (o km anterior ao primeiro abastecimento, para haver média logo no primeiro), por qualquer ordem. A empresa é a que junta os camiões nas médias. Uma célula vazia não apaga o que já existe. Nada é gravado antes de confirmar.</div>
    </div>
    @endif

    <form method="GET" action="{{ route('fuel.equipamentos') }}" class="md-card p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5"><label class="md-lbl" for="f_q">Procurar</label><input type="search" id="f_q" name="q" class="form-control form-control-sm" maxlength="100" value="{{ $f['q'] }}" placeholder="Matrícula, empresa ou proprietário"></div>
            <div class="col-6 col-md-3"><label class="md-lbl" for="f_tipo">Tipo</label><select id="f_tipo" name="tipo" class="form-select form-select-sm"><option value="">Todos</option>@foreach($tipos + ['nenhum' => 'Por classificar'] as $k => $r)<option value="{{ $k }}" @selected($f['tipo'] === $k)>{{ $r }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="md-lbl" for="f_falta">Mostrar</label><select id="f_falta" name="falta" class="form-select form-select-sm"><option value="">Tudo</option><option value="proprietario" @selected($f['falta'] === 'proprietario')>Sem proprietário</option><option value="empresa" @selected($f['falta'] === 'empresa')>Sem empresa</option></select></div>
            <div class="col-12 col-md-2"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel me-1"></i>Filtrar</button></div>
        </div>
    </form>

    <div class="md-card">
        <div class="table-responsive"><table class="table md-tab mb-0">
            <thead><tr><th>Matrícula / ID</th><th>Tipo</th><th>Empresa</th><th>Proprietário</th><th>Último motorista</th><th class="text-end">Leitura inicial</th><th></th></tr></thead>
            <tbody>
            @forelse($equipamentos as $e)
            <tr>
                <td class="fw-bold text-nowrap">{{ $e->matricula }}</td>
                <td>@if($e->tipo){{ $tipos[$e->tipo] }}@else<span class="badge bg-warning text-dark">Por classificar</span>@endif</td>
                <td>{{ $e->empresa ?? '—' }}</td><td>{{ $e->proprietario ?? '—' }}</td><td>{{ $e->motorista ?? '—' }}</td><td class="text-end">{{ \App\Services\MediasCombustivel::num($e->leitura_inicial) }}</td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-light" data-equip="{{ $e->id }}" data-matricula="{{ $e->matricula }}" data-tipo="{{ $e->tipo }}" data-empresa="{{ $e->empresa }}" data-proprietario="{{ $e->proprietario }}" data-leitura="{{ $e->leitura_inicial }}" aria-label="Editar {{ $e->matricula }}"><i class="bi bi-pencil"></i></button></td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-muted py-4">Sem equipamentos para mostrar.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
        <span class="text-muted" style="font-size:.76rem;">{{ $equipamentos->total() }} no total</span>
        <div class="overflow-auto">{{ $equipamentos->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
    </div>
</div>
@include('fuel._modal_equip')
</x-app-layout>
