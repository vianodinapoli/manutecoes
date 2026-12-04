@php
    $cores  = ['criado' => 'success', 'editado' => 'primary', 'apagado' => 'danger', 'reactivado' => 'info'];
    $nomes  = ['nome' => 'Nome', 'owner' => 'Proprietário', 'capacidade' => 'Capacidade'];
    $litros = fn ($n) => number_format((float) $n, 0, ',', '.') . 'L';
@endphp

<div class="alert alert-danger py-2" id="historico_erro" style="display:none;font-size:.78rem;"></div>

@if($apagados->isNotEmpty())
<div class="form-label-sm">Tanques apagados</div>
@foreach($apagados as $t)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded p-2 mb-2" style="font-size:.82rem;">
    <span><b>{{ $t->nome }}</b>@if($t->owner) · {{ $t->owner }}@endif · {{ $litros($t->stock_atual) }}
        <span class="text-muted">apagado em {{ $t->deleted_at->timezone('Africa/Maputo')->format('d/m/Y H:i') }}</span></span>
    @hasanyrole('super-admin|admin|gestor')
    <form class="form-reactivar m-0" action="{{ route('fuel.tanks.restore', $t->id) }}" method="POST">
        @csrf
        <button type="submit" class="btn btn-outline-success btn-sm"><i class="bi bi-arrow-counterclockwise me-1"></i>Reactivar</button>
    </form>
    @endhasanyrole
</div>
@endforeach
<hr>
@endif

@forelse($registos as $r)
<div class="border-bottom py-2" style="font-size:.8rem;">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="badge bg-{{ $cores[$r->acao] ?? 'secondary' }}">{{ ucfirst($r->acao) }}</span>
        <b>{{ $r->tank_nome }}</b>
        <span class="text-muted">{{ $r->created_at?->timezone('Africa/Maputo')->format('d/m/Y H:i') }} · {{ $r->user_nome ?? '—' }} · stock {{ $litros($r->stock) }}</span>
    </div>
    @foreach($r->detalhes['alteracoes'] ?? [] as $campo => $m)
        <div>{{ $nomes[$campo] ?? $campo }}: <span class="text-muted">{{ $m['de'] ?? '—' }}</span> → <b>{{ $m['para'] ?? '—' }}</b></div>
    @endforeach
    @if(($r->detalhes['destino'] ?? null) === 'transferir')
        <div>{{ $litros($r->detalhes['litros']) }} transferidos para <b>{{ $r->detalhes['destino_nome'] }}</b></div>
    @elseif(($r->detalhes['destino'] ?? null) === 'baixa')
        <div>{{ $litros($r->detalhes['litros']) }} dados como baixa</div>
    @endif
    @if(! empty($r->detalhes['divida_ao_dono']))
        <div class="text-danger">Deviam {{ $litros($r->detalhes['divida_ao_dono']) }} ao dono neste momento</div>
    @endif
    @if($r->justificacao)<div class="fst-italic">“{{ $r->justificacao }}”</div>@endif
</div>
@empty
<div class="text-center text-muted py-4">Ainda não há registos. A partir de agora, criar, editar, apagar e reactivar tanques fica aqui.</div>
@endforelse
