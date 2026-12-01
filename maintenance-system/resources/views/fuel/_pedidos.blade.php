@php
    $fmt   = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $cores = ['atendido' => 'success', 'recusado' => 'danger', 'cancelado' => 'secondary'];
@endphp

@if($porAprovar > 0)<div class="alert alert-light border py-2" style="font-size:.8rem;"><i class="bi bi-hourglass-split me-1"></i>{{ $porAprovar }} {{ $porAprovar === 1 ? 'pedido à espera' : 'pedidos à espera' }} de aprovação do gestor.@can('aprovar-combustivel') <a href="{{ route('fuel.aprovacoes') }}">Aprovar</a>@endcan</div>@endif

@forelse($pendentes as $p)
@php $km = $p->ultimoKm(); @endphp
<div class="pedido" data-pedido="{{ $p->id }}">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
            <b style="font-size:1rem;">{{ $p->matricula }}</b>
            <span class="text-muted" style="font-size:.75rem;">nº {{ $p->id }} · {{ $p->pedido_por_nome }} · {{ $p->created_at->timezone('Africa/Maputo')->format('d/m H:i') }}</span>
        </div>
        <b class="text-success" style="font-size:1rem;">{{ $fmt($p->quantidade) }}L</b>
    </div>
    <div class="pedido-dados">
        <span><i class="bi bi-speedometer2"></i> {{ $p->leituraTexto() }}</span>
        <span><i class="bi bi-person-fill"></i> {{ $p->operador }}</span>
        <span><i class="bi bi-{{ $p->local_tipo === 'empresa' ? 'building' : 'geo-alt-fill' }}"></i> {{ $p->local }}</span>
        @if($p->aprovado_por_nome)<span class="text-success"><i class="bi bi-check2-circle"></i> Aprovado por {{ $p->aprovado_por_nome }}</span>@endif
        @if($p->referencia)<span><i class="bi bi-hash"></i> {{ $p->referencia }}</span>@endif
    </div>
    @if($km !== null && $p->leitura < $km)
        <div class="text-danger" style="font-size:.75rem;"><i class="bi bi-exclamation-triangle-fill"></i> O último km registado desta matrícula foi {{ number_format($km, 0, ',', '.') }}: confirme.</div>
    @endif

    <div class="d-flex gap-2 mt-2">
        <button type="button" class="btn btn-success btn-sm fw-bold flex-fill" data-abrir="atender"><i class="bi bi-fuel-pump me-1"></i>Atender</button>
        <button type="button" class="btn btn-outline-danger btn-sm" data-abrir="recusar">Recusar</button>
    </div>

    <form class="pedido-form" data-form="atender" action="{{ route('fuel.requests.fulfil', $p) }}" data-pedido-litros="{{ $p->quantidade }}" hidden>
        @csrf
        <div class="row g-2 mt-1">
            <div class="col-12">
                <label class="form-label-sm">Tanque *</label>
                <select name="tank_id" class="form-select" required>
                    <option value="">Escolha o tanque...</option>
                    @foreach($tanques as $t)
                    <option value="{{ $t->id }}" @disabled($t->stock_atual <= 0)>{{ $t->nome }}{{ $t->owner ? ' · ' . $t->owner : '' }} ({{ number_format($t->stock_atual, 0, ',', '.') }}L)</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4"><label class="form-label-sm">Contador inicial *</label><input type="number" name="start_counter" class="form-control" min="0" step="any" required></div>
            <div class="col-6 col-md-4"><label class="form-label-sm">Contador final *</label><input type="number" name="end_counter" class="form-control" min="0" step="any" required></div>
            <div class="col-12 col-md-4"><label class="form-label-sm">Total (L)</label><input type="text" class="form-control fw-bold text-success" data-total readonly value="0"></div>
            <div class="col-md-6"><label class="form-label-sm">Empresa *</label><input type="text" name="company" class="form-control" list="empresas-list" maxlength="100" required value="{{ $p->local_tipo === 'empresa' ? $p->local : '' }}" placeholder="Quem leva o combustível"></div>
            @if(! ($tipos[\App\Models\FuelEquipamento::chave($p->matricula)] ?? null))
            <div class="col-md-6">
                <label class="form-label-sm">Equipamento *</label>
                <select name="tipo" class="form-select" required>
                    <option value="">Escolha...</option>
                    @foreach(\App\Models\FuelEquipamento::TIPOS as $k => $rotulo)
                    <option value="{{ $k }}" @selected($k === 'maquina' && $p->leitura_tipo === 'horimetro')>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="col-md-6"><label class="form-label-sm">Destino</label><input type="text" name="destino" class="form-control" list="destinos-list" maxlength="100" placeholder="Opcional"></div>
            <div class="col-md-6"><label class="form-label-sm">Nota</label><input type="text" name="notes" class="form-control" maxlength="150" placeholder="Opcional"></div>
            <div class="col-12" data-motivo hidden>
                <label class="form-label-sm text-danger">Deu mais do que o pedido: porquê? *</label>
                <input type="text" name="motivo" class="form-control" maxlength="500">
            </div>
        </div>
        <div class="alert alert-danger py-2 mt-2 mb-0" data-erro hidden style="font-size:.78rem;"></div>
        <button type="submit" class="btn btn-success fw-bold w-100 mt-2"><i class="bi bi-check-circle me-1"></i>Confirmar abastecimento</button>
    </form>

    <form class="pedido-form" data-form="recusar" action="{{ route('fuel.requests.refuse', $p) }}" hidden>
        @csrf
        <label class="form-label-sm mt-2">Motivo da recusa *</label>
        <input type="text" name="motivo" class="form-control" minlength="5" maxlength="500" required>
        <div class="alert alert-danger py-2 mt-2 mb-0" data-erro hidden style="font-size:.78rem;"></div>
        <button type="submit" class="btn btn-danger fw-bold w-100 mt-2">Confirmar recusa</button>
    </form>
</div>
@empty
<div class="text-center text-muted py-4"><i class="bi bi-check-circle" style="font-size:1.6rem;"></i><div class="mt-1">Sem pedidos aprovados por atender.</div></div>
@endforelse

@if($recentes->isNotEmpty())
<div class="form-label-sm mt-3">Últimos tratados</div>
@foreach($recentes as $p)
<div class="border-bottom py-1" style="font-size:.78rem;">
    <span class="badge bg-{{ $cores[$p->estado] ?? 'secondary' }}">{{ ucfirst($p->estado) }}</span>
    <b>{{ $p->matricula }}</b> · pedidos {{ $fmt($p->quantidade) }}L @if($p->fuelLog)→ dados {{ $fmt($p->fuelLog->quantity) }}L @endif
    <span class="text-muted">· {{ $p->tratado_por_nome }} · {{ $p->tratado_em?->timezone('Africa/Maputo')->format('d/m H:i') }}</span>
    @if($p->motivo)<div class="fst-italic text-muted">“{{ $p->motivo }}”</div>@endif
</div>
@endforeach
@endif
