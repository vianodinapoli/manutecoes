{{-- Separadores de "Frota e proprietários": a frota (matrículas) e os motoristas. --}}
@php $aba = $aba ?? 'frota'; @endphp
<style>
    .fr-topo { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:14px; }
    .fr-eyebrow { font-size:.66rem; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; margin-bottom:4px; }
    .fr-titulo { font-size:1.45rem; font-weight:800; color:#0f172a; letter-spacing:-.4px; margin:0; }
    .fr-sub { font-size:.82rem; color:#64748b; margin:3px 0 0; }
    .fr-abas { display:flex; gap:4px; border-bottom:1px solid #e6e9f0; margin-bottom:18px; overflow-x:auto; }
    .fr-aba { display:inline-flex; align-items:center; gap:8px; padding:10px 14px; font-size:.86rem; font-weight:700; color:#64748b; text-decoration:none;
        border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; transition:color .15s, border-color .15s; }
    .fr-aba:hover { color:#0f172a; }
    .fr-aba.on { color:#1a56db; border-bottom-color:#1a56db; }
    .fr-aba small { font-size:.7rem; font-weight:700; background:#f1f5f9; color:#64748b; border-radius:999px; padding:1px 8px; }
    .fr-aba.on small { background:#eff6ff; color:#1a56db; }
    .fr-btn { background:#1a56db; color:#fff; border:0; border-radius:10px; padding:10px 18px; font-size:.85rem; font-weight:700;
        display:inline-flex; align-items:center; gap:8px; box-shadow:0 6px 16px rgba(26,86,219,.25); transition:background .15s, transform .15s; }
    .fr-btn:hover { background:#1648b8; transform:translateY(-1px); color:#fff; }
    .fr-btn-claro { background:#fff; color:#334155; border:1px solid #e2e8f0; box-shadow:none; text-decoration:none; }
    .fr-btn-claro:hover { background:#f8fafc; color:#0f172a; }
    @media (max-width:560px) { .fr-titulo { font-size:1.2rem; } .fr-btn { width:100%; justify-content:center; } }
</style>
<div class="fr-topo">
    <div>
        <div class="fr-eyebrow">Combustível</div>
        <h1 class="fr-titulo">Frota e proprietários</h1>
        <p class="fr-sub">{{ $aba === 'motoristas' ? 'Quem conduz: dados, foto, carta e passaporte de cada motorista.' : 'De quem é cada camião, viatura e máquina que abastece.' }}</p>
    </div>
    @if($aba === 'frota')
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('fuel.equipamentos.modelo') }}" class="fr-btn fr-btn-claro"><i class="bi bi-file-earmark-excel"></i> Descarregar a lista</a>
        <button type="button" class="fr-btn" onclick="var p=document.getElementById('fr-subir'); p.hidden=!p.hidden; if(!p.hidden) p.querySelector('input[type=file]').focus();">
            <i class="bi bi-cloud-arrow-up-fill"></i> Subir lista em Excel
        </button>
    </div>
    @endif
    @if($aba === 'motoristas')
    <button type="button" class="fr-btn" data-bs-toggle="modal" data-bs-target="#modalMotorista" data-novo>
        <i class="bi bi-person-plus-fill"></i> Registar motorista
    </button>
    @endif
</div>
<nav class="fr-abas" aria-label="Frota e proprietários">
    <a href="{{ route('fuel.equipamentos') }}" class="fr-aba {{ $aba === 'frota' ? 'on' : '' }}" @if($aba === 'frota') aria-current="page" @endif>
        <i class="bi bi-truck"></i> Frota <small>{{ \App\Models\FuelEquipamento::count() }}</small>
    </a>
    <a href="{{ route('motoristas.index') }}" class="fr-aba {{ $aba === 'motoristas' ? 'on' : '' }}" @if($aba === 'motoristas') aria-current="page" @endif>
        <i class="bi bi-person-vcard"></i> Motoristas <small>{{ \App\Models\Motorista::count() }}</small>
    </a>
</nav>
