@php
    $fmt  = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    $hora = fn ($d) => $d?->timezone('Africa/Maputo')->format('d/m/Y H:i') ?? '—';
    $estado = ['aprovado' => ['Aprovado', 'primary'], 'atendido' => ['Atendido', 'success'], 'recusado' => ['Recusado', 'danger'], 'cancelado' => ['Cancelado', 'secondary'], 'pendente' => ['Por aprovar', 'warning text-dark']];
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .ap-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .ap-pedido{border-left:4px solid #f59e0b}
    .ap-dados{display:flex;flex-wrap:wrap;gap:4px 16px;font-size:.84rem;color:#495057}
    .ap-dados i{color:#adb5bd}
    @media (pointer:coarse){.ap-page .btn,.ap-page .form-control{min-height:44px}}
</style>

<div class="container-fluid py-3 px-3 px-md-4 ap-page">
    <h1 class="h5 fw-bold mb-0"><i class="bi bi-check2-square me-2 text-success"></i>Aprovar pedidos de combustível</h1>
    <div class="text-muted mb-3" style="font-size:.78rem;">A bomba só pode abastecer depois de aprovado</div>

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first() }}</div>@endif
    <div id="apNovo" class="alert alert-info py-2" style="font-size:.84rem;" hidden>A lista mudou. <a href="{{ route('fuel.aprovacoes') }}">Actualizar</a></div>

    <div class="row g-3" id="apLista" data-n="{{ $pendentes->count() }}">
        @forelse($pendentes as $p)
        <div class="col-12 col-xl-6">
            <div class="ap-card ap-pedido p-3 h-100">
                <div class="d-flex justify-content-between gap-2">
                    <div><b style="font-size:1.05rem;">{{ $p->matricula }}</b> <span class="text-muted" style="font-size:.76rem;">nº {{ $p->id }} · {{ $p->pedido_por_nome }} · {{ $hora($p->created_at) }}</span></div>
                    <b class="text-success text-nowrap" style="font-size:1.05rem;">{{ $fmt($p->quantidade) }} L</b>
                </div>
                <div class="ap-dados mt-1">
                    <span><i class="bi bi-speedometer2"></i> {{ $p->leituraTexto() }}</span>
                    <span><i class="bi bi-person-fill"></i> {{ $p->operador }}</span>
                    <span><i class="bi bi-{{ $p->local_tipo === 'empresa' ? 'building' : 'geo-alt-fill' }}"></i> {{ $p->local }}</span>
                    @if($p->referencia)<span><i class="bi bi-hash"></i> {{ $p->referencia }}</span>@endif
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <form method="POST" action="{{ route('fuel.aprovacoes.aprovar', $p) }}" class="flex-fill">@csrf<button class="btn btn-success fw-bold w-100"><i class="bi bi-check-lg me-1"></i>Aprovar</button></form>
                    <button type="button" class="btn btn-outline-danger" onclick="const f=document.getElementById('rec{{ $p->id }}');f.hidden=!f.hidden;if(!f.hidden)f.motivo.focus()">Recusar</button>
                </div>
                <form method="POST" action="{{ route('fuel.aprovacoes.recusar', $p) }}" id="rec{{ $p->id }}" class="mt-2" hidden>@csrf
                    <input type="text" name="motivo" class="form-control mb-2" minlength="5" maxlength="500" placeholder="Motivo da recusa" required>
                    <button class="btn btn-danger fw-bold w-100">Confirmar recusa</button>
                </form>
            </div>
        </div>
        @empty
        <div class="col-12"><div class="ap-card p-5 text-center text-muted"><i class="bi bi-check-circle" style="font-size:1.8rem;"></i><div class="mt-1">Não há pedidos por aprovar.</div></div></div>
        @endforelse
    </div>

    @if($recentes->isNotEmpty())
    <div class="ap-card mt-4">
        <div class="p-3 pb-2 fw-bold" style="font-size:.85rem;">Últimas decisões</div>
        <div class="table-responsive"><table class="table mb-0" style="font-size:.82rem;">
            <thead><tr><th>Pedido</th><th>Litros</th><th>Estado</th><th>Aprovado por</th><th>Tratado por</th><th>Motivo</th></tr></thead>
            <tbody>@foreach($recentes as $p)<tr>
                <td class="text-nowrap"><b>{{ $p->matricula }}</b> <span class="text-muted">nº {{ $p->id }}</span></td>
                <td class="text-nowrap">{{ $fmt($p->quantidade) }}@if($p->fuelLog) → {{ $fmt($p->fuelLog->quantity) }}@endif</td>
                <td><span class="badge bg-{{ $estado[$p->estado][1] ?? 'secondary' }}">{{ $estado[$p->estado][0] ?? $p->estado }}</span></td>
                <td class="text-nowrap">{{ $p->aprovado_por_nome ?? '—' }}@if($p->aprovado_em) <span class="text-muted">{{ $hora($p->aprovado_em) }}</span>@endif</td>
                <td class="text-nowrap">{{ $p->tratado_por_nome ?? '—' }}@if($p->tratado_em) <span class="text-muted">{{ $hora($p->tratado_em) }}</span>@endif</td>
                <td>{{ $p->motivo }}</td>
            </tr>@endforeach</tbody>
        </table></div>
    </div>
    @endif
</div>
<script>
// Chegou ou saiu um pedido: actualiza, sem apagar um motivo que se esteja a escrever
document.addEventListener('por-aprovar', function (e) {
    if (e.detail === Number(document.getElementById('apLista').dataset.n)) return;
    const aEscrever = [...document.querySelectorAll('[name=motivo]')].some(i => !i.form.hidden && i.value);
    if (aEscrever) document.getElementById('apNovo').hidden = false; else location.replace(@js(route('fuel.aprovacoes')));
});
document.querySelectorAll('.ap-page form').forEach(f => f.addEventListener('submit', () => f.querySelectorAll('button').forEach(b => b.disabled = true)));
</script>
</x-app-layout>
