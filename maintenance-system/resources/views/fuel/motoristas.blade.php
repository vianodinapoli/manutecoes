<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .md-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .md-lbl{font-size:.68rem;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6c757d;margin-bottom:4px}
    .md-tab th{font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;white-space:nowrap}
    .md-tab td{font-size:.84rem;vertical-align:middle}
    @media (pointer:coarse){.md-page .btn,.md-page .form-control{min-height:42px}}
</style>

<div class="container-fluid py-3 px-3 px-md-4 md-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h5 fw-bold mb-0"><i class="bi bi-person-vcard me-2 text-success"></i>Motoristas</h1>
            <div class="text-muted" style="font-size:.78rem;">Dados, passaporte e a média de consumo de cada motorista</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('fuel.medias', 'camioes') }}" class="btn btn-outline-secondary btn-sm fw-bold"><i class="bi bi-speedometer2 me-1"></i>Médias dos camiões</a>
            <button type="button" class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalMotorista" data-novo><i class="bi bi-plus-lg me-1"></i>Registar motorista</button>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first() }}</div>@endif

    <form method="GET" class="md-card p-3 mb-3 d-flex gap-2">
        <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" maxlength="100" placeholder="Nome, empresa ou nº de passaporte">
        <button class="btn btn-primary btn-sm px-3"><i class="bi bi-search"></i></button>
    </form>

    @if($porRegistar->isNotEmpty() && $q === '')
    <div class="alert alert-info" style="font-size:.84rem;">
        <b><i class="bi bi-info-circle-fill me-1"></i>Nos abastecimentos, por registar: {{ $porRegistar->count() }}</b> · toque num nome para o registar com os seus dados.
        <div class="d-flex flex-wrap gap-2 mt-2">
            @foreach($porRegistar->take(40) as $p)
            <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#modalMotorista" data-novo data-nome="{{ $p['nome'] }}" data-empresa="{{ $p['empresa'] }}">
                {{ $p['nome'] }} <span class="badge bg-light text-dark border">{{ $p['vezes'] }}</span>
            </button>
            @endforeach
        </div>
    </div>
    @endif

    <div class="md-card">
        <div class="table-responsive">
            <table class="table md-tab mb-0">
                <thead><tr><th>Nome</th><th>Empresa</th><th>Passaporte</th><th>Validade</th><th>Carta</th><th>Validade da carta</th><th>Telefone</th><th></th></tr></thead>
                <tbody>
                @forelse($motoristas as $m)
                <tr>
                    <td class="fw-bold"><a href="{{ route('motoristas.show', $m) }}" class="text-decoration-none">{{ $m->nome }}</a>
                        @if($m->outros_nomes)<div class="text-muted fw-normal" style="font-size:.74rem;">também: {{ implode(', ', $m->outros_nomes) }}</div>@endif</td>
                    <td>{{ $m->empresa ?? '—' }}</td>
                    <td>{{ $m->passaporte_numero ?? '—' }} @if($m->passaporte_path)<i class="bi bi-paperclip text-muted" title="Com cópia do passaporte"></i>@endif</td>
                    <td>@if($m->passaporte_validade)<span class="{{ $m->passaporteExpirado() ? 'text-danger fw-bold' : '' }}">{{ $m->passaporte_validade->format('d/m/Y') }}</span>@else — @endif</td>
                    <td>{{ $m->carta_conducao ?? '—' }}</td>
                    <td>@if($m->carta_validade)<span class="{{ $m->cartaExpirada() ? 'text-danger fw-bold' : '' }}">{{ $m->carta_validade->format('d/m/Y') }}</span>@else — @endif</td>
                    <td>{{ $m->telefone ?? '—' }}</td>
                    <td class="text-end"><a href="{{ route('motoristas.show', $m) }}" class="btn btn-sm btn-light">Ver ficha <i class="bi bi-chevron-right"></i></a></td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-4">{{ $q !== '' ? 'Nenhum motorista encontrado.' : 'Ainda não há motoristas registados.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('fuel._modal_motorista', ['m' => null])
</x-app-layout>
