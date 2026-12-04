@php
    use App\Services\MediasCombustivel as M;
    $un  = M::unidade(false);
    $dia = fn ($d) => \Carbon\Carbon::parse($d)->format('d/m/Y');
    $mes = fn ($ym) => \Carbon\Carbon::createFromFormat('Y-m', $ym)->locale('pt')->translatedFormat('M Y');
    $hoje = now('Africa/Maputo');
    $atalhos = ['3 meses' => [$hoje->copy()->subMonthsNoOverflow(3)->toDateString(), $hoje->toDateString()], 'Este ano' => [$hoje->copy()->startOfYear()->toDateString(), $hoje->toDateString()]];
    $acima = $r['media'] !== null && $r['frota'] ? round(($r['media'] / $r['frota'] - 1) * 100) : null;
@endphp
<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .md-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .md-lbl{font-size:.68rem;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6c757d;margin-bottom:2px}
    .md-val{font-size:1.5rem;font-weight:800;line-height:1.1}
    .md-val small{font-size:.75rem;font-weight:600;color:#6c757d}
    .md-tab th{font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;white-space:nowrap}
    .md-tab td{font-size:.84rem;vertical-align:middle}
    .mt-dados dt{font-size:.68rem;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:#6c757d}
    .mt-dados dd{font-size:.9rem;margin-bottom:.6rem}
    .mt-foto{width:76px;height:76px;border-radius:50%;object-fit:cover;flex-shrink:0}
    .mt-foto-vazia{background:#e8f5ee;color:#198754;font-weight:800;font-size:1.4rem;display:flex;align-items:center;justify-content:center}
    .mt-pass{display:block;border:1px solid #e9ecef;border-radius:10px;overflow:hidden;background:#f8fafc}
    .mt-pass img{display:block;width:100%;max-height:340px;object-fit:contain}
    @media (pointer:coarse){.md-page .btn,.md-page .form-control{min-height:42px}}
</style>

<div class="container-fluid py-3 px-3 px-md-4 md-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('motoristas.index') }}" class="btn btn-light btn-sm" aria-label="Voltar aos motoristas"><i class="bi bi-arrow-left"></i></a>
            <div>
                <h1 class="h5 fw-bold mb-0">{{ $m->nome }}</h1>
                <div class="text-muted" style="font-size:.78rem;">{{ $m->empresa ?? 'Sem empresa' }} · média de consumo nos camiões e viaturas que conduziu</div>
            </div>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalMotorista"><i class="bi bi-pencil me-1"></i>Editar dados</button>
    </div>

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first() }}</div>@endif

    <div class="row g-3">
        {{-- Dados e passaporte --}}
        <div class="col-12 col-lg-4">
            <div class="md-card p-3 h-100">
                <div class="d-flex align-items-center gap-3 mb-3">
                    @if($m->foto_path)
                        <img src="{{ route('motoristas.foto', $m) }}" alt="Foto de {{ $m->nome }}" class="mt-foto">
                    @else
                        <button type="button" class="mt-foto mt-foto-vazia border-0" style="background:{{ $m->cor() }};color:#fff;border-radius:50% !important;" data-bs-toggle="modal" data-bs-target="#modalMotorista" aria-label="Juntar foto">{{ $m->iniciais() }}</button>
                    @endif
                    <div><div class="fw-bold">{{ $m->nome }}</div><div class="text-muted" style="font-size:.78rem;">{{ $m->empresa ?? 'Sem empresa' }}</div></div>
                </div>
                <dl class="mt-dados row mb-0">
                    <div class="col-6"><dt>Passaporte nº</dt><dd class="fw-bold">{{ $m->passaporte_numero ?? '—' }}</dd></div>
                    <div class="col-6"><dt>Validade</dt><dd>@if($m->passaporte_validade)<span class="{{ $m->passaporteExpirado() ? 'text-danger fw-bold' : '' }}">{{ $m->passaporte_validade->format('d/m/Y') }}{{ $m->passaporteExpirado() ? ' · expirado' : '' }}</span>@else — @endif</dd></div>
                    <div class="col-6"><dt>Nacionalidade</dt><dd>{{ $m->nacionalidade ?? '—' }}</dd></div>
                    <div class="col-6"><dt>Carta de condução</dt><dd class="fw-bold">{{ $m->carta_conducao ?? '—' }}</dd></div>
                    <div class="col-6"><dt>Validade da carta</dt><dd>@if($m->carta_validade)<span class="{{ $m->cartaExpirada() ? 'text-danger fw-bold' : '' }}">{{ $m->carta_validade->format('d/m/Y') }}{{ $m->cartaExpirada() ? ' · expirada' : '' }}</span>@else — @endif</dd></div>
                    <div class="col-6"><dt>Telefone</dt><dd>@if($m->telefone)<a href="tel:{{ $m->telefone }}">{{ $m->telefone }}</a>@else — @endif</dd></div>
                    <div class="col-6"><dt>Empresa</dt><dd>{{ $m->empresa ?? '—' }}</dd></div>
                    @if($m->outros_nomes)<div class="col-12"><dt>Também aparece como</dt><dd>{{ implode(', ', $m->outros_nomes) }}</dd></div>@endif
                    @if($m->notas)<div class="col-12"><dt>Notas</dt><dd style="white-space:pre-line;">{{ $m->notas }}</dd></div>@endif
                </dl>
                <div class="md-lbl mt-1">Passaporte</div>
                @if($m->passaporte_path)
                    <a class="mt-pass" href="{{ route('motoristas.passaporte', $m) }}" target="_blank" rel="noopener">
                        @if($m->passaporteImagem())
                            <img src="{{ route('motoristas.passaporte', $m) }}" alt="Passaporte de {{ $m->nome }}">
                        @else
                            <div class="p-4 text-center"><i class="bi bi-file-earmark-pdf text-danger" style="font-size:2rem;"></i><div class="fw-bold mt-1">Abrir passaporte (PDF)</div></div>
                        @endif
                    </a>
                @else
                    <button type="button" class="mt-pass w-100 p-4 text-center text-muted border-0" data-bs-toggle="modal" data-bs-target="#modalMotorista">
                        <i class="bi bi-camera" style="font-size:1.6rem;"></i><div style="font-size:.84rem;">Sem cópia do passaporte. Toque para juntar.</div>
                    </button>
                @endif
                @if($m->alterado_por)<div class="text-muted mt-2" style="font-size:.72rem;">Actualizado por {{ $m->alterado_por }} em {{ $m->updated_at->format('d/m/Y H:i') }}</div>@endif
            </div>
        </div>

        {{-- Média e gráfico --}}
        <div class="col-12 col-lg-8">
            <div class="md-card p-3 mb-3">
                <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                    <div><label class="md-lbl" for="f_de">De</label><input type="date" id="f_de" name="de" class="form-control form-control-sm" value="{{ $f['de'] }}"></div>
                    <div><label class="md-lbl" for="f_ate">Até</label><input type="date" id="f_ate" name="ate" class="form-control form-control-sm" value="{{ $f['ate'] }}"></div>
                    <button class="btn btn-primary btn-sm"><i class="bi bi-funnel"></i></button>
                    @foreach($atalhos as $rot => [$de, $ate])
                    <a href="?de={{ $de }}&ate={{ $ate }}" class="btn btn-sm {{ $f['de'] === $de && $f['ate'] === $ate ? 'btn-dark' : 'btn-outline-secondary' }}">{{ $rot }}</a>
                    @endforeach
                    <a href="{{ route('motoristas.show', $m) }}" class="btn btn-sm btn-link">Tudo</a>
                </form>

                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-3"><div class="md-lbl">Média dele</div><div class="md-val text-success">{{ M::med($r['media']) }} <small>{{ $un }}</small></div></div>
                    <div class="col-6 col-md-3"><div class="md-lbl">Média da frota</div><div class="md-val">{{ M::med($r['frota']) }} <small>{{ $un }}</small></div>
                        @if($acima !== null)<div style="font-size:.76rem;" class="{{ $acima > 10 ? 'text-danger fw-bold' : ($acima < -5 ? 'text-success fw-bold' : 'text-muted') }}">{{ $acima > 0 ? '+' : '' }}{{ $acima }}% {{ $acima > 0 ? 'acima' : 'abaixo' }} da frota</div>@endif</div>
                    <div class="col-6 col-md-3"><div class="md-lbl">Km percorridos</div><div class="md-val">{{ M::num($r['feito'], 0) }}</div></div>
                    <div class="col-6 col-md-3"><div class="md-lbl">Litros</div><div class="md-val">{{ M::num($r['litros'], 0) }} <small>L</small></div></div>
                </div>

                @if($r['porMes']->isNotEmpty())
                <div style="position:relative;height:260px;"><canvas id="grafico" aria-label="Média de {{ $m->nome }} por mês" role="img"></canvas></div>
                @else
                <div class="text-center text-muted py-5" style="font-size:.88rem;">Sem médias no período. Os abastecimentos têm de ter o nome deste motorista e leituras de km.</div>
                @endif
            </div>

            @if($r['porCamiao']->isNotEmpty())
            <div class="md-card mb-3">
                <div class="md-lbl p-3 pb-0 mb-0">Por camião / viatura</div>
                <div class="table-responsive"><table class="table md-tab mb-0">
                    <thead><tr><th>Matrícula</th><th>Empresa</th><th class="text-end">Vezes</th><th class="text-end">Km</th><th class="text-end">Litros</th><th class="text-end">{{ $un }}</th></tr></thead>
                    <tbody>@foreach($r['porCamiao'] as $c)<tr><td class="fw-bold">{{ $c['matricula'] }}</td><td>{{ $c['empresa'] ?? '—' }}</td><td class="text-end">{{ $c['vezes'] }}</td><td class="text-end">{{ M::num($c['feito'], 0) }}</td><td class="text-end">{{ M::num($c['litros'], 0) }}</td><td class="text-end fw-bold">{{ M::med($c['media']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </div>
            <div class="md-card">
                <div class="md-lbl p-3 pb-0 mb-0">Últimos abastecimentos com média</div>
                <div class="table-responsive"><table class="table table-sm md-tab mb-0">
                    <thead><tr><th>Data</th><th>Matrícula</th><th>Destino</th><th class="text-end">Km</th><th class="text-end">Litros</th><th class="text-end">{{ $un }}</th></tr></thead>
                    <tbody>@foreach($r['intervalos']->reverse()->take(15) as $i)<tr><td>{{ $dia($i['data']) }}</td><td>{{ $i['matricula'] }}</td><td>{{ $i['destino'] ?? '—' }}</td><td class="text-end">{{ M::num($i['feito']) }}</td><td class="text-end">{{ M::num($i['litros']) }}</td><td class="text-end fw-bold">{{ M::med($i['media']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </div>
            @endif
        </div>
    </div>
</div>

@include('fuel._modal_motorista', ['m' => $m])

@if($r['porMes']->isNotEmpty())
<script src="{{ asset('vendor/chartjs/chart.umd.js') }}"></script>
<script>
(function () {
    const meses = @json($r['porMes']->keys()->map($mes)->values());
    const dele  = @json($r['porMes']->pluck('media')->values());
    const frota = @json($r['frota']);
    new Chart(document.getElementById('grafico'), {
        type: 'line',
        data: { labels: meses, datasets: [
            { label: @json($m->nome), data: dele, borderColor: '#198754', backgroundColor: 'rgba(25,135,84,.12)', fill: true, tension: .3, pointRadius: 4, pointBackgroundColor: '#198754' },
            { label: 'Média da frota', data: meses.map(() => frota), borderColor: '#94a3b8', borderDash: [6, 4], pointRadius: 0, fill: false },
        ] },
        options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } },
                tooltip: { callbacks: { label: c => `${c.dataset.label}: ${c.parsed.y == null ? '—' : c.parsed.y.toLocaleString('pt-PT', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} {{ $un }}` } } },
            scales: { y: { beginAtZero: false, title: { display: true, text: @json($un) } } } },
    });
})();
</script>
@endif
</x-app-layout>
