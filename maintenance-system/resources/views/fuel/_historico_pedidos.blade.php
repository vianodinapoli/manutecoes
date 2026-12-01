@php
    $fmt    = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $hora   = fn ($d) => $d ? \Carbon\Carbon::parse($d)->timezone('Africa/Maputo')->format('d/m/Y H:i') : '—';
    $estado = ['pendente' => ['Por aprovar', 'warning text-dark'], 'aprovado' => ['Aprovado', 'primary'], 'atendido' => ['Atendido', 'success'], 'recusado' => ['Recusado', 'danger'], 'cancelado' => ['Cancelado', 'secondary']];
    $passo  = ['pedido' => 'Pedido', 'aprovado' => 'Aprovado', 'atendido' => 'Atendido', 'recusado' => 'Recusado', 'cancelado' => 'Cancelado', 'reaberto' => 'Reaberto'];
@endphp

<form id="filtroHistPedidos" class="row g-2 mb-3" action="{{ route('fuel.requests.history') }}" method="GET">
    <div class="col-12 col-md-4"><input type="search" name="q" class="form-control" maxlength="100" value="{{ $f['q'] ?? '' }}" placeholder="Matrícula, operador, empresa..." aria-label="Procurar"></div>
    <div class="col-6 col-md-3">
        <select name="estado" class="form-select" aria-label="Estado">
            <option value="">Todos ({{ $contagens->sum() }})</option>
            @foreach($estado as $k => [$rotulo])
            <option value="{{ $k }}" @selected(($f['estado'] ?? '') === $k)>{{ $rotulo }} ({{ $contagens[$k] ?? 0 }})</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-2"><input type="date" name="de" class="form-control" value="{{ $f['de'] ?? '' }}" aria-label="De"></div>
    <div class="col-6 col-md-2"><input type="date" name="ate" class="form-control" value="{{ $f['ate'] ?? '' }}" aria-label="Até"></div>
    <div class="col-6 col-md-1"><button class="btn btn-primary w-100" aria-label="Filtrar"><i class="bi bi-search"></i></button></div>
</form>

@forelse($pedidos as $p)
<div class="border-bottom py-2" style="font-size:.8rem;">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="badge bg-{{ $estado[$p->estado][1] ?? 'secondary' }}">{{ $estado[$p->estado][0] ?? $p->estado }}</span>
        <b>{{ $p->matricula }}</b>
        <span class="text-muted">nº {{ $p->id }}</span>
        <span>pedidos <b>{{ $fmt($p->quantidade) }}L</b>@if($p->fuelLog) → dados <b>{{ $fmt($p->fuelLog->quantity) }}L</b>@endif</span>
    </div>
    <div class="text-muted">{{ $p->leituraTexto() }} · {{ $p->operador }} · {{ $p->local_tipo === 'empresa' ? 'Empresa' : 'Localização' }}: {{ $p->local }}@if($p->referencia) · Ref. {{ $p->referencia }}@endif</div>
    <ul class="list-unstyled mb-0 mt-1 ps-2" style="border-left:2px solid #e9ecef;">
        @foreach($p->passos() as $e)
        <li class="ps-2">
            <b>{{ $passo[$e['acao']] ?? $e['acao'] }}</b> · {{ $e['quem'] ?? '—' }} · <span class="text-muted">{{ $hora($e['em'] ?? null) }}</span>
            @isset($e['litros']) · {{ $fmt($e['litros']) }}L @endisset
            @isset($e['tanque']) · {{ $e['tanque'] }} @endisset
            @isset($e['contadores']) · {{ $e['contadores'] }} @endisset
            @isset($e['empresa']) · {{ $e['empresa'] }} @endisset
            @isset($e['motivo'])<span class="fst-italic">“{{ $e['motivo'] }}”</span>@endisset
        </li>
        @endforeach
    </ul>
</div>
@empty
<div class="text-center text-muted py-4">Sem pedidos para estes filtros.</div>
@endforelse

@if($pedidos->total() > 0)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
    <span class="text-muted" style="font-size:.75rem;">{{ $pedidos->firstItem() }}–{{ $pedidos->lastItem() }} de {{ $pedidos->total() }} pedidos</span>
    <div class="overflow-auto hist-paginas">{{ $pedidos->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
</div>
@endif
