{{-- Estilo, separadores e mensagens comuns ao módulo Presenças. Recebe: $titulo, $sub (opcional) --}}
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .pr-wrap { max-width:1320px; margin:0 auto; }
    .pr-head { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
    .pr-kicker { font-size:.66rem; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; }
    .pr-head h1 { font-size:1.45rem; font-weight:800; color:#0f172a; margin:0; }
    .pr-head p { font-size:.82rem; color:#64748b; margin:2px 0 0; }
    .pr-tabs { display:flex; gap:4px; flex-wrap:wrap; border-bottom:1px solid #e6e9f0; margin-bottom:16px; }
    .pr-tabs a { padding:9px 14px; font-size:.82rem; font-weight:600; color:#64748b; text-decoration:none; border-bottom:2px solid transparent; margin-bottom:-1px; display:inline-flex; gap:6px; align-items:center; }
    .pr-tabs a:hover { color:#0f172a; }
    .pr-tabs a.on { color:#1a56db; border-bottom-color:#1a56db; }
    .pr-card { background:#fff; border:1px solid #e6e9f0; border-radius:16px; box-shadow:0 1px 3px rgba(15,23,42,.04); }
    .pr-resumo { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin-bottom:16px; }
    .pr-num { background:#fff; border:1px solid #e6e9f0; border-radius:14px; padding:12px 14px; display:flex; align-items:center; gap:12px; text-decoration:none; }
    .pr-num-ic { width:36px; height:36px; border-radius:11px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
    .pr-num b { display:block; font-size:1.3rem; font-weight:800; color:#0f172a; line-height:1.1; }
    .pr-num span { font-size:.72rem; color:#64748b; font-weight:600; }
    .pr-btn { border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:10px; padding:8px 14px; font-size:.8rem; font-weight:600; display:inline-flex; align-items:center; gap:6px; text-decoration:none; }
    .pr-btn:hover { background:#f8fafc; color:#0f172a; }
    .pr-btn.azul { background:#1a56db; border-color:#1a56db; color:#fff; }
    .pr-btn.azul:hover { background:#1648b8; }
    .pr-btn.verm { background:#dc2626; border-color:#dc2626; color:#fff; }
    .pr-tab { width:100%; border-collapse:separate; border-spacing:0; font-size:.8rem; }
    .pr-tab th { font-size:.62rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; background:#f8fafc; padding:9px 12px; border-bottom:1px solid #eef1f5; text-align:left; white-space:nowrap; }
    .pr-tab td { padding:8px 12px; border-bottom:1px solid #f1f4f8; vertical-align:middle; color:#334155; }
    .pr-tab tr:last-child td { border-bottom:0; }
    .pr-av { width:34px; height:34px; border-radius:50%; object-fit:cover; background:#e2e8f0; color:#475569; font-weight:800; font-size:.72rem; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
    .pr-nome { font-weight:700; color:#0f172a; text-decoration:none; }
    a.pr-nome:hover { color:#1a56db; }
    .pr-sub { font-size:.72rem; color:#94a3b8; }
    .pr-chip { display:inline-flex; align-items:center; gap:4px; border-radius:999px; padding:2px 9px; font-size:.7rem; font-weight:700; white-space:nowrap; }
    .pr-chip.verde { background:#ecfdf5; color:#047857; } .pr-chip.laranja { background:#fff7ed; color:#c2410c; }
    .pr-chip.cinza { background:#f1f5f9; color:#64748b; } .pr-chip.vermelho { background:#fef2f2; color:#b91c1c; }
    .pr-chip.azul { background:#eff6ff; color:#1d4ed8; } .pr-chip.roxo { background:#f5f3ff; color:#6d28d9; }
    .pr-mat { font-weight:700; letter-spacing:1px; color:#1e293b; }
    .pr-vazio { padding:36px 16px; text-align:center; color:#94a3b8; font-size:.85rem; }
    .pr-form label { font-size:.72rem; font-weight:700; color:#64748b; margin-bottom:3px; }
</style>

<div class="pr-head">
    <div>
        <div class="pr-kicker">Presenças</div>
        <h1>{{ $titulo }}</h1>
        @isset($sub)<p>{{ $sub }}</p>@endisset
    </div>
    <div class="d-flex gap-2 flex-wrap">{!! $accoes ?? '' !!}</div>
</div>

<nav class="pr-tabs">
    <a href="{{ route('presencas.index') }}" class="{{ request()->routeIs('presencas.index') ? 'on' : '' }}"><i class="bi bi-calendar-check"></i>Hoje</a>
    <a href="{{ route('presencas.mapa') }}" class="{{ request()->routeIs('presencas.mapa*') ? 'on' : '' }}"><i class="bi bi-grid-3x3-gap"></i>Mapa mensal</a>
    <a href="{{ route('presencas.pessoas') }}" class="{{ request()->routeIs('presencas.pessoas*') ? 'on' : '' }}"><i class="bi bi-person-badge"></i>Pessoas e cartões</a>
    <a href="{{ route('presencas.visitantes') }}" class="{{ request()->routeIs('presencas.visitantes*') ? 'on' : '' }}"><i class="bi bi-person-vcard"></i>Visitantes</a>
    <a href="{{ route('presencas.bafometro') }}" class="{{ request()->routeIs('presencas.bafometro*') ? 'on' : '' }}"><i class="bi bi-cup-straw"></i>Bafómetro</a>
    <a href="{{ route('presencas.empresas') }}" class="{{ request()->routeIs('presencas.empresas*') ? 'on' : '' }}"><i class="bi bi-building"></i>Empresas e horários</a>
</nav>

@if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;border-radius:12px;">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger py-2" style="font-size:.84rem;border-radius:12px;">{{ session('error') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger py-2" style="font-size:.84rem;border-radius:12px;">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
@endif
@if(session('auto_bafometro'))
    <div class="alert alert-warning py-2 d-flex justify-content-between align-items-center" style="font-size:.84rem;border-radius:12px;">
        <span><i class="bi bi-printer me-1"></i>Imprima o auto do teste positivo para a pessoa e as testemunhas assinarem.</span>
        <a class="pr-btn verm" target="_blank" href="{{ route('presencas.bafometro.auto', session('auto_bafometro')) }}">Imprimir auto</a>
    </div>
@endif
