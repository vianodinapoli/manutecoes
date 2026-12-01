@php
    // Dados pré-processados para o JS — evita expressões PHP complexas dentro de scripts
    $tanquesParaPDF = $tanques->map(fn($t) => [
        'nome'  => $t->nome,
        'stock' => number_format($t->stock_atual, 0, ',', '.'),
        'pct'   => number_format($t->percentagem, 1),
    ])->values()->toArray();
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
<script src="{{ asset('vendor/chartjs/chart.umd.js') }}"></script>

<style>
    .kpi-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;padding:16px 20px;box-shadow:0 2px 8px rgba(0,0,0,.04);transition:transform .15s,box-shadow .15s;height:100%;position:relative;overflow:hidden}
    .kpi-card:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.08)}
    .kpi-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;border-radius:14px 0 0 14px}
    .kpi-card.green::before{background:#198754}.kpi-card.blue::before{background:#1a56db}.kpi-card.red::before{background:#dc3545}
    .kpi-card.teal::before{background:#0dcaf0}.kpi-card.gold::before{background:#fd7e14}.kpi-card.purple::before{background:#6f42c1}
    .kpi-label{font-size:.65rem;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:#adb5bd;margin-bottom:6px}
    .kpi-value{font-size:1.7rem;font-weight:800;line-height:1;margin-bottom:2px}
    .kpi-sub{font-size:.72rem;color:#adb5bd}
    .pedidos-badge{position:absolute;top:-9px;right:-9px;min-width:22px;height:22px;padding:0 6px;border-radius:11px;background:#dc3545;color:#fff;border:2px solid #f3f4f6;font-size:.68rem;font-weight:700;line-height:18px;text-align:center}
    .pedidos-badge.novo{animation:pedido-novo .5s 3}
    @keyframes pedido-novo{50%{transform:scale(1.35)}}
    .pedido{border:1px solid #e9ecef;border-left:4px solid #0d6efd;border-radius:10px;padding:12px 14px;margin-bottom:10px}
    .pedido-dados{display:flex;flex-wrap:wrap;gap:4px 14px;font-size:.8rem;color:#495057;margin-top:4px}
    .pedido-dados i{color:#adb5bd}
    .kpi-owner{position:relative;z-index:1;margin-top:6px;padding:2px 8px;border:1px solid #e9ecef;border-radius:6px;background:#f8f9fa;color:#495057;font-size:.68rem;font-weight:600;max-width:100%}
    .kpi-owner.apagar{color:#dc3545;border-color:#f8b8b8;background:#fff}
    .kpi-owner.falta{background:#fff3cd;border-color:#ffe08a;color:#856404}
    .kpi-icon{position:absolute;right:16px;top:50%;transform:translateY(-50%);font-size:2rem;opacity:.08}
    .panel-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .panel-title{font-size:.72rem;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#adb5bd;display:flex;align-items:center;gap:8px}
    .tank-visor{height:38px;background:#f1f3f5;border-radius:8px;border:1px solid #e9ecef;overflow:hidden;position:relative}
    .tank-level{height:100%;transition:width 1s ease-in-out;background:linear-gradient(90deg,#198754,#20c997)}
    .tank-level.low{background:linear-gradient(90deg,#dc3545,#ff6b6b)}
    .tank-text{position:absolute;width:100%;text-align:center;top:50%;transform:translateY(-50%);font-weight:700;color:#212529;font-size:.72rem}
    .filter-panel{background:#fff;border-radius:14px;border:1px solid #e9ecef;padding:18px 22px;margin-bottom:20px;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .filter-group{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
    .filter-item{display:flex;flex-direction:column;gap:4px}
    .filter-item label{font-size:.68rem;font-weight:600;letter-spacing:.8px;text-transform:uppercase;color:#6c757d}
    .filter-item select,.filter-item input{border:1px solid #dee2e6;border-radius:8px;padding:7px 11px;font-size:.82rem;color:#343a40;background:#f8f9fa;outline:none;transition:border-color .2s,box-shadow .2s;min-width:120px}
    .filter-item select:focus,.filter-item input:focus{border-color:#0d6efd;box-shadow:0 0 0 3px rgba(13,110,253,.1);background:#fff}
    .btn-filter{padding:8px 18px;border-radius:8px;font-size:.8rem;font-weight:600;cursor:pointer;border:none;display:inline-flex;align-items:center;gap:6px;transition:all .2s}
    .btn-filter-apply{background:#0d6efd;color:#fff}.btn-filter-apply:hover{background:#0b5ed7}
    .btn-filter-clear{background:#f1f3f5;color:#495057;border:1px solid #dee2e6}.btn-filter-clear:hover{background:#e9ecef}
    .btn-filter-pdf{background:#1a7a4a;color:#fff;border:none}.btn-filter-pdf:hover{background:#155f3a}
    .table-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    #fuelTable thead tr{background:#f8f9fa}
    #fuelTable thead th{font-size:.67rem;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#868e96;border-bottom:1px solid #e9ecef;padding:8px 12px;white-space:nowrap}
    #fuelTable tbody td{padding:7px 12px;vertical-align:middle;border-bottom:1px solid #f1f3f5;font-size:.82rem}
    #fuelTable tbody tr:hover{background:#f8fff8}
    #fuelTable tbody tr:last-child td{border-bottom:none}
    .tipo-badge{display:inline-flex;align-items:center;gap:4px;border-radius:6px;padding:2px 8px;font-size:.68rem;font-weight:700;white-space:nowrap}
    .tipo-badge.entrada{background:#e6f4ea;color:#198754;border:1px solid #a3d9b1}
    .tipo-badge.saida{background:#fce8e6;color:#dc3545;border:1px solid #f8b8b8}
    .action-btn{width:28px;height:28px;border-radius:7px;display:inline-flex;align-items:center;justify-content:center;font-size:.72rem;border:1px solid;transition:all .15s;text-decoration:none;cursor:pointer;background:transparent}
    .form-label-sm{font-size:.72rem;font-weight:600;letter-spacing:.5px;text-transform:uppercase;color:#6c757d;margin-bottom:4px}
    .form-control,.form-select{border-radius:8px;border:1px solid #dee2e6;font-size:.85rem;background:#f8f9fa}
    .form-control:focus,.form-select:focus{border-color:#0d6efd;box-shadow:0 0 0 3px rgba(13,110,253,.1);background:#fff}
    .saldo-section-title{font-size:.68rem;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:#6c757d;display:flex;align-items:center;gap:8px;padding:0 2px;margin-bottom:10px}
    .saldo-section-title::after{content:'';flex:1;height:1px;background:#e9ecef}
    .empresa-card{background:#fff;border-radius:12px;border:1px solid #e9ecef;box-shadow:0 1px 6px rgba(0,0,0,.05);padding:12px 14px;min-width:170px;max-width:210px;flex:1;position:relative;overflow:hidden;transition:transform .15s,box-shadow .15s}
    .empresa-card:hover{transform:translateY(-2px);box-shadow:0 6px 18px rgba(0,0,0,.1)}
    .empresa-card.zerada{opacity:.65;border-style:dashed}
    .empresa-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;border-radius:12px 0 0 12px;background:#dc3545}
    .empresa-card.zerada::before{background:#198754}
    .empresa-card-name{font-size:.65rem;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#495057;margin-bottom:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;padding-right:28px}
    .empresa-card-litros{font-family:'JetBrains Mono',monospace;font-size:1.35rem;font-weight:700;line-height:1;margin-bottom:2px}
    .empresa-card-litros.deve{color:#dc3545}
    .empresa-card-litros.quite{color:#198754}
    .empresa-card-label{font-size:.6rem;font-weight:600;text-transform:uppercase;letter-spacing:.8px;color:#adb5bd;margin-bottom:8px}
    .empresa-credor{display:flex;justify-content:space-between;gap:8px;font-size:.68rem;color:#495057;line-height:1.5}
    .empresa-credor span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .empresa-credor b{color:#dc3545;white-space:nowrap}
    .empresa-credor.pago b{color:#198754}
    .empresa-card-divider{height:1px;background:#f1f3f5;margin:8px 0}
    .empresa-card-stats{display:flex;gap:10px}
    .empresa-card-stat{display:flex;flex-direction:column;gap:1px}
    .empresa-card-stat-val{font-family:'JetBrains Mono',monospace;font-size:.72rem;font-weight:700;color:#343a40}
    .empresa-card-stat-lbl{font-size:.55rem;font-weight:600;text-transform:uppercase;letter-spacing:.6px;color:#adb5bd}
    .empresa-card-progress{height:4px;background:#f1f3f5;border-radius:4px;margin-top:8px;overflow:hidden}
    .empresa-card-progress-fill{height:100%;border-radius:4px;background:linear-gradient(90deg,#198754,#20c997);transition:width 1s ease}
    .btn-acertar{position:absolute;right:10px;top:10px;width:24px;height:24px;border-radius:6px;background:#fff0f0;border:1px solid #f8b8b8;color:#dc3545;font-size:.65rem;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:all .2s}
    .btn-acertar:hover{background:#dc3545;color:#fff;border-color:#dc3545;transform:scale(1.1)}
    .empresa-card.zerada .btn-acertar{background:#e6f4ea;border-color:#a3d9b1;color:#198754;pointer-events:none}
    .empresa-card-bar{position:absolute;bottom:0;left:4px;right:0;height:3px;background:#f1f3f5;border-radius:0 0 12px 0}
    .empresa-card-bar-fill{height:100%;background:#dc3545;border-radius:inherit;transition:width 1s ease}
    .empresa-card.zerada .empresa-card-bar-fill{background:#198754}
    .acerto-modal-header{background:linear-gradient(135deg,#1a1a2e,#0d3b2e);padding:18px 20px}
    .acerto-divida-display{background:#fce8e6;border:1px solid #f8b8b8;border-radius:10px;padding:12px 16px;margin-bottom:16px}
    .acerto-slider{width:100%;accent-color:#198754;height:6px;cursor:pointer}
    .acerto-preview{background:#e6f4ea;border:1px solid #a3d9b1;border-radius:8px;padding:10px 14px;margin-top:12px;display:none}
    .fuel-toast{position:fixed;bottom:24px;right:24px;z-index:9999;min-width:280px;border-radius:12px;padding:14px 18px;box-shadow:0 8px 32px rgba(0,0,0,.18);display:flex;align-items:center;gap:10px;font-size:.82rem;font-weight:600;transform:translateY(100px);opacity:0;transition:all .3s cubic-bezier(.34,1.56,.64,1)}
    .fuel-toast.show{transform:translateY(0);opacity:1}
    .fuel-toast.success{background:#fff;border-left:4px solid #198754;color:#1a1a2e}
    .fuel-toast.error{background:#fff;border-left:4px solid #dc3545;color:#1a1a2e}
    .confirm-overlay{position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:9999;display:flex;align-items:center;justify-content:center;opacity:0;pointer-events:none;transition:opacity .25s}
    .confirm-overlay.open{opacity:1;pointer-events:all}
    .confirm-box{background:#fff;border-radius:20px;max-width:400px;width:calc(100% - 32px);box-shadow:0 24px 64px rgba(0,0,0,.18);transform:scale(.93) translateY(10px);transition:transform .25s cubic-bezier(.34,1.56,.64,1);overflow:hidden}
    .confirm-overlay.open .confirm-box{transform:scale(1) translateY(0)}
    .confirm-header{background:#fef2f2;padding:28px 28px 20px;text-align:center;border-bottom:1px solid #fecaca}
    .confirm-icon{width:56px;height:56px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:#dc2626;margin:0 auto 14px}
    .confirm-title{font-size:1.05rem;font-weight:700;color:#1e293b;margin-bottom:6px}
    .confirm-sub{font-size:.82rem;color:#94a3b8;line-height:1.6}
    .confirm-body{padding:20px 28px 24px}
    .confirm-warning{display:flex;align-items:center;gap:8px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px 14px;font-size:.78rem;color:#92400e;margin-bottom:20px}
    .confirm-actions{display:flex;gap:10px}
    .confirm-actions button{flex:1;padding:11px;border-radius:10px;font-size:.82rem;font-weight:600;border:none;cursor:pointer;transition:all .15s;display:flex;align-items:center;justify-content:center;gap:6px}
    .btn-cancel-confirm{background:#f1f5f9;color:#475569}.btn-cancel-confirm:hover{background:#e2e8f0}
    .btn-delete-confirm{background:#dc2626;color:#fff;box-shadow:0 2px 8px rgba(220,38,38,.3)}.btn-delete-confirm:hover{background:#b91c1c}
    .btn-delete-confirm:disabled{background:#f87171;cursor:not-allowed;box-shadow:none}
    @media print{.no-print{display:none!important}}
    @media (max-width:767.98px){
        .page-actions{width:100%}
        .page-actions .btn{flex:1 1 auto}
        .filter-panel{padding:14px}
        .filter-item{flex:1 1 140px}
        .filter-item select,.filter-item input{width:100%;min-width:0}
        .filter-item select,.filter-item input,.form-control,.form-select{font-size:16px}
        .btn-filter{flex:1 1 auto;justify-content:center}
        .empresa-card{flex:1 1 calc(50% - 8px);min-width:140px;max-width:none}
    }
    @media (pointer:coarse){
        .action-btn,.btn-acertar{width:38px;height:38px}
        .empresa-card-name{padding-right:42px}
        .kpi-owner{min-height:36px}
        .btn-filter,.page-actions .btn{min-height:42px}
    }
</style>

<div class="container-fluid py-3 py-md-4 px-3 px-md-4">

    {{-- HEADER --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 no-print">
        <div>
            <h4 class="fw-bold text-dark mb-1"><i class="bi bi-fuel-pump-fill text-success me-2"></i>Gestão de Combustível</h4>
            <p class="text-muted small mb-0">Controlo de abastecimentos e stock de tanques</p>
        </div>
        <div class="d-flex flex-wrap gap-2 page-actions">
            <button class="btn btn-outline-dark btn-sm fw-bold px-3" onclick="window.print()"><i class="bi bi-printer me-1"></i> Imprimir</button>
            <button class="btn btn-outline-success btn-sm fw-bold px-3" data-bs-toggle="modal" data-bs-target="#modalTanque"><i class="bi bi-database-add me-1"></i> Novo Tanque</button>
            <button class="btn btn-outline-secondary btn-sm fw-bold px-3" data-bs-toggle="modal" data-bs-target="#modalHistorico"><i class="bi bi-clock-history me-1"></i> Histórico</button>
            <button class="btn btn-success btn-sm fw-bold px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalEntrada"><i class="bi bi-plus-lg me-1"></i> Atestar Tanque</button>
            <button type="button" class="btn btn-primary btn-sm fw-bold px-3 shadow-sm position-relative" id="btnPedidos" data-bs-toggle="modal" data-bs-target="#modalPedidos">
                <i class="bi bi-inbox-fill me-1"></i> Pedidos
                <span id="pedidosBadge" class="pedidos-badge" aria-live="polite" @if(!$pedidosPendentes) hidden @endif>{{ $pedidosPendentes }}</span>
            </button>
        </div>
    </div>

    {{-- KPI CARDS --}}
    <div class="row g-3 mb-3 no-print">
        @foreach($tanques as $i => $tanque)
        @php $colors=['green','blue','teal','gold','purple','red']; $icons=['fuel-pump-fill','droplet-fill','water','archive-fill','database-fill','fuel-pump']; @endphp
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card {{ $colors[$i%6] }}">
                <div class="kpi-label">{{ $tanque->nome }}</div>
                <div class="kpi-value" style="font-size:1.3rem;color:{{ $tanque->percentagem<15?'#dc3545':'#198754' }};">{{ number_format($tanque->percentagem,0) }}%</div>
                <div class="kpi-sub">{{ number_format($tanque->stock_atual,0,',','.') }}L disponíveis</div>
                <button type="button" class="kpi-owner {{ $tanque->owner ? '' : 'falta' }}" data-edit-tank
                        data-tank="{{ json_encode(['url' => route('fuel.tanks.update', $tanque), 'nome' => $tanque->nome, 'owner' => $tanque->owner, 'capacidade' => $tanque->capacidade]) }}"
                        title="Editar tanque">
                    <i class="bi bi-{{ $tanque->owner ? 'building' : 'exclamation-triangle-fill' }}"></i>
                    {{ $tanque->owner ?: 'Definir proprietário' }} <i class="bi bi-pencil"></i>
                </button>
                @hasanyrole('super-admin|gestor')
                <button type="button" class="kpi-owner apagar" data-apagar-tank="{{ $tanque->id }}" title="Apagar tanque" aria-label="Apagar o tanque {{ $tanque->nome }}">
                    <i class="bi bi-trash3"></i>
                </button>
                @endhasanyrole
                <i class="bi bi-{{ $icons[$i%6] }} kpi-icon"></i>
                <div style="position:absolute;bottom:0;left:4px;right:0;height:3px;background:#f1f3f5;border-radius:0 0 14px 0;">
                    <div style="height:100%;width:{{ max(0, min(100, $tanque->percentagem)) }}%;background:{{ $tanque->percentagem<15?'#dc3545':'#198754' }};border-radius:inherit;transition:width 1s;"></div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    {{-- SALDOS POR EMPRESA --}}
    @if(count($saldosEmpresas) > 0)
    <div class="mb-3 no-print">
        <div class="saldo-section-title">
            <i class="bi bi-building text-danger"></i>
            Saldo Devedor por Empresa
            <span style="font-size:.6rem;color:#adb5bd;font-weight:400;text-transform:none;letter-spacing:0;">— clique em ↺ para registar devolução</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @php $maxDivida = collect($saldosEmpresas)->max('saidas') ?: 1; @endphp
            @foreach($saldosEmpresas as $dados)
            @php
                $empresa   = $dados['empresa'];
                $zerada    = $dados['divida'] == 0;
                $pctAcerto = $dados['saidas'] > 0 ? min(100, ($dados['acertado'] / $dados['saidas']) * 100) : 0;
                $pctBar    = min(100, ($dados['saidas'] / $maxDivida) * 100);
            @endphp
            <div class="empresa-card {{ $zerada ? 'zerada' : '' }}">
                <button class="btn-acertar"
                    @if(!$zerada) onclick="abrirModalAcerto({{ json_encode($empresa) }}, {{ json_encode(collect($dados['credores'])->where('divida', '>', 0)->values()) }})" @endif
                    title="{{ $zerada ? 'Dívida liquidada' : 'Registar devolução' }}"
                    {{ $zerada ? 'disabled' : '' }}>
                    <i class="bi bi-{{ $zerada ? 'check-lg' : 'arrow-counterclockwise' }}"></i>
                </button>
                <div class="empresa-card-name">{{ $empresa }}</div>
                <div class="empresa-card-litros {{ $zerada ? 'quite' : 'deve' }}">
                    {{ $zerada ? '0L' : number_format($dados['divida'],0,',','.').'L' }}
                </div>
                <div class="empresa-card-label">{{ $zerada ? '✓ quite' : 'em dívida' }}</div>
                @foreach($dados['credores'] as $c)
                <div class="empresa-credor {{ $c['divida'] > 0 ? '' : 'pago' }}">
                    <span>a {{ $c['nome'] }}</span>
                    <b>{{ $c['divida'] > 0 ? number_format($c['divida'],0,',','.').'L' : '✓' }}</b>
                </div>
                @endforeach
                @if($dados['acertado'] > 0)
                <div class="empresa-card-progress">
                    <div class="empresa-card-progress-fill" style="width:{{ $pctAcerto }}%;"></div>
                </div>
                <div style="font-size:.58rem;color:#198754;margin-top:3px;font-weight:600;">
                    {{ number_format($dados['acertado'],0,',','.') }}L já devolvidos ({{ number_format($pctAcerto,0) }}%)
                </div>
                @endif
                <div class="empresa-card-divider"></div>
                <div class="empresa-card-stats">
                    <div class="empresa-card-stat">
                        <div class="empresa-card-stat-val">{{ number_format($dados['saidas'],0,',','.') }}L</div>
                        <div class="empresa-card-stat-lbl">Total retirado</div>
                    </div>
                    <div class="empresa-card-stat">
                        <div class="empresa-card-stat-val">{{ $dados['movimentos'] }}x</div>
                        <div class="empresa-card-stat-lbl">Abastec.</div>
                    </div>
                </div>
                <div class="empresa-card-bar">
                    <div class="empresa-card-bar-fill" style="width:{{ $pctBar }}%;"></div>
                </div>
            </div>
            @endforeach

            @php $totalDivida = collect($saldosEmpresas)->sum('divida'); $totalAcertado = collect($saldosEmpresas)->sum('acertado'); @endphp
            <div style="background:linear-gradient(135deg,#1a1a2e,#0d3b2e);border-radius:12px;padding:12px 14px;min-width:150px;max-width:180px;flex:1;display:flex;flex-direction:column;justify-content:center;position:relative;overflow:hidden;">
                <div style="position:absolute;right:-10px;bottom:-10px;font-size:3rem;opacity:.06;color:#fff;">⛽</div>
                <div style="font-size:.6rem;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:rgba(255,255,255,.5);margin-bottom:6px;">Dívida Total</div>
                <div style="font-family:'JetBrains Mono',monospace;font-size:1.4rem;font-weight:700;color:#fff;line-height:1;">{{ number_format($totalDivida,0,',','.') }}L</div>
                <div style="font-size:.6rem;color:rgba(255,255,255,.4);margin-top:2px;">{{ count($saldosEmpresas) }} empresa(s)</div>
                <div style="height:1px;background:rgba(255,255,255,.1);margin:8px 0;"></div>
                @if($totalAcertado > 0)
                <div style="font-size:.6rem;color:#62c48e;font-weight:600;">✓ {{ number_format($totalAcertado,0,',','.') }}L já devolvidos</div>
                @endif
                <div style="font-size:.6rem;color:rgba(255,255,255,.5);margin-top:4px;">Stock actual:</div>
                <div style="font-family:'JetBrains Mono',monospace;font-size:.85rem;font-weight:700;color:#62c48e;">{{ number_format($tanques->sum('stock_atual'),0,',','.') }}L</div>
            </div>
        </div>
    </div>
    @endif

    {{-- PAINEL PRINCIPAL --}}
    <div class="row g-3 mb-3 no-print">
        <div class="col-lg-7">
            <div class="panel-card p-3 p-md-4 h-100">
                <div class="panel-title mb-3"><i class="bi bi-fuel-pump text-success"></i> Registar Abastecimento</div>
                <form action="{{ route('fuel.store') }}" method="POST">
                    @csrf
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label-sm">Tanque de Origem</label>
                            <select name="tank_id" class="form-select" required>
                                <option value="" disabled selected>Escolha o tanque...</option>
                                @foreach($tanques as $tanque)
                                <option value="{{ $tanque->id }}" @selected(old('plate') && old('tank_id') == $tanque->id)>{{ $tanque->nome }} ({{ number_format($tanque->stock_atual,0) }}L)</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-sm">Data</label>
                            <input type="date" name="date" class="form-control" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-sm">Viatura</label>
                            <input type="text" name="plate" class="form-control" id="sd_plate" list="equipamentos-list" maxlength="50" autocomplete="off" placeholder="Matrícula ou ID" value="{{ old('plate') }}" required>
                            <datalist id="equipamentos-list">@foreach($equipamentos as $e)<option value="{{ $e['matricula'] }}">@endforeach</datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm">Contador Inicial</label>
                            <input type="number" name="start_counter" id="ci" class="form-control" min="0" step="any" oninput="calc()" value="{{ old('start_counter') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm">Contador Final</label>
                            <input type="number" name="end_counter" id="cf" class="form-control" min="0" step="any" oninput="calc()" value="{{ old('end_counter') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm" style="color:#198754;">Total (L)</label>
                            <input type="number" id="qty" name="quantity" class="form-control fw-bold" style="border-color:#a3d9b1;color:#198754;background:#f0fdf4;" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm">Empresa</label>
                            <input type="text" name="company" list="empresas-list" class="form-control" placeholder="Selecione ou digite..." value="{{ old('company') }}">
                            <datalist id="empresas-list">
                                <option value="Fem">
                                <option value="Bymoze">
                                <option value="Nitro">
                                <option value="Bomba Móvel">
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm">Operador</label>
                            <input type="text" name="operator" class="form-control" value="{{ old('operator') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm">Motorista</label>
                            <input type="text" name="driver" class="form-control" value="{{ old('driver') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm" for="sd_tipo">Equipamento</label>
                            <select name="tipo" id="sd_tipo" class="form-select" required>
                                <option value="">Escolha...</option>
                                @foreach(\App\Models\FuelEquipamento::TIPOS as $k => $rotulo)
                                <option value="{{ $k }}" @selected(old('tipo') === $k)>{{ $rotulo }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm" for="sd_leitura_tipo">Leitura</label>
                            <select name="leitura_tipo" id="sd_leitura_tipo" class="form-select" required>
                                <option value="km" @selected(old('leitura_tipo', 'km') === 'km')>Km</option>
                                <option value="horimetro" @selected(old('leitura_tipo') === 'horimetro')>Horímetro (horas)</option>
                                <option value="nenhuma" @selected(old('leitura_tipo') === 'nenhuma')>Sem leitura</option>
                            </select>
                        </div>
                        <div class="col-md-4" id="sd_com_leitura">
                            <label class="form-label-sm" for="sd_leitura" id="sd_leitura_lbl">Km actual</label>
                            <input type="number" name="leitura" id="sd_leitura" class="form-control" min="0" step="0.1" value="{{ old('leitura') }}" required>
                        </div>
                        <div class="col-md-4" id="sd_sem_leitura" hidden>
                            <label class="form-label-sm" for="sd_porque">Porque não há leitura?</label>
                            <input type="text" name="sem_leitura" id="sd_porque" class="form-control" minlength="5" maxlength="150" placeholder="Ex.: conta-km avariado" value="{{ old('sem_leitura') }}" disabled>
                        </div>
                        <div class="col-12" id="sd_dica" style="font-size:.76rem;" aria-live="polite" hidden></div>
                        <div class="col-md-5">
                            <label class="form-label-sm" for="sd_destino">Destino</label>
                            <input type="text" name="destino" id="sd_destino" class="form-control" list="destinos-list" maxlength="100" autocomplete="off" placeholder="Ex.: Tete" value="{{ old('destino') }}">
                            <datalist id="destinos-list">@foreach($destinos as $d)<option value="{{ $d }}">@endforeach</datalist>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label-sm">Nota</label>
                            <input type="text" name="notes" class="form-control" maxlength="255" placeholder="Opcional" value="{{ old('notes') }}">
                        </div>
                        <div class="col-12 text-end pt-1">
                            <button type="submit" class="btn btn-success px-4 fw-bold shadow-sm" style="border-radius:8px;">
                                <i class="bi bi-check-circle me-1"></i> Confirmar Saída
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="panel-card p-3 h-100">
                <div class="panel-title mb-3"><i class="bi bi-bar-chart-fill" style="color:#0dcaf0;"></i> Níveis de Stock</div>
                <div style="overflow-y:auto;max-height:260px;">
                    @foreach($tanques as $tanque)
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="fw-semibold" style="font-size:.78rem;">{{ $tanque->nome }}</span>
                            <span style="font-size:.72rem;font-weight:700;color:{{ $tanque->percentagem<15?'#dc3545':'#198754' }};">{{ number_format($tanque->percentagem,1) }}%</span>
                        </div>
                        <div class="tank-visor">
                            <div class="tank-level {{ $tanque->percentagem<15?'low':'' }}" style="width:{{ max(0, min(100, $tanque->percentagem)) }}%;"></div>
                            <div class="tank-text">{{ number_format($tanque->stock_atual,0,',','.') }}L / {{ number_format($tanque->capacidade,0,',','.') }}L</div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- GRÁFICO --}}
    <div class="panel-card p-3 p-md-4 mb-3 no-print">
        <div class="panel-title mb-3"><i class="bi bi-graph-up text-primary"></i> Consumo Diário por Empresa (L)</div>
        <div style="height:260px;position:relative;"><canvas id="consumptionChart"></canvas></div>
    </div>

    {{-- FILTROS --}}
    <div class="filter-panel no-print">
        <div class="panel-title mb-3"><i class="bi bi-funnel-fill"></i> Filtros</div>
        <form action="{{ route('fuel.index') }}" method="GET">
            <div class="filter-group">
                <div class="filter-item">
                    <label>Data Início</label>
                    <input type="date" name="from_date" id="js_from" value="{{ $filtros['from_date'] }}">
                </div>
                <div class="filter-item">
                    <label>Data Fim</label>
                    <input type="date" name="to_date" id="js_to" value="{{ $filtros['to_date'] }}">
                </div>
                <div class="filter-item">
                    <label>Tanque</label>
                    <select name="filter_tank_id" id="js_tank">
                        <option value="">Todos</option>
                        @foreach($tanquesFiltro as $t)
                        <option value="{{ $t->id }}" {{ request('filter_tank_id')==$t->id?'selected':'' }}>{{ $t->nome }}{{ $t->deleted_at ? ' (apagado)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-item">
                    <label>Procurar</label>
                    <input type="search" name="q" value="{{ $filtros['q'] }}" maxlength="100" placeholder="Matrícula, empresa, motorista...">
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-end">
                    <button type="submit" class="btn-filter btn-filter-apply"><i class="bi bi-search"></i> Filtrar</button>
                    <a href="{{ route('fuel.index') }}" class="btn-filter btn-filter-clear"><i class="bi bi-x-lg"></i> Limpar</a>
                    <button type="button" class="btn-filter btn-filter-pdf" onclick="gerarRelatorioPDF()">
                        <i class="bi bi-file-earmark-arrow-down"></i> Exportar PDF
                    </button>
                    <a href="{{ route('fuel.export.excel', request()->query()) }}" class="btn-filter btn-filter-clear">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </a>
                </div>
            </div>
        </form>

        @if($filtros['from_date'] || $filtros['to_date'] || $filtros['company'] || $filtros['filter_tank_id'] || $filtros['q'] !== '')
        <div class="d-flex flex-wrap align-items-center gap-3 mt-3 pt-3 border-top">
            <span style="font-size:.72rem;color:#6c757d;font-weight:600;">RESUMO:</span>
            <span style="font-size:.72rem;">{{ $contagemRegistos }} registos</span>
            <span class="tipo-badge saida"><i class="bi bi-arrow-down-circle-fill"></i> Saídas: {{ number_format($totalConsumidoFiltro,0) }}L</span>
            <span class="tipo-badge entrada"><i class="bi bi-arrow-up-circle-fill"></i> Entradas: {{ number_format($totalEntradaFiltro,0) }}L</span>
        </div>
        @endif
    </div>

    {{-- TABELA --}}
    <div class="table-card">
        @php
            $ordenarUrl = fn ($col) => request()->fullUrlWithQuery(['ordem' => $col, 'page' => null,
                'dir' => $filtros['ordem'] === $col && $filtros['dir'] === 'desc' ? 'asc' : 'desc']);
            $seta = fn ($col) => $filtros['ordem'] === $col ? ($filtros['dir'] === 'desc' ? '▼' : '▲') : '';
        @endphp
        <div class="p-3">
            <div class="table-responsive">
            <table id="fuelTable" class="table table-hover align-middle mb-0 w-100">
                <thead>
                    <tr>
                        <th><a href="{{ $ordenarUrl('date') }}" class="text-reset text-decoration-none">DATA {{ $seta('date') }}</a></th><th>TIPO</th><th>TANQUE</th><th>IDENTIFICAÇÃO</th>
                        <th class="text-center">CONTADORES</th><th class="text-end"><a href="{{ $ordenarUrl('quantity') }}" class="text-reset text-decoration-none">QUANTIDADE {{ $seta('quantity') }}</a></th>
                        <th>OPERADOR / MOTORISTA</th><th class="text-center no-print">AÇÕES</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($movimentos as $item)
                <tr>
                    <td><span class="fw-bold text-dark" style="font-size:.8rem;">{{ date('d/m/Y', strtotime($item->date)) }}</span></td>
                    <td>
                        <span class="tipo-badge {{ $item->tipo == 'ENTRADA' ? 'entrada' : 'saida' }}">
                            <i class="bi bi-{{ $item->tipo == 'ENTRADA' ? 'arrow-up-circle-fill' : 'arrow-down-circle-fill' }}"></i>
                            {{ $item->tipo }}
                        </span>
                    </td>
                    <td><span class="fw-semibold" style="font-size:.8rem;">{{ $item->tanque_nome }}</span></td>
                    <td>
                        <span style="font-size:.8rem;font-weight:600;">{{ $item->ident }}</span><br>
                        <span class="text-muted" style="font-size:.7rem;">{{ $item->company }}</span>
                        @if(isset($item->km))
                        <br><span class="text-muted" style="font-size:.7rem;"><i class="bi bi-speedometer2"></i> {{ number_format($item->km,0,',','.') }} km</span>
                        @endif
                        @if(isset($item->horimetro))
                        <br><span class="text-muted" style="font-size:.7rem;"><i class="bi bi-clock-history"></i> {{ number_format($item->horimetro,1,',','.') }} h</span>
                        @endif
                        @if(!empty($item->destino))
                        <br><span class="text-muted" style="font-size:.7rem;"><i class="bi bi-geo-alt"></i> {{ $item->destino }}</span>
                        @endif
                        @if(!empty($item->notes))
                        <br><span class="text-muted fst-italic" style="font-size:.7rem;"><i class="bi bi-chat-left-text"></i> {{ $item->notes }}</span>
                        @endif
                    </td>
                    <td class="text-center" style="font-size:.78rem;">
                        @if($item->start_counter !== null)
                            <span class="badge bg-light text-dark border" style="font-size:.68rem;font-weight:600;">
                                {{ number_format($item->start_counter,0) }} → {{ number_format($item->end_counter,0) }}
                            </span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <span class="fw-bold" style="font-size:.85rem;color:{{ $item->tipo == 'ENTRADA' ? '#198754' : '#dc3545' }};">
                            {{ $item->tipo == 'ENTRADA' ? '+' : '-' }}{{ number_format($item->quantity,0) }}L
                        </span>
                    </td>
                    <td>
                        <span style="font-size:.75rem;">
                            @if($item->operator)<i class="bi bi-person-fill text-muted me-1"></i>{{ $item->operator }}<br>@endif
                            @if($item->driver)<i class="bi bi-truck text-muted me-1"></i>{{ $item->driver }}@endif
                        </span>
                    </td>
                    <td class="text-center no-print">
                        <div class="d-flex justify-content-center gap-1">
                            <button type="button" class="action-btn text-primary border-primary border-opacity-25 btn-edit"
                                data-id="{{ $item->id }}" data-tipo="{{ $item->tipo }}" title="Editar">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button type="button" class="action-btn text-danger border-danger border-opacity-25 btn-delete"
                                data-id="{{ $item->id }}"
                                data-tipo="{{ $item->tipo }}"
                                data-label="{{ $item->tipo }} — {{ $item->ident }} ({{ date('d/m/Y', strtotime($item->date)) }})"
                                data-url="{{ $item->tipo == 'ENTRADA' ? route('fuel.entry.destroy', $item->id) : route('fuel.log.destroy', $item->id) }}"
                                title="Eliminar">
                                <i class="bi bi-trash3"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-4">Sem movimentos para estes filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 no-print">
                <span class="text-muted" style="font-size:.75rem;">
                    {{ $movimentos->firstItem() ?? 0 }}–{{ $movimentos->lastItem() ?? 0 }} de {{ number_format($movimentos->total(),0,',','.') }} movimentos
                </span>
                <div class="overflow-auto">{{ $movimentos->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
            </div>
        </div>
    </div>
</div>

{{-- MODAL: Confirmar eliminação --}}
<div class="confirm-overlay" id="confirmOverlay">
    <div class="confirm-box">
        <div class="confirm-header">
            <div class="confirm-icon"><i class="bi bi-trash3-fill"></i></div>
            <div class="confirm-title">Eliminar registo?</div>
            <div class="confirm-sub">Tens a certeza que queres eliminar<br><strong id="confirmLabel"></strong>?</div>
        </div>
        <div class="confirm-body">
            <div class="confirm-warning"><i class="bi bi-exclamation-triangle-fill"></i> Esta acção afecta o stock do tanque e não pode ser desfeita.</div>
            <div class="confirm-actions">
                <button class="btn-cancel-confirm" onclick="closeConfirm()"><i class="bi bi-x-lg"></i> Cancelar</button>
                <button class="btn-delete-confirm" id="confirmOkBtn"><i class="bi bi-trash3"></i> Eliminar</button>
            </div>
        </div>
    </div>
</div>

{{-- MODAL: Novo Tanque --}}
<div class="modal fade" id="modalTanque" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0" style="background:linear-gradient(135deg,#1a1a2e,#0d3b2e);">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-database-add me-2"></i>Novo Tanque</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('fuel.tanks.store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label-sm">Nome do Tanque <span style="color:#dc3545;">*</span></label>
                        <input type="text" name="nome" class="form-control" placeholder="Ex: Tanque 1 — Gasóleo" maxlength="100" value="{{ old('nome') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm">Proprietário (Empresa) <span style="color:#dc3545;">*</span></label>
                        <input type="text" name="owner" list="owners-list" class="form-control" placeholder="Selecione ou digite..." maxlength="100" value="{{ old('owner') }}" required>
                        <datalist id="owners-list">
                            @foreach($tanques->pluck('owner')->filter()->unique() as $o)
                            <option value="{{ $o }}">
                            @endforeach
                        </datalist>
                        <div style="font-size:.65rem;color:#6c757d;margin-top:4px;"><i class="bi bi-info-circle me-1"></i>Saídas para uma empresa diferente do proprietário contam como dívida.</div>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label-sm">Capacidade (L) <span style="color:#dc3545;">*</span></label>
                            <input type="number" name="capacidade" id="novo_tanque_cap" class="form-control" placeholder="Ex: 20000" min="1" step="any" value="{{ old('capacidade') }}" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label-sm">Stock Actual (L)</label>
                            <input type="number" name="stock_atual" id="novo_tanque_stock" class="form-control" placeholder="0" min="0" step="any" value="{{ old('stock_atual') }}">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-light btn-sm px-4" style="border-radius:8px;" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-bold px-4" style="border-radius:8px;"><i class="bi bi-check-circle me-1"></i> Guardar Tanque</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Editar Tanque --}}
<div class="modal fade" id="modalEditarTanque" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0" style="background:#1a56db;">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-pencil-square me-2"></i>Editar Tanque</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form method="POST" id="formEditarTanque">
                @csrf @method('PUT')
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label-sm" for="edit_tank_nome">Nome do Tanque</label>
                        <input type="text" name="nome" id="edit_tank_nome" class="form-control" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label-sm" for="edit_tank_owner">Proprietário (Empresa)</label>
                        <input type="text" name="owner" id="edit_tank_owner" list="owners-list" class="form-control" maxlength="100" required>
                        <div style="font-size:.65rem;color:#6c757d;margin-top:4px;"><i class="bi bi-info-circle me-1"></i>Saídas para outra empresa contam como dívida, incluindo as já registadas.</div>
                    </div>
                    <div>
                        <label class="form-label-sm" for="edit_tank_cap">Capacidade (L)</label>
                        <input type="number" name="capacidade" id="edit_tank_cap" class="form-control" min="1" step="any" required>
                    </div>
                    <div class="mt-3" id="edit_tank_just_wrap" style="display:none;">
                        <label class="form-label-sm" for="edit_tank_just">Justificação da mudança de proprietário <span style="color:#dc3545;">*</span></label>
                        <textarea name="justificacao" id="edit_tank_just" class="form-control" rows="2" minlength="10" maxlength="500" placeholder="As dívidas deste tanque vão ser refeitas. Porquê?"></textarea>
                    </div>
                    <div class="alert alert-danger py-2 mt-3 mb-0" id="edit_tank_erro" style="display:none;font-size:.78rem;"></div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-light btn-sm px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4"><i class="bi bi-check-circle me-1"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Apagar Tanque --}}
<div class="modal fade" id="modalApagarTanque" tabindex="-1" aria-labelledby="apagarTitulo">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0" style="background:#b91c1c;">
                <h6 class="modal-title fw-bold text-white" id="apagarTitulo"><i class="bi bi-trash3 me-2"></i>Apagar <span id="apagar_nome"></span></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form id="formApagarTanque">
                @csrf @method('DELETE')
                <input type="hidden" name="stock_visto" id="apagar_stock_visto">
                <div class="modal-body p-4">
                    <div id="apagar_avisos"></div>
                    <div id="apagar_destino" class="mb-3" style="display:none;">
                        <div class="form-label-sm">O que acontece ao combustível? <span style="color:#dc3545;">*</span></div>
                        <label class="d-flex align-items-center gap-2 py-1" style="font-size:.85rem;">
                            <input type="radio" name="destino" value="transferir"> Passa para outro tanque
                        </label>
                        <select name="destino_id" id="apagar_destino_id" class="form-select my-1" style="display:none;" aria-label="Tanque que recebe"></select>
                        <label class="d-flex align-items-center gap-2 py-1" style="font-size:.85rem;">
                            <input type="radio" name="destino" value="baixa"> Dar como baixa (perdido, vendido, stock errado...)
                        </label>
                    </div>
                    <label class="form-label-sm" for="apagar_just">Justificação <span id="apagar_obrig" style="color:#dc3545;">*</span></label>
                    <textarea name="justificacao" id="apagar_just" class="form-control" rows="3" maxlength="500"></textarea>
                    <div style="font-size:.68rem;color:#6c757d;margin-top:8px;">
                        <i class="bi bi-info-circle me-1"></i>Fica registado em nome de <b>{{ auth()->user()->name }}</b>. Os movimentos e as dívidas mantêm-se, e o tanque pode ser reactivado no Histórico.
                    </div>
                    <div class="alert alert-danger py-2 mt-3 mb-0" id="apagar_erro" style="display:none;font-size:.78rem;"></div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-light btn-sm px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger fw-bold px-4"><i class="bi bi-trash3 me-1"></i> Apagar tanque</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Pedidos de combustível (carregado ao abrir) --}}
<div class="modal fade" id="modalPedidos" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0" style="background:#0d6efd;">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-inbox-fill me-2"></i>Pedidos de combustível</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-3 p-md-4" id="pedidosCorpo"></div>
        </div>
    </div>
</div>

{{-- MODAL: Histórico dos tanques (carregado ao abrir) --}}
<div class="modal fade" id="modalHistorico" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0" style="background:#1e293b;">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-clock-history me-2"></i>Histórico do combustível</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <ul class="nav nav-pills gap-2 mb-3" id="historicoTabs">
                    <li class="nav-item"><button type="button" class="nav-link active" data-hist="pedidos"><i class="bi bi-inbox-fill me-1"></i>Pedidos</button></li>
                    <li class="nav-item"><button type="button" class="nav-link" data-hist="tanques"><i class="bi bi-database me-1"></i>Tanques</button></li>
                </ul>
                <div id="historicoCorpo"></div>
            </div>
        </div>
    </div>
</div>

{{-- MODAL: Registar Devolução --}}
<div class="modal fade" id="modalAcerto" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header acerto-modal-header border-0">
                <div>
                    <h6 class="modal-title fw-bold text-white mb-0"><i class="bi bi-arrow-counterclockwise me-2"></i>Registar Devolução</h6>
                    <div id="acerto-empresa-sub" style="font-size:.65rem;color:rgba(255,255,255,.5);letter-spacing:1px;text-transform:uppercase;margin-top:2px;"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="acerto-divida-display">
                    <div style="font-size:.62rem;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#adb5bd;margin-bottom:4px;">Dívida a <span id="acerto-credor"></span></div>
                    <div style="display:flex;align-items:baseline;gap:6px;">
                        <span id="acerto-divida-valor" style="font-family:'JetBrains Mono',monospace;font-size:1.6rem;font-weight:700;color:#dc3545;"></span>
                        <span style="font-size:.75rem;color:#adb5bd;">litros</span>
                    </div>
                </div>
                <input type="hidden" id="acerto-company-input">
                <div class="mb-3">
                    <label class="form-label-sm">Tanque de Destino <span style="color:#dc3545;">*</span></label>
                    <select id="acerto-tank-select" class="form-select" onchange="escolherTanqueAcerto()" required></select>
                    <div style="font-size:.65rem;color:#6c757d;margin-top:4px;"><i class="bi bi-info-circle me-1"></i>O combustível entra neste tanque e abate a dívida ao dono dele</div>
                </div>
                <div class="mb-3">
                    <label class="form-label-sm">Data da Devolução <span style="color:#dc3545;">*</span></label>
                    <input type="date" id="acerto-date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="mb-2">
                    <label class="form-label-sm">Quantidade a Devolver (L) <span style="color:#dc3545;">*</span></label>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input type="number" id="acerto-qty-input" class="form-control" placeholder="0" min="1" style="max-width:110px;" oninput="syncSlider()">
                        <input type="range" id="acerto-qty-slider" class="acerto-slider flex-1" min="1" max="100" value="0" oninput="syncInput()">
                    </div>
                    <div style="display:flex;gap:6px;margin-top:8px;">
                        <button type="button" class="btn btn-sm btn-outline-secondary" style="font-size:.7rem;border-radius:6px;" onclick="setAcertoPct(25)">25%</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" style="font-size:.7rem;border-radius:6px;" onclick="setAcertoPct(50)">50%</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" style="font-size:.7rem;border-radius:6px;" onclick="setAcertoPct(75)">75%</button>
                        <button type="button" class="btn btn-sm btn-success" style="font-size:.7rem;border-radius:6px;" onclick="setAcertoPct(100)">Zerar Dívida</button>
                    </div>
                </div>
                <div class="acerto-preview" id="acerto-preview">
                    <div style="font-size:.62rem;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#198754;margin-bottom:4px;">Saldo após devolução</div>
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <div>
                            <span id="preview-restante" style="font-family:'JetBrains Mono',monospace;font-size:1.1rem;font-weight:700;color:#198754;"></span>
                            <span style="font-size:.72rem;color:#6c757d;"> restantes</span>
                        </div>
                        <div id="preview-quite-badge" style="display:none;background:#198754;color:#fff;border-radius:6px;padding:3px 10px;font-size:.65rem;font-weight:700;letter-spacing:1px;">✓ QUITE</div>
                    </div>
                </div>
                <div class="mt-3">
                    <label class="form-label-sm">Observação (opcional)</label>
                    <input type="text" id="acerto-notes" class="form-control" placeholder="Ex: Devolução referente a Março...">
                </div>
            </div>
            <div class="modal-footer border-0 bg-light">
                <button type="button" class="btn btn-light btn-sm px-4" style="border-radius:8px;" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success fw-bold px-4" style="border-radius:8px;" onclick="submeterAcerto()">
                    <i class="bi bi-check-circle me-1"></i> Confirmar Devolução
                </button>
            </div>
        </div>
    </div>
</div>

{{-- MODAL: Atestar Tanque --}}
<div class="modal fade" id="modalEntrada" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header bg-success text-white border-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-truck me-2"></i><span id="entradaTitulo">Nova Entrada de Cisterna</span></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="{{ route('fuel.storeEntry') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label-sm">Tanque de Destino</label>
                        <select name="tank_id" class="form-select" required>
                            @foreach($tanques as $tanque)
                            <option value="{{ $tanque->id }}">{{ $tanque->nome }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label-sm">Data</label>
                            <input type="date" name="date" class="form-control" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label-sm">Litros Recebidos</label>
                            <input type="number" name="quantity" class="form-control" placeholder="Ex: 5000" required>
                        </div>
                    </div>
                    <div>
                        <label class="form-label-sm">Fornecedor / Guia</label>
                        <input type="text" name="supplier" class="form-control" placeholder="Ex: Petromoc / Guia 001">
                    </div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-light btn-sm px-4" style="border-radius:8px;" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success fw-bold px-4" style="border-radius:8px;"><i class="bi bi-check-circle me-1"></i> Confirmar Entrada</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL: Editar Abastecimento --}}
<div class="modal fade" id="editLogModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header border-0" style="background:#1a56db;">
                <h6 class="modal-title fw-bold text-white"><i class="bi bi-pencil-square me-2"></i>Editar Abastecimento</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="editLogForm">
                @csrf
                @method('PUT')
                <input type="hidden" id="edit_log_id">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label-sm">Viatura / Placa</label>
                        <input type="text" name="plate" id="edit_plate" class="form-control" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label-sm">Contador Inicial</label>
                            <input type="number" name="start_counter" id="edit_start" class="form-control" min="0" step="any" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label-sm">Contador Final</label>
                            <input type="number" name="end_counter" id="edit_end" class="form-control" min="0" step="any" required>
                        </div>
                    </div>
                    <div>
                        <label class="form-label-sm">Empresa</label>
                        <input type="text" name="company" id="edit_company" list="empresas-list" class="form-control">
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-6">
                            <label class="form-label-sm">Km</label>
                            <input type="number" name="km" id="edit_km" class="form-control" min="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label-sm">Horímetro</label>
                            <input type="number" name="horimetro" id="edit_horimetro" class="form-control" min="0" step="0.1">
                        </div>
                        <div class="col-12">
                            <label class="form-label-sm">Destino</label>
                            <input type="text" name="destino" id="edit_destino" class="form-control" list="destinos-list" maxlength="100">
                        </div>
                        <div class="col-12">
                            <label class="form-label-sm">Nota</label>
                            <input type="text" name="notes" id="edit_notes" class="form-control" maxlength="255">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-light btn-sm px-4" style="border-radius:8px;" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" style="border-radius:8px;"><i class="bi bi-check-circle me-1"></i> Guardar Alterações</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="fuelToast" class="fuel-toast">
    <i id="fuelToastIcon" class="bi bi-check-circle-fill" style="font-size:1.1rem;"></i>
    <span id="fuelToastMsg"></span>
</div>

<script>
var _deleteUrl = null;
var APAGAR_TANQUE = @js($apagarTanque);

// Mudar um dono já definido refaz as dívidas: pede justificação
function pedirJustificacaoDono(){
    var antes = chaveEmpresa($('#formEditarTanque').data('dono')), agora = chaveEmpresa($('#edit_tank_owner').val());
    var muda = antes !== '' && agora !== antes;
    $('#edit_tank_just_wrap').toggle(muda);
    $('#edit_tank_just').prop('required', muda);
}

// Envia um formulário por AJAX; os erros aparecem dentro do próprio modal
function enviarNoModal(form, url, caixaErro){
    var btn = $(form).find('[type=submit]').prop('disabled', true);
    $(caixaErro).hide();
    $.ajax({
        url: url, type: 'POST', data: $(form).serialize(), headers: { Accept: 'application/json' },
        success: function(){ window.location.reload(); },
        error: function(xhr){
            btn.prop('disabled', false);
            var e = xhr.responseJSON && xhr.responseJSON.errors;
            $(caixaErro).text(e ? Object.values(e).flat().join(' ') : mensagemErro(xhr, 'Não foi possível guardar. Tenta novamente.')).show();
        }
    });
}

function abrirApagarTanque(id){
    var t = APAGAR_TANQUE[id], f = document.getElementById('formApagarTanque');
    f.reset();
    $('#apagar_erro').hide();
    f.dataset.url = t.url;
    $('#apagar_nome').text(t.nome);
    $('#apagar_stock_visto').val(t.stock);
    var L = function(n){ return Number(n).toLocaleString('pt-PT') + 'L'; };

    var avisos = $('#apagar_avisos').empty();
    function aviso(cor, txt){ $('<div class="alert py-2 mb-2" style="font-size:.8rem;"></div>').addClass('alert-' + cor).text(txt).appendTo(avisos); }
    if (t.stock > 0) aviso('warning', 'Este tanque ainda tem ' + L(t.stock) + ' de combustível.');
    if (t.stock < 0) aviso('warning', 'Este tanque está negativo (' + L(t.stock) + '): há um erro por explicar.');
    if (t.divida > 0) aviso('warning', 'Ainda devem ' + L(t.divida) + ' a ' + t.owner + ' e este é o único tanque dele: sem ele não há onde devolver.');
    if (!avisos.children().length) aviso('success', 'Tanque vazio e sem dívidas por devolver. A justificação é opcional.');
    if (t.movimentos > 0) aviso('light', t.movimentos + ' movimento(s) deste tanque continuam no histórico.');

    var obrigatoria = t.stock !== 0 || t.divida > 0;
    $('#apagar_obrig').toggle(obrigatoria);
    $('#apagar_just').prop('required', obrigatoria).attr('minlength', obrigatoria ? 10 : null)
        .attr('placeholder', obrigatoria ? 'Porque está a apagar este tanque? (mínimo 10 caracteres)' : 'Opcional');

    $('#apagar_destino').toggle(t.stock > 0).find('[name=destino]').prop('required', t.stock > 0);
    var sel = $('#apagar_destino_id').hide().empty().prop('required', false);
    TANQUES.forEach(function(x){
        if (String(x.id) === String(id)) return;
        $('<option></option>').val(x.id).text(x.nome + (x.owner ? ' · ' + x.owner : '') + ' (cabem ' + L(Math.max(0, x.capacidade - x.stock_atual)) + ')')
            .prop('disabled', x.capacidade - x.stock_atual < t.stock).appendTo(sel);
    });
    sel.prop('disabled', true);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalApagarTanque')).show();
}
var _deleteRow = null;

// Dados dos tanques injectados pelo PHP — sem lógica PHP dentro do script
var TANQUES = @js($tanques->map->only(['id', 'nome', 'owner', 'capacidade', 'stock_atual'])->values());
var TANQUES_PDF = {!! json_encode($tanquesParaPDF) !!};

$(document).ready(function(){
    $(document).on('click', '[data-apagar-tank]', function(){ abrirApagarTanque(this.getAttribute('data-apagar-tank')); });
    $('#formApagarTanque [name=destino]').on('change', function(){
        var t = this.value === 'transferir';
        $('#apagar_destino_id').toggle(t).prop('disabled', !t).prop('required', t);
    });
    $('#formApagarTanque').on('submit', function(e){ e.preventDefault(); enviarNoModal(this, this.dataset.url, '#apagar_erro'); });
    $('#edit_tank_owner').on('input', pedirJustificacaoDono);
    $('#formEditarTanque').on('submit', function(e){ e.preventDefault(); enviarNoModal(this, this.action, '#edit_tank_erro'); });

    // ── Pedidos: contador no botão (a cada 10 s) e janela ──
    function carregarPedidos(){
        $('#pedidosCorpo').load(@js(route('fuel.requests.index')), function(r, estado){ if (estado === 'error') $(this).text('Não foi possível carregar os pedidos.'); });
    }
    function mostrarContagem(n){
        var b = $('#pedidosBadge'), antes = Number(b.text()) || 0;
        b.text(n).prop('hidden', n === 0).removeClass('novo');
        if (n > antes) { b[0].offsetWidth; b.addClass('novo'); }
        if (n !== antes) {
            // Não apaga o que o operador já está a preencher
            var aPreencher = $('#pedidosCorpo .pedido-form:visible').length > 0;
            if ($('#modalPedidos').hasClass('show') && !aPreencher) carregarPedidos();
        }
    }
    function contarPedidos(){
        if (document.hidden) return;
        $.getJSON(@js(route('fuel.requests.count')), function(d){ mostrarContagem(d.n); });
    }
    setInterval(contarPedidos, 10000);
    document.addEventListener('visibilitychange', contarPedidos);
    document.getElementById('modalPedidos').addEventListener('show.bs.modal', carregarPedidos);

    $(document).on('click', '#pedidosCorpo [data-abrir]', function(){
        var qual = this.getAttribute('data-abrir'), p = $(this).closest('.pedido');
        p.find('.pedido-form').each(function(){ this.hidden = this.getAttribute('data-form') !== qual || !this.hidden; });
        p.find('.pedido-form:visible').find('select,input:not([type=hidden])').first().trigger('focus');
    });
    $(document).on('input', '#pedidosCorpo [name=start_counter], #pedidosCorpo [name=end_counter]', function(){
        var f = $(this).closest('form'), ini = parseFloat(f.find('[name=start_counter]').val()), fim = parseFloat(f.find('[name=end_counter]').val());
        var total = fim > ini ? Math.round((fim - ini) * 100) / 100 : 0;
        f.find('[data-total]').val(total.toLocaleString('pt-PT'));
        var aMais = total > Number(f.attr('data-pedido-litros'));
        f.find('[data-motivo]').prop('hidden', !aMais).find('input').prop('required', aMais);
    });
    $(document).on('submit', '#pedidosCorpo .pedido-form', function(e){
        e.preventDefault();
        var caixa = $(this).find('[data-erro]');
        caixa.prop('hidden', false);
        enviarNoModal(this, this.getAttribute('action'), caixa);
    });

    var URL_HIST = { pedidos: @js(route('fuel.requests.history')), tanques: @js(route('fuel.tanks.history')) };
    function carregarHistorico(url){
        $('#historicoCorpo').html('<div class="text-center text-muted py-4">A carregar...</div>')
            .load(url, function(r, estado){ if (estado === 'error') $(this).text('Não foi possível carregar o histórico.'); });
    }
    function abrirHistorico(qual){
        $('#historicoTabs [data-hist]').each(function(){ $(this).toggleClass('active', this.getAttribute('data-hist') === qual); });
        carregarHistorico(URL_HIST[qual]);
    }
    $('#historicoTabs').on('click', '[data-hist]', function(){ abrirHistorico(this.getAttribute('data-hist')); });
    $(document).on('submit', '#filtroHistPedidos', function(e){ e.preventDefault(); carregarHistorico(this.getAttribute('action') + '?' + $(this).serialize()); });
    $(document).on('change', '#filtroHistPedidos select', function(){ $(this).closest('form').trigger('submit'); });
    $(document).on('click', '#historicoCorpo .hist-paginas a', function(e){ e.preventDefault(); carregarHistorico(this.href); });

    document.getElementById('modalHistorico').addEventListener('show.bs.modal', function(){
        abrirHistorico('pedidos');
    });
    $(document).on('submit', '.form-reactivar', function(e){ e.preventDefault(); enviarNoModal(this, this.action, '#historico_erro'); });

    $(document).on('click', '[data-edit-tank]', function(){
        var t = JSON.parse(this.getAttribute('data-tank'));
        $('#formEditarTanque').attr('action', t.url);
        $('#edit_tank_nome').val(t.nome);
        $('#edit_tank_owner').val(t.owner || '');
        $('#edit_tank_cap').val(t.capacidade);
        $('#edit_tank_just').val('');
        $('#edit_tank_erro').hide();
        $('#formEditarTanque').data('dono', t.owner || '');
        pedirJustificacaoDono();
        new bootstrap.Modal(document.getElementById('modalEditarTanque')).show();
    });

    // Leitura do abastecimento: com a matrícula conhecida, já se sabe o tipo e a última leitura
    var EQUIPAMENTOS = {};
    @json($equipamentos).forEach(function(e){ EQUIPAMENTOS[e.chave] = e; });
    function chaveEquipamento(v){ return v.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/[^A-Z0-9]/g, ''); }
    function verLeitura(){
        var t = $('#sd_leitura_tipo').val(), sem = t === 'nenhuma';
        $('#sd_com_leitura').prop('hidden', sem);
        $('#sd_sem_leitura').prop('hidden', !sem);
        $('#sd_leitura').prop({ disabled: sem, required: !sem, step: t === 'km' ? 1 : 0.1 });
        $('#sd_porque').prop({ disabled: !sem, required: sem });
        $('#sd_leitura_lbl').text(t === 'km' ? 'Km actual' : 'Horímetro (h)');

        var e = EQUIPAMENTOS[chaveEquipamento($('#sd_plate').val())], dica = '', mau = false;
        if (e && !sem) {
            var ult = t === 'km' ? e.km : e.horimetro, v = parseFloat($('#sd_leitura').val());
            if (ult !== null) {
                mau = !isNaN(v) && v < ult;
                dica = 'Última leitura: ' + ult.toLocaleString('pt-PT') + (t === 'km' ? ' km' : ' h') + '.' + (mau ? ' A que escreveu é menor: confirme, senão não conta para a média.' : '');
            }
        }
        $('#sd_dica').text(dica).prop('hidden', !dica).toggleClass('text-danger', mau).toggleClass('text-muted', !mau);
    }
    // Só preenche o que está vazio ou foi preenchido por aqui: o que a pessoa escreveu fica
    var formSaida = $('#sd_tipo').closest('form'), AUTO = {};
    function preencher(nome, valor){
        var c = formSaida.find('[name="' + nome + '"]');
        if (c.val() !== '' && c.val() !== AUTO[nome]) return;
        c.val(valor || '');
        AUTO[nome] = valor || '';
    }
    $('#sd_plate').on('input', function(){
        var e = EQUIPAMENTOS[chaveEquipamento(this.value)];
        preencher('tipo', e && e.tipo);
        preencher('company', e && e.empresa);
        preencher('driver', e && e.motorista);
        preencher('destino', e && e.destino);
        if (e && e.tipo && $('#sd_leitura_tipo').val() !== 'nenhuma') $('#sd_leitura_tipo').val(e.tipo === 'maquina' ? 'horimetro' : 'km');
        verLeitura();
    });
    $('#sd_tipo').on('change', function(){
        if ($('#sd_leitura_tipo').val() !== 'nenhuma') $('#sd_leitura_tipo').val(this.value === 'maquina' ? 'horimetro' : 'km');
        verLeitura();
    });
    $('#sd_leitura_tipo').on('change', verLeitura);
    $('#sd_leitura').on('input', verLeitura);
    verLeitura();

    $(document).on('click', '.btn-edit', function(){
        var id   = $(this).data('id');
        var tipo = $(this).data('tipo');
        if (tipo === 'SAÍDA') {
            $.get('/fuel-log/' + id + '/json', function(data){
                $('#edit_log_id').val(data.id);
                $('#edit_plate').val(data.plate);
                $('#edit_start').val(data.start_counter);
                $('#edit_end').val(data.end_counter);
                $('#edit_company').val(data.company);
                $('#edit_km').val(data.km);
                $('#edit_horimetro').val(data.horimetro);
                $('#edit_destino').val(data.destino);
                $('#edit_notes').val(data.notes);
                new bootstrap.Modal(document.getElementById('editLogModal')).show();
            }).fail(function(){ showToast('Erro ao buscar dados.', 'error'); });
        } else {
            $.get('/fuel-entry/' + id + '/json', function(data){
                $('#entradaTitulo').text('Editar Entrada de Cisterna');
                $('#modalEntrada form').attr('action', '/fuel-entry/' + id);
                if (!$('#modalEntrada input[name="_method"]').length)
                    $('#modalEntrada form').append('<input type="hidden" name="_method" value="PUT">');
                // Entrada de um tanque já apagado: continua a poder ser corrigida
                var selT = $('#modalEntrada select[name="tank_id"]');
                if (data.tank && data.tank.deleted_at && !selT.find('option[value="' + data.tank_id + '"]').length)
                    $('<option class="opt-apagado"></option>').val(data.tank_id).text(data.tank.nome + ' (apagado)').appendTo(selT);
                selT.val(data.tank_id);
                $('#modalEntrada input[name="date"]').val(data.date.split(' ')[0]);
                $('#modalEntrada input[name="quantity"]').val(data.quantity);
                $('#modalEntrada input[name="supplier"]').val(data.supplier || data.ident);
                new bootstrap.Modal(document.getElementById('modalEntrada')).show();
            }).fail(function(){ showToast('Erro ao buscar dados.', 'error'); });
        }
    });

    // Ao fechar, o modal volta a ser "nova entrada": senão o próximo atesto substituía a entrada editada
    var ACAO_NOVA_ENTRADA = $('#modalEntrada form').attr('action');
    document.getElementById('modalEntrada').addEventListener('hidden.bs.modal', function(){
        var f = $('#modalEntrada form');
        f.attr('action', ACAO_NOVA_ENTRADA).find('input[name="_method"]').remove();
        f.find('.opt-apagado').remove();
        f[0].reset();
        $('#entradaTitulo').text('Nova Entrada de Cisterna');
    });

    $('#editLogForm').on('submit', function(e){
        e.preventDefault();
        var btn = $(this).find('[type=submit]').prop('disabled', true);
        $.ajax({
            url: '/fuel-log/' + $('#edit_log_id').val(), type: 'POST', data: $(this).serialize(),
            success: function(res){
                bootstrap.Modal.getInstance(document.getElementById('editLogModal')).hide();
                showToast(res.message, 'success');
                setTimeout(function(){ window.location.reload(); }, Math.max(1000, res.message.length * 35));
            },
            error: function(xhr){ showToast(mensagemErro(xhr, 'Erro ao guardar. Tenta novamente.'), 'error'); },
            complete: function(){ btn.prop('disabled', false); }
        });
    });

    $(document).on('click', '.btn-delete', function(){
        _deleteUrl = $(this).data('url');
        _deleteRow = $(this).closest('tr');
        $('#confirmLabel').text($(this).data('label'));
        $('#confirmOkBtn').prop('disabled', false).html('<i class="bi bi-trash3"></i> Eliminar');
        $('#confirmOverlay').addClass('open');
    });

    // Validação do novo tanque: stock inicial não pode passar da capacidade
    $('#modalTanque form').on('submit', function(e){
        var cap   = parseFloat($('#novo_tanque_cap').val()) || 0;
        var stock = parseFloat($('#novo_tanque_stock').val()) || 0;
        if (stock > cap) {
            e.preventDefault();
            showToast('O stock inicial não pode ser maior que a capacidade.', 'error');
        }
    });
});

$('#confirmOkBtn').on('click', function(){
    var btn = this;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> A eliminar...';
    $.ajax({
        url: _deleteUrl, type: 'POST',
        data: { _method: 'DELETE', _token: '{{ csrf_token() }}' },
        success: function(){
            closeConfirm();
            _deleteRow.fadeOut(300, function(){ $(this).remove(); });
            showToast('Registo eliminado com sucesso.', 'success');
            setTimeout(function(){ window.location.reload(); }, 900);
        },
        error: function(xhr){
            closeConfirm();
            if (xhr.status === 200) { _deleteRow.fadeOut(300, function(){ $(this).remove(); }); showToast('Registo eliminado.', 'success'); }
            else showToast(mensagemErro(xhr, 'Erro ao eliminar. Tenta novamente.'), 'error');
        }
    });
});

$('#confirmOverlay').on('click', function(e){ if (e.target === this) closeConfirm(); });
$(document).on('keydown', function(e){ if (e.key === 'Escape') closeConfirm(); });
function mensagemErro(xhr, padrao){ return (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : padrao; }
function closeConfirm(){ $('#confirmOverlay').removeClass('open'); }

function calc(){
    var i = parseFloat(document.getElementById('ci').value) || 0;
    var f = parseFloat(document.getElementById('cf').value) || 0;
    document.getElementById('qty').value = f - i > 0 ? f - i : 0;
}

function showToast(msg, type){
    type = type || 'success';
    var t = document.getElementById('fuelToast');
    document.getElementById('fuelToastMsg').textContent = msg;
    document.getElementById('fuelToastIcon').className = 'bi bi-' + (type === 'success' ? 'check-circle-fill text-success' : 'exclamation-circle-fill text-danger');
    t.className = 'fuel-toast ' + type + ' show';
    setTimeout(function(){ t.classList.remove('show'); }, Math.max(4000, msg.length * 75)); // tempo para ler a média
}

// Mensagens vindas do servidor (ex.: após criar um tanque)
@if(session('success'))
document.addEventListener('DOMContentLoaded', function(){ showToast({!! json_encode(session('success')) !!}, 'success'); });
@endif
@if($errors->any())
document.addEventListener('DOMContentLoaded', function(){
    showToast({!! json_encode($errors->first()) !!}, 'error');
    @if(old('_method') !== 'PUT' && ($errors->has('nome') || $errors->has('owner') || $errors->has('capacidade') || $errors->has('stock_atual')))
    new bootstrap.Modal(document.getElementById('modalTanque')).show();
    @endif
});
@endif

var _acertoDivida = 0;
var _acertoCredores = [];
function chaveEmpresa(n){ return String(n || '').replace(/\s+/g, ' ').trim().toLowerCase(); }
function abrirModalAcerto(empresa, credores){
    _acertoCredores = credores;
    document.getElementById('acerto-empresa-sub').textContent = empresa;
    document.getElementById('acerto-company-input').value = empresa;
    document.getElementById('acerto-notes').value = '';
    // Só os tanques dos donos a quem a empresa deve
    var sel = document.getElementById('acerto-tank-select');
    sel.innerHTML = '';
    credores.forEach(function(c){
        TANQUES.filter(function(t){ return chaveEmpresa(t.owner) === chaveEmpresa(c.nome); }).forEach(function(t){
            var opt = document.createElement('option');
            opt.value = t.id;
            opt.textContent = t.nome + ' · ' + t.owner + ' (' + Number(t.stock_atual).toLocaleString('pt-PT') + 'L)';
            sel.appendChild(opt);
        });
    });
    if (!sel.options.length) {
        showToast('Não há nenhum tanque em uso de ' + credores.map(function(c){ return c.nome; }).join(' / ') + ' para receber a devolução.', 'error');
        return;
    }
    escolherTanqueAcerto();
    new bootstrap.Modal(document.getElementById('modalAcerto')).show();
}
function escolherTanqueAcerto(){
    var id = document.getElementById('acerto-tank-select').value;
    var t  = TANQUES.find(function(x){ return String(x.id) === id; });
    var c  = t && _acertoCredores.find(function(x){ return chaveEmpresa(x.nome) === chaveEmpresa(t.owner); });
    _acertoDivida = c ? c.divida : 0;
    document.getElementById('acerto-credor').textContent = c ? c.nome : '—';
    document.getElementById('acerto-divida-valor').textContent = Number(_acertoDivida).toLocaleString('pt-PT') + 'L';
    document.getElementById('acerto-qty-input').value = '';
    document.getElementById('acerto-qty-input').max = _acertoDivida;
    document.getElementById('acerto-qty-slider').max = _acertoDivida;
    document.getElementById('acerto-qty-slider').value = 0;
    document.getElementById('acerto-preview').style.display = 'none';
}
function syncSlider(){ var v = parseFloat(document.getElementById('acerto-qty-input').value) || 0; document.getElementById('acerto-qty-slider').value = Math.min(v, _acertoDivida); updatePreview(v); }
function syncInput(){ var v = parseFloat(document.getElementById('acerto-qty-slider').value) || 0; document.getElementById('acerto-qty-input').value = v; updatePreview(v); }
function setAcertoPct(pct){ var v = Math.round(_acertoDivida * pct / 100); document.getElementById('acerto-qty-input').value = v; document.getElementById('acerto-qty-slider').value = v; updatePreview(v); }
function updatePreview(v){
    var preview = document.getElementById('acerto-preview');
    if (v > 0) {
        var r = Math.max(0, _acertoDivida - v);
        document.getElementById('preview-restante').textContent = Number(r).toLocaleString('pt-PT') + 'L';
        document.getElementById('preview-quite-badge').style.display = r === 0 ? 'block' : 'none';
        preview.style.display = 'block';
    } else {
        preview.style.display = 'none';
    }
}
function submeterAcerto(){
    var empresa = document.getElementById('acerto-company-input').value;
    var tankId  = document.getElementById('acerto-tank-select').value;
    var date    = document.getElementById('acerto-date').value;
    var qty     = parseFloat(document.getElementById('acerto-qty-input').value);
    var notes   = document.getElementById('acerto-notes').value;
    if (!qty || qty < 1) { showToast('Indique a quantidade a devolver.', 'error'); return; }
    if (qty > _acertoDivida) { showToast('Não pode devolver mais do que a dívida actual.', 'error'); return; }
    $.ajax({
        url: '{{ route("fuel.settlement.store") }}', type: 'POST',
        data: { _token: '{{ csrf_token() }}', company: empresa, tank_id: tankId, date: date, quantity: qty, notes: notes },
        success: function(res){
            bootstrap.Modal.getInstance(document.getElementById('modalAcerto')).hide();
            showToast(res.message, 'success');
            setTimeout(function(){ window.location.reload(); }, 1500);
        },
        error: function(xhr){ showToast((xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Erro ao registar devolução.', 'error'); }
    });
}

document.addEventListener('DOMContentLoaded', function(){
    var ctx = document.getElementById('consumptionChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: { labels: {!! json_encode($labelsCompostas ?? []) !!}, datasets: {!! json_encode($datasets ?? []) !!} },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { labels: { font: { size: 10 }, boxWidth: 10 } }, tooltip: { mode: 'index', intersect: false } },
            scales: { x: { stacked: true, ticks: { font: { size: 9 }, maxRotation: 45 } }, y: { stacked: true, beginAtZero: true, ticks: { font: { size: 10 } } } }
        }
    });
});

// ════════════════════════════════════════════
//  EXPORTAR PDF — design system FEM
// ════════════════════════════════════════════
var URL_PDF = @js(route('fuel.export.json', request()->query()));

async function gerarRelatorioPDF() {
    // A janela abre já, no clique: depois do pedido o navegador bloqueava-a
    var win = window.open('', '_blank', 'width=1200,height=800');
    if (!win) { showToast('O navegador bloqueou a janela do relatório. Permita janelas para este site.', 'error'); return; }
    win.document.write('<p style="font-family:Arial">A preparar o relatório...</p>');

    var movimentos;
    try {
        var res = await fetch(URL_PDF, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        movimentos = await res.json();
    } catch (e) {
        win.close();
        showToast('Não foi possível gerar o relatório. Tenta novamente.', 'error');
        return;
    }

    // Texto vindo da base de dados: escapado antes de entrar no HTML
    function esc(v){ return String(v == null ? '' : v).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function num(v){ return Number(v).toLocaleString('pt-PT'); }

    var totalEntradas = 0, totalSaidas = 0;
    var rows = movimentos.map(function(m){
        var qty = parseFloat(m.quantity) || 0, entrada = m.tipo === 'ENTRADA';
        if (entrada) totalEntradas += qty; else totalSaidas += qty;
        return {
            date:       esc(String(m.date).substring(0, 10).split('-').reverse().join('/')),
            tipo:       m.tipo,
            tanque:     esc(m.tanque_nome),
            ident:      esc(m.ident),
            company:    esc(m.company) || '—',
            contadores: m.start_counter !== null ? num(m.start_counter) + ' → ' + num(m.end_counter) : '—',
            qty:        (entrada ? '+' : '-') + num(qty) + 'L',
            km:         m.km !== null ? num(m.km) : '',
            notes:      esc(m.notes),
            operador:   esc(((m.operator || '') + ' ' + (m.driver || '')).trim()) || '—'
        };
    });

    if (!rows.length) { win.close(); showToast('Sem registos para exportar.', 'error'); return; }

    var df      = @js($filtros['from_date'] ?? '');
    var dt      = @js($filtros['to_date'] ?? '');
    var tankTxt = esc(@js($tanquesFiltro->firstWhere('id', $filtros['filter_tank_id'])?->nome ?? 'Todos'));
    var periodoStr = (df || dt)
        ? ((df ? df.split('-').reverse().join('/') : '—') + ' a ' + (dt ? dt.split('-').reverse().join('/') : '—'))
        : 'Todo o período';

    var dataHoje  = new Date().toLocaleDateString('pt-PT', {day:'2-digit',month:'2-digit',year:'numeric'});
    var horaAgora = new Date().toLocaleTimeString('pt-PT', {hour:'2-digit',minute:'2-digit'});

    function fmtL(n){ return Number(n).toLocaleString('pt-PT', {minimumFractionDigits:0}) + 'L'; }

    var linhas = rows.map(function(r, i){
        var isE = r.tipo === 'ENTRADA';
        var cor = isE ? '#198754' : '#c60a1a';
        var bg  = isE ? '#e6f4ea' : '#fce8e6';
        var bc  = isE ? '#a3d9b1' : '#f8b8b8';
        return '<tr>' +
            '<td>' + (i+1) + '</td>' +
            '<td>' + r.date + '</td>' +
            '<td><span style="display:inline-block;padding:2px 7px;border-radius:4px;font-size:9px;font-weight:700;background:' + bg + ';color:' + cor + ';border:1px solid ' + bc + ';">' + r.tipo + '</span></td>' +
            '<td>' + r.tanque + '</td>' +
            '<td>' + r.ident + '<br><span style="font-size:9px;color:#888;">' + r.company + '</span>' + (r.km ? '<br><span style="font-size:9px;color:#888;">' + r.km + ' km</span>' : '') + (r.notes ? '<br><span style="font-size:9px;color:#888;font-style:italic;">' + r.notes + '</span>' : '') + '</td>' +
            '<td style="text-align:center;font-size:9px;">' + r.contadores + '</td>' +
            '<td style="text-align:right;font-weight:bold;color:' + cor + ';">' + r.qty + '</td>' +
            '<td style="font-size:9px;">' + r.operador + '</td>' +
            '</tr>';
    }).join('');

    var tanquesHtml = TANQUES_PDF.map(function(t){
        var cor = parseFloat(t.pct) < 15 ? '#c60a1a' : '#198754';
        return '<tr>' +
            '<td style="padding:5px 10px;font-size:10px;">' + esc(t.nome) + '</td>' +
            '<td style="padding:5px 10px;font-size:10px;text-align:right;font-weight:bold;">' + t.stock + 'L</td>' +
            '<td style="padding:5px 10px;font-size:10px;text-align:right;color:' + cor + ';font-weight:bold;">' + t.pct + '%</td>' +
            '</tr>';
    }).join('');

    var balancoSinal = totalEntradas >= totalSaidas ? '+' : '';
    var userInfo = esc(@js(auth()->user()->name . ' | ' . auth()->user()->email));

    var css =
        '*{margin:0;padding:0;box-sizing:border-box}' +
        'body{font-family:Arial,sans-serif;font-size:11px;color:#222;padding:28px}' +
        '.header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:22px;border-bottom:3px solid #c60a1a;padding-bottom:14px}' +
        '.company-block{display:flex;flex-direction:column;gap:8px}' +
        '.company-logo{width:86px;height:auto}' +
        '.company-name{font-size:13px;font-weight:bold;color:#c60a1a;line-height:1.3}' +
        '.company-detail{font-size:9px;color:#555;line-height:1.6}' +
        '.doc-block{text-align:right}' +
        '.doc-block h1{font-size:17px;font-weight:bold;color:#c60a1a}' +
        '.doc-sub{font-size:10px;color:#888;margin-top:4px}' +
        '.filter-summary{display:flex;margin-bottom:18px;border:1px solid #e8edf2;border-radius:4px;overflow:hidden}' +
        '.fs-item{flex:1;padding:10px 13px;background:#fdf2f2;border-right:1px solid #e8edf2}' +
        '.fs-item:last-child{border-right:none}' +
        '.fs-label{font-size:8px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#888;margin-bottom:3px}' +
        '.fs-value{font-size:11px;font-weight:bold;color:#222}' +
        '.two-col{display:flex;gap:16px;margin-bottom:16px}' +
        '.col-main{flex:1;min-width:0}' +
        '.col-side{width:200px;flex-shrink:0}' +
        '.side-title{font-size:8.5px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#888;margin-bottom:6px;padding-bottom:4px;border-bottom:2px solid #c60a1a}' +
        'table.mt{width:100%;border-collapse:collapse}' +
        'table.mt thead tr{background:#c60a1a}' +
        'table.mt thead th{padding:7px 9px;font-size:8.5px;font-weight:bold;letter-spacing:.7px;text-transform:uppercase;color:#fff;text-align:left;white-space:nowrap}' +
        'table.mt thead th.r{text-align:right}' +
        'table.mt tbody tr{border-bottom:1px solid #eff1f5}' +
        'table.mt tbody tr:nth-child(even){background:#fdf5f5}' +
        'table.mt tbody td{padding:7px 9px;font-size:10px;color:#334155;vertical-align:middle}' +
        'table.st{width:100%;border-collapse:collapse}' +
        'table.st thead tr{background:#1a1a2e}' +
        'table.st thead th{padding:6px 10px;font-size:8px;font-weight:bold;color:#fff;text-transform:uppercase;letter-spacing:.6px}' +
        'table.st tbody tr{border-bottom:1px solid #f1f5f9}' +
        'table.st tbody tr:nth-child(even){background:#f8fafc}' +
        '.tw{width:260px;margin-left:auto;margin-bottom:20px}' +
        '.tw table{border-collapse:collapse;width:100%}' +
        '.tw td{padding:5px 10px;font-size:10px}' +
        '.tw td.l{color:#666}' +
        '.tw td.v{text-align:right;font-weight:bold}' +
        '.tw tr.g{background:#c60a1a;color:#fff}' +
        '.tw tr.g td{padding:7px 10px;font-size:12px;color:#fff}' +
        '.pf{margin-top:24px;border-top:2px solid #c60a1a;padding-top:12px;display:flex;justify-content:space-between}' +
        '.fl{font-size:8px;text-transform:uppercase;letter-spacing:.5px;color:#64748b;margin-bottom:2px}' +
        '.fv{font-size:9.5px;color:#334155}' +
        '.fr{font-size:8.5px;color:#94a3b8;text-align:right}' +
        '@media print{body{padding:16px} @page{margin:10mm;size:A4 landscape}}';

    var html =
        '<!DOCTYPE html><html lang="pt"><head><meta charset="UTF-8"><title>Relatório de Combustível</title>' +
        '<style>' + css + '</style></head><body>' +
        '<div class="header">' +
            '<div class="company-block">' +
                '<img src="/images/bymozelogo.png" class="company-logo" alt="FEM">' +
                '<div>' +
                    '<div class="company-name">Fábrica de Explosivos de Moçambique</div>' +
                    '<div class="company-detail">Contribuinte Nº 400019029<br>Av. Samora Machel Nº — Parcela 10<br>Telef. +258 21 745 86/03 &nbsp;|&nbsp; FAX. +258 21 745 802</div>' +
                '</div>' +
            '</div>' +
            '<div class="doc-block"><h1>RELATÓRIO DE COMBUSTÍVEL</h1><div class="doc-sub">Emitido em ' + dataHoje + ' às ' + horaAgora + '</div></div>' +
        '</div>' +
        '<div class="filter-summary">' +
            '<div class="fs-item"><div class="fs-label">Período</div><div class="fs-value">' + periodoStr + '</div></div>' +
            '<div class="fs-item"><div class="fs-label">Tanque</div><div class="fs-value">' + tankTxt + '</div></div>' +
            '<div class="fs-item"><div class="fs-label">Nº de Registos</div><div class="fs-value">' + rows.length + '</div></div>' +
        '</div>' +
        '<div class="two-col">' +
            '<div class="col-main">' +
                '<table class="mt"><thead><tr>' +
                '<th>#</th><th>Data</th><th>Tipo</th><th>Tanque</th><th>Identificação</th><th style="text-align:center;">Contadores</th><th class="r">Qtd.</th><th>Operador / Motorista</th>' +
                '</tr></thead><tbody>' + linhas + '</tbody></table>' +
            '</div>' +
            '<div class="col-side">' +
                '<div class="side-title">Stock Actual dos Tanques</div>' +
                '<table class="st"><thead><tr><th>Tanque</th><th style="text-align:right;">Stock</th><th style="text-align:right;">%</th></tr></thead>' +
                '<tbody>' + tanquesHtml + '</tbody></table>' +
            '</div>' +
        '</div>' +
        '<div class="tw"><table>' +
            '<tr><td class="l">Total Entradas</td><td class="v" style="color:#198754;">+' + fmtL(totalEntradas) + '</td></tr>' +
            '<tr><td class="l">Total Saídas</td><td class="v" style="color:#c60a1a;">-' + fmtL(totalSaidas) + '</td></tr>' +
            '<tr class="g"><td class="l">Balanço Líquido</td><td class="v">' + balancoSinal + fmtL(totalEntradas - totalSaidas) + '</td></tr>' +
        '</table></div>' +
        '<div class="pf">' +
            '<div><div class="fl">Documento emitido por</div><div class="fv">' + userInfo + '</div></div>' +
            '<div class="fr">Documento gerado automaticamente pelo sistema de gestão.<br>Não requer assinatura.</div>' +
        '</div>' +
        '<script>window.onload=function(){window.print();}<\/script>' +
        '</body></html>';

    win.document.open();
    win.document.write(html);
    win.document.close();
}
</script>

</x-app-layout>