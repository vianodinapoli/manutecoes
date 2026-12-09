<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Novidades por ver: o número no menu, no separador e no ícone da app (actualiza-se sozinho mais abaixo) --}}
    @php $novidades = app(\App\Services\Novidades::class)->contar(auth()->user()); @endphp
    <title>{{ $novidades['total'] > 0 ? '(' . $novidades['total'] . ') ' : '' }}SGO - GRUPO FEM</title>
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}?v=2">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=2" id="faviconSigi">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}?v=2">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" media="print" onload="this.media='all'"/>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;1,9..40,400&family=Syne:wght@600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/fontawesome/css/all.min.css') }}" rel="stylesheet">
    @include('components.estilo-formularios')
    <script src="{{ asset('vendor/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('vendor/datatables/jquery.dataTables.min.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('vendor/datatables/jquery.dataTables.min.css') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')

    <style>
        /* ── TOKENS ── */
        :root {
            --sb-w-open:   260px;
            --sb-w-closed:  64px;
            --sb-bg:       #0e1015;
            --sb-surface:  #161a22;
            --sb-border:   rgba(255,255,255,.055);
            --sb-text:     #6b7280;
            --sb-text-hover: #e2e8f0;
            --sb-accent:   #c60a1a;
            --sb-accent-dim: rgba(198,10,26,.14);
            --sb-accent-glow: rgba(198,10,26,.08);
            --content-bg:  #f3f4f6;
            --header-bg:   #ffffff;
            --ease: cubic-bezier(.4,0,.2,1);
            --dur: 0.26s;
        }

        *, *::before, *::after { box-sizing: border-box; }
        body { font-family: 'DM Sans', sans-serif; background: var(--content-bg); color: #111827; margin: 0; }

        /* ── LAYOUT ── */
        .layout-wrap { display: flex; min-height: 100vh; }

        /* ── SIDEBAR ── */
        #sidebar {
            width: var(--sb-w-open);
            min-height: 100vh;
            background: var(--sb-bg);
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            position: relative;
            transition: width var(--dur) var(--ease);
            z-index: 100;
            border-right: 1px solid var(--sb-border);
        }
        #sidebar.collapsed { width: var(--sb-w-closed); }

        /* ── BRAND ── */
        .sb-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 18px;
            height: 64px;
            border-bottom: 1px solid var(--sb-border);
            overflow: hidden;
            flex-shrink: 0;
        }
        .sb-logo-wrap {
            width: 32px;
            height: 32px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .sb-logo-wrap img {
            width: 32px;
            height: 32px;
            object-fit: contain;
            filter: brightness(0) invert(1);
            opacity: .9;
        }
        .sb-brand-text {
            overflow: hidden;
            white-space: nowrap;
            transition: opacity var(--dur) var(--ease), width var(--dur) var(--ease);
        }
        .sb-brand-name {
            font-family: 'Syne', sans-serif;
            font-weight: 700;
            font-size: 14.5px;
            color: #f1f5f9;
            letter-spacing: .2px;
            line-height: 1.15;
        }
        .sb-brand-sub {
            font-size: 10px;
            color: var(--sb-text);
            letter-spacing: 1.4px;
            text-transform: uppercase;
            font-weight: 400;
        }
        .sb-toggle {
            margin-left: auto;
            flex-shrink: 0;
            width: 28px;
            height: 28px;
            border-radius: 7px;
            border: 1px solid var(--sb-border);
            background: transparent;
            color: var(--sb-text);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background var(--dur), color var(--dur), border-color var(--dur);
        }
        .sb-toggle:hover { background: rgba(255,255,255,.07); color: var(--sb-text-hover); border-color: rgba(255,255,255,.12); }
        #sidebar.collapsed .sb-brand-text { opacity: 0; width: 0; }
        #sidebar.collapsed .sb-toggle { margin-left: 0; }

        /* ── NAV SCROLL ── */
        .sb-nav {
            flex: 1;
            padding: 10px 10px 6px;
            overflow-y: auto;
            overflow-x: hidden;
        }
        .sb-nav::-webkit-scrollbar { width: 2px; }
        .sb-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,.08); border-radius: 2px; }

        /* ── SECTION LABEL ── */
        .sb-section {
            font-size: 9.5px;
            font-weight: 600;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: rgba(255,255,255,.2);
            padding: 18px 10px 5px;
            white-space: nowrap;
            overflow: hidden;
            transition: opacity var(--dur);
        }
        #sidebar.collapsed .sb-section { opacity: 0; height: 20px; padding: 0; }

        /* ── DIVIDER ── */
        .sb-divider { height: 1px; background: var(--sb-border); margin: 8px 10px; }

        /* ── NAV ITEM ── */
        .nav-item {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 8px 10px;
            border-radius: 8px;
            color: var(--sb-text);
            text-decoration: none !important;
            transition: background var(--dur), color var(--dur);
            position: relative;
            white-space: nowrap;
            overflow: hidden;
            margin-bottom: 1px;
            font-size: 13.5px;
            font-weight: 400;
            cursor: pointer;
        }
        .nav-item .ni-icon {
            width: 18px;
            text-align: center;
            font-size: 13px;
            flex-shrink: 0;
            opacity: .6;
            transition: opacity var(--dur), color var(--dur);
        }
        .nav-item .ni-text {
            flex: 1;
            transition: opacity var(--dur);
            font-size: 13.5px;
        }
        .nav-item:hover {
            background: rgba(255,255,255,.055);
            color: var(--sb-text-hover);
        }
        .nav-item:hover .ni-icon { opacity: .9; }

        /* Active */
        .nav-item.active {
            background: var(--sb-accent-dim);
            color: #fca5a5;
            font-weight: 500;
        }
        .nav-item.active::after {
            content: '';
            position: absolute;
            left: 0; top: 18%; bottom: 18%;
            width: 2.5px;
            background: var(--sb-accent);
            border-radius: 0 2px 2px 0;
        }
        .nav-item.active .ni-icon { color: #f87171; opacity: 1; }

        /* Collapsed */
        #sidebar.collapsed .nav-item {
            justify-content: center;
            padding: 9px 0;
            gap: 0;
        }
        #sidebar.collapsed .nav-item .ni-text { opacity: 0; width: 0; overflow: hidden; }
        #sidebar.collapsed .nav-item .ni-icon { font-size: 15px; }
        #sidebar.collapsed .nav-item::after { display: none; }

        /* ── BADGE (contador) ── */
        .ni-badge {
            flex-shrink: 0;
            min-width: 18px;
            height: 18px;
            padding: 0 6px;
            border-radius: 20px;
            background: var(--sb-accent);
            color: #fff;
            font-size: 10px;
            font-weight: 600;
            line-height: 18px;
            text-align: center;
        }
        #sidebar.collapsed .ni-badge { display: none; }
        /* ponto indicador quando a barra está colapsada */
        .sb-dot {
            display: none;
            position: absolute;
            top: 6px; right: 14px;
            width: 7px; height: 7px;
            border-radius: 50%;
            background: var(--sb-accent);
            box-shadow: 0 0 0 2px var(--sb-bg);
        }
        #sidebar.collapsed .sb-dot { display: block; }
        /* contador a zero: escondido (os elementos existem sempre, para o auto refresh os poder actualizar) */
        .ni-badge.is-zero, .sb-dot.is-zero { display: none !important; }

        /* ── DROPDOWN ── */
        .sb-dropdown { position: relative; }
        .sb-dropdown-trigger {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 8px 10px;
            border-radius: 8px;
            color: var(--sb-text);
            cursor: pointer;
            user-select: none;
            transition: background var(--dur), color var(--dur);
            white-space: nowrap;
            overflow: hidden;
            margin-bottom: 1px;
            font-size: 13.5px;
        }
        .sb-dropdown-trigger:hover { background: rgba(255,255,255,.055); color: var(--sb-text-hover); }
        .sb-dropdown-trigger.open { color: var(--sb-text-hover); background: rgba(255,255,255,.04); }
        .sb-dropdown-trigger .ni-icon {
            width: 18px; text-align: center; font-size: 13px; flex-shrink: 0; opacity: .6;
        }
        .sb-dropdown-trigger .ni-text { flex: 1; font-size: 13.5px; }
        .sb-dropdown-trigger .sb-chevron {
            font-size: 9px;
            color: rgba(255,255,255,.22);
            flex-shrink: 0;
            transition: transform .22s var(--ease);
        }
        .sb-dropdown-trigger.open .sb-chevron { transform: rotate(90deg); }

        /* Collapsed trigger */
        #sidebar.collapsed .sb-dropdown-trigger {
            justify-content: center;
            padding: 9px 0;
            gap: 0;
        }
        #sidebar.collapsed .sb-dropdown-trigger .ni-text,
        #sidebar.collapsed .sb-dropdown-trigger .sb-chevron { display: none; }
        #sidebar.collapsed .sb-dropdown-trigger .ni-icon { font-size: 15px; }

        /* Dropdown children */
        .sb-dropdown-items {
            margin: 2px 0 4px 14px;
            padding-left: 14px;
            border-left: 1px solid rgba(255,255,255,.07);
            overflow: hidden;
        }
        .sb-dropdown-items .nav-item {
            padding: 7px 10px;
            font-size: 12.5px;
            color: rgba(255,255,255,.38);
        }
        .sb-dropdown-items .nav-item .ni-icon { font-size: 11px; width: 14px; opacity: .5; }
        .sb-dropdown-items .nav-item:hover { color: var(--sb-text-hover); }
        .sb-dropdown-items .nav-item.active { color: #fca5a5; background: var(--sb-accent-dim); }
        .sb-dropdown-items .nav-item.active .ni-icon { color: #f87171; }

        /* Flyout for collapsed */
        .sb-flyout {
            display: none;
            position: absolute;
            left: calc(var(--sb-w-closed) + 4px);
            top: 0;
            background: #1b2030;
            border: 1px solid rgba(255,255,255,.1);
            border-radius: 12px;
            min-width: 196px;
            z-index: 9999;
            box-shadow: 0 20px 56px rgba(0,0,0,.5);
            padding: 6px;
        }
        .sb-flyout-label {
            font-size: 9px; font-weight: 600; letter-spacing: 1.6px;
            text-transform: uppercase; color: rgba(255,255,255,.28);
            padding: 6px 10px 8px;
        }
        .sb-flyout a {
            display: flex; align-items: center; gap: 9px;
            padding: 8px 10px; font-size: 13px; color: var(--sb-text);
            text-decoration: none; border-radius: 8px;
            transition: background .14s, color .14s;
        }
        .sb-flyout a:hover { background: rgba(255,255,255,.07); color: var(--sb-text-hover); }
        .sb-flyout a i { width: 14px; font-size: 11px; text-align: center; opacity: .5; }
        .sb-flyout a .ni-badge { margin-left: auto; }
        #sidebar.collapsed .sb-dropdown:hover .sb-flyout { display: block; }

        /* ── FOOTER ── */
        .sb-footer {
            padding: 10px;
            border-top: 1px solid var(--sb-border);
            flex-shrink: 0;
        }
        .sb-user {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 10px;
            border-radius: 8px;
            transition: background var(--dur);
            overflow: hidden;
            cursor: default;
        }
        .sb-user:hover { background: rgba(255,255,255,.05); }
        .sb-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--sb-accent-dim);
            border: 1px solid rgba(198,10,26,.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
            color: #fca5a5;
            flex-shrink: 0;
            font-family: 'Syne', sans-serif;
        }
        .sb-user-info { overflow: hidden; flex: 1; white-space: nowrap; transition: opacity var(--dur); }
        .sb-user-name { font-size: 12.5px; font-weight: 500; color: #e2e8f0; }
        .sb-user-role { font-size: 10.5px; color: var(--sb-text); margin-top: 1px; }
        #sidebar.collapsed .sb-user-info { opacity: 0; width: 0; }
        #sidebar.collapsed .sb-user { justify-content: center; }

        /* ── LOGOUT LINK in footer ── */
        .sb-logout {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin-top: 4px;
            padding: 6px 10px;
            border-radius: 7px;
            font-size: 12px;
            color: rgba(255,255,255,.25);
            text-decoration: none;
            cursor: pointer;
            background: none;
            border: none;
            width: 100%;
            transition: color var(--dur), background var(--dur);
        }
        .sb-logout:hover { color: #f87171; background: rgba(198,10,26,.08); }
        #sidebar.collapsed .sb-logout .sb-logout-text { display: none; }

        /* ── MAIN ── */
        main.content-area { flex: 1; display: flex; flex-direction: column; min-width: 0; }

        .page-header {
            background: var(--header-bg);
            border-bottom: 1px solid #e5e7eb;
            padding: 0 28px;
            height: 60px;
            display: flex;
            align-items: center;
        }
        .page-header h1, .page-header h2, .page-header h3 {
            font-family: 'Syne', sans-serif; font-weight: 700;
            font-size: 17px; color: #111827; margin: 0; letter-spacing: -.2px;
        }
        .content-body { flex: 1; padding: 28px; }

        /* ── TELEMÓVEL / TABLET: o menu passa a gaveta por cima do conteúdo ── */
        .sb-open-btn, .sb-backdrop { display: none; }
        @media (max-width: 991.98px) {
            #sidebar, #sidebar.collapsed {
                position: fixed; inset: 0 auto 0 0;
                width: min(280px, 84vw); min-height: 0; height: 100vh; height: 100dvh;
                z-index: 1041;
                transform: translateX(-100%); visibility: hidden;
                transition: transform var(--dur) var(--ease), visibility 0s linear var(--dur);
            }
            body.sb-open #sidebar { transform: none; visibility: visible; transition-delay: 0s; }
            body.sb-open { overflow: hidden; }
            body.sb-open .sb-backdrop {
                display: block; position: fixed; inset: 0; z-index: 1040; background: rgba(15,23,42,.5);
            }
            .sb-open-btn {
                display: inline-flex; align-items: center; justify-content: center;
                width: 44px; height: 44px; margin-right: 10px; flex-shrink: 0;
                border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; color: #374151;
            }
            .sb-toggle { width: 40px; height: 40px; }
            /* Sinal de que o menu existe: o botão pulsa e aparece um balão por baixo */
            .sb-open-btn.sb-dica { background: #1a56db; border-color: #1a56db; color: #fff; animation: sbPulso 1.4s ease-out infinite; }
            @keyframes sbPulso {
                0%   { box-shadow: 0 0 0 0 rgba(26,86,219,.55); }
                70%  { box-shadow: 0 0 0 14px rgba(26,86,219,0); }
                100% { box-shadow: 0 0 0 0 rgba(26,86,219,0); }
            }
            .sb-dica-bolha {
                position: absolute; z-index: 1039; max-width: 240px; padding: 10px 14px; border-radius: 12px;
                background: #0f172a; color: #fff; box-shadow: 0 12px 30px rgba(15,23,42,.25); cursor: pointer;
                opacity: 0; transform: translateY(-6px); transition: opacity .25s, transform .25s;
            }
            .sb-dica-bolha.mostrar { opacity: 1; transform: none; }
            .sb-dica-bolha::before {
                content: ''; position: absolute; top: -6px; left: calc(var(--seta, 22px) - 6px);
                border: 6px solid transparent; border-top: 0; border-bottom-color: #0f172a;
            }
            .sb-dica-bolha b { display: block; font-size: 13px; font-weight: 700; }
            .sb-dica-bolha span { display: block; font-size: 12px; color: #cbd5e1; margin-top: 1px; }
            .nav-item, .sb-dropdown-trigger { min-height: 44px; }
            .content-body { padding: 12px 4px; }
            .page-header { padding: 0 16px; height: auto; min-height: 56px; }
        }
        @media print { #sidebar, .sb-backdrop, .sb-open-btn { display: none !important; } }
    </style>
</head>
<body class="font-sans antialiased">
<div class="layout-wrap">
    <div class="sb-backdrop" id="sbBackdrop"></div>

    {{-- ═══════════════════════════════
         SIDEBAR
    ═══════════════════════════════ --}}
    <aside id="sidebar">

        {{-- Brand --}}
        <div class="sb-brand">
            <!-- <div class="sb-logo-wrap">
                <img src="{{ asset('images/bymozelogo.png') }}" alt="FEM">
            </div> -->
            <div class="sb-brand-text">
                <div class="sb-brand-name">SGO - GRUPO FEM</div>
                <div class="sb-brand-sub">Sistema de Gestão de Operações</div>
            </div>
            <button id="toggleBtn" class="sb-toggle" title="Menu" aria-label="Fechar ou colapsar o menu">
                <i class="fas fa-bars" style="font-size:11px;"></i>
            </button>
        </div>

        {{-- Nav --}}
        <nav class="sb-nav">

            {{-- Dashboard --}}
            @can('acesso dashboard')
            <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" class="nav-item">
                <i class="fas fa-home ni-icon"></i>
                <span class="ni-text">Dashboard</span>
            </x-nav-link>
            @endcan

            {{-- Equipamentos --}}
            @can('acesso equipamentos')
            <x-nav-link :href="route('machines.index')" :active="request()->routeIs('machines.*')" class="nav-item">
                <i class="fas fa-tools ni-icon"></i>
                <span class="ni-text">Equipamentos</span>
            </x-nav-link>
            @endcan

            {{-- Manutenções --}}
            @canany(['acesso manutencoes', 'acesso consumo'])
            <div class="sb-dropdown"
                 x-data="{ open: {{ request()->routeIs('maintenances.*', 'consumption.*') ? 'true' : 'false' }} }">
                <div class="sb-dropdown-trigger" :class="open ? 'open' : ''" @click="open = !open">
                    <i class="fas fa-wrench ni-icon"></i>
                    <span class="ni-text">Manutenções</span>
                    <i class="fas fa-chevron-right sb-chevron"></i>
                </div>
                <div x-show="open" x-cloak x-collapse class="sb-dropdown-items">
                    @can('acesso manutencoes')
                    <x-nav-link :href="route('maintenances.create')" :active="request()->routeIs('maintenances.create')" class="nav-item">
                        <i class="fas fa-plus-circle ni-icon"></i><span class="ni-text">Criar Manutenção</span>
                    </x-nav-link>
                    <x-nav-link :href="route('maintenances.index')" :active="request()->routeIs('maintenances.index')" class="nav-item">
                        <i class="fas fa-list ni-icon"></i><span class="ni-text">Ver Manutenções</span>
                    </x-nav-link>
                    @endcan
                    @can('acesso consumo')
                    <x-nav-link :href="route('consumption.index')" :active="request()->routeIs('consumption.*')" class="nav-item">
                        <i class="fas fa-chart-bar ni-icon"></i><span class="ni-text">Centro de Consumo</span>
                    </x-nav-link>
                    @endcan
                </div>
                <div class="sb-flyout">
                    <div class="sb-flyout-label">Manutenções</div>
                    @can('acesso manutencoes')
                    <a href="{{ route('maintenances.create') }}"><i class="fas fa-plus-circle"></i> Criar Manutenção</a>
                    <a href="{{ route('maintenances.index') }}"><i class="fas fa-list"></i> Ver Manutenções</a>
                    @endcan
                    @can('acesso consumo')
                    <a href="{{ route('consumption.index') }}"><i class="fas fa-chart-bar"></i> Centro de Consumo</a>
                    @endcan
                </div>
            </div>
            @endcanany

            {{-- Stock / Armazém --}}
            @canany(['acesso stock', 'acesso movimentos'])
            <div class="sb-dropdown"
                 x-data="{ open: {{ request()->routeIs('stock-items.*', 'movimentos.*') ? 'true' : 'false' }} }">
                <div class="sb-dropdown-trigger" :class="open ? 'open' : ''" @click="open = !open">
                    <i class="fas fa-boxes ni-icon"></i>
                    <span class="ni-text">Stock / Armazém</span>
                    <i class="fas fa-chevron-right sb-chevron"></i>
                </div>
                <div x-show="open" x-cloak x-collapse class="sb-dropdown-items">
                    @can('acesso stock')
                    <x-nav-link :href="route('stock-items.index')" :active="request()->routeIs('stock-items.*')" class="nav-item">
                        <i class="fas fa-boxes ni-icon"></i><span class="ni-text">Stock</span>
                    </x-nav-link>
                    @endcan
                    @can('acesso movimentos')
                    <x-nav-link :href="route('movimentos.index')" :active="request()->routeIs('movimentos.*')" class="nav-item">
                        <i class="fas fa-arrow-right-arrow-left ni-icon"></i><span class="ni-text">Movimentos</span>
                    </x-nav-link>
                    @endcan
                </div>
                <div class="sb-flyout">
                    <div class="sb-flyout-label">Stock / Armazém</div>
                    @can('acesso stock')
                    <a href="{{ route('stock-items.index') }}"><i class="fas fa-boxes"></i> Stock</a>
                    @endcan
                    @can('acesso movimentos')
                    <a href="{{ route('movimentos.index') }}"><i class="fas fa-arrow-right-arrow-left"></i> Movimentos</a>
                    @endcan
                </div>
            </div>
            @endcanany

            {{-- Pedidos / Requisições --}}
            @canany(['acesso pedidos', 'acesso fornecedores', 'acesso requisicoes', 'requisicoes-material'])
            <div class="sb-dropdown"
                 x-data="{ open: {{ request()->routeIs('suppliers.*', 'compras.*', 'requisicao.*', 'requisicoes.*', 'requisicoes-material.*') ? 'true' : 'false' }} }">
                <div class="sb-dropdown-trigger" :class="open ? 'open' : ''" @click="open = !open">
                    <i class="fas fa-shopping-cart ni-icon"></i>
                    <span class="ni-text">Pedidos / Requisições</span>
                    @can('acesso pedidos')<span class="ni-badge {{ $novidades['pedidos'] > 0 ? '' : 'is-zero' }}" data-novidades="pedidos" title="Pedidos internos com novidades">{{ $novidades['pedidos'] }}</span>
                    <span class="sb-dot {{ $novidades['pedidos'] > 0 ? '' : 'is-zero' }}" data-novidades-dot="pedidos"></span>@endcan
                    <i class="fas fa-chevron-right sb-chevron"></i>
                </div>
                <div x-show="open" x-cloak x-collapse class="sb-dropdown-items">

                    @can('acesso pedidos')
                    <x-nav-link :href="route('compras.index')" :active="request()->routeIs('compras.index')" class="nav-item">
                        <i class="fas fa-list-ul ni-icon"></i><span class="ni-text">Pedidos Internos</span>
                        <span class="ni-badge {{ $novidades['pedidos'] > 0 ? '' : 'is-zero' }}" data-novidades="pedidos">{{ $novidades['pedidos'] }}</span>
                    </x-nav-link>
                    @endcan

                    @can('acesso fornecedores')
                    <x-nav-link :href="route('suppliers.index')" :active="request()->routeIs('suppliers.*')" class="nav-item">
                        <i class="fas fa-truck ni-icon"></i><span class="ni-text">Fornecedores</span>
                    </x-nav-link>
                    @endcan
                    @can('acesso requisicoes')
                    <x-nav-link :href="route('requisicoes.create')" :active="request()->routeIs('requisicoes.create')" class="nav-item">
                        <i class="fas fa-plus-circle ni-icon"></i><span class="ni-text">Nova Requisição</span>
                    </x-nav-link>
                    <x-nav-link :href="route('requisicoes.index')" :active="request()->routeIs('requisicoes.index')" class="nav-item">
                        <i class="fas fa-list ni-icon"></i><span class="ni-text">Lista de Requisições</span>
                    </x-nav-link>
                    @endcan

                    @can('requisicoes-material')
                    <x-nav-link :href="route('requisicoes-material.index')"
                        :active="request()->routeIs('requisicoes-material.*')" class="nav-item">
                        <i class="fas fa-dolly ni-icon"></i>
                        <span class="ni-text">Req. de Material</span>
                    </x-nav-link>
                    @endcan

                </div>
                <div class="sb-flyout">
                    <div class="sb-flyout-label">Pedidos / Requisições</div>
                    @can('acesso pedidos')
                    <a href="{{ route('compras.index') }}"><i class="fas fa-list-ul"></i> Pedidos Internos <span class="ni-badge {{ $novidades['pedidos'] > 0 ? '' : 'is-zero' }}" data-novidades="pedidos">{{ $novidades['pedidos'] }}</span></a>
                    @endcan
                    @can('requisicoes-material')
                    <a href="{{ route('requisicoes-material.index') }}"><i class="fas fa-dolly"></i> Req. de Material</a>
                    @endcan
                    @can('acesso fornecedores')
                    <a href="{{ route('suppliers.index') }}"><i class="fas fa-truck"></i> Fornecedores</a>
                    @endcan
                    @can('acesso requisicoes')
                    <a href="{{ route('requisicoes.create') }}"><i class="fas fa-plus-circle"></i> Nova Requisição</a>
                    <a href="{{ route('requisicoes.index') }}"><i class="fas fa-list"></i> Lista de Requisições</a>
                    @endcan
                </div>
            </div>
            @endcanany

            {{-- Combustível --}}
            @canany(['acesso combustivel', 'aprovar-combustivel', 'combustivel medias', 'combustivel frota'])
            @php $porAprovar = auth()->user()->can('aprovar-combustivel') ? \App\Models\FuelRequest::pendentes()->count() : 0; @endphp
            <div class="sb-dropdown" x-data="{ open: {{ request()->routeIs('fuel.*') ? 'true' : 'false' }} }">
                <div class="sb-dropdown-trigger" :class="open ? 'open' : ''" @click="open = !open">
                    <i class="fas fa-gas-pump ni-icon"></i>
                    <span class="ni-text">Gestão de Combustível</span>
                    @can('aprovar-combustivel')<span class="ni-badge {{ $porAprovar > 0 ? '' : 'is-zero' }}" data-por-aprovar title="Pedidos por aprovar">{{ $porAprovar }}</span>@endcan
                    <i class="fas fa-chevron-right sb-chevron"></i>
                </div>
                @php
                    $menuMedias = ['camioes' => ['Médias: Camiões', 'fa-truck'], 'viaturas' => ['Médias: Viaturas', 'fa-car-side'], 'maquinas' => ['Médias: Máquinas', 'fa-tractor']];
                @endphp
                <div x-show="open" x-cloak x-collapse class="sb-dropdown-items">
                    @can('acesso combustivel')
                    <x-nav-link :href="route('fuel.index')" :active="request()->routeIs('fuel.index')" class="nav-item">
                        <i class="fas fa-exchange-alt ni-icon"></i>
                        <span class="ni-text">Movimentos</span>
                    </x-nav-link>
                    @endcan
                    @can('aprovar-combustivel')
                    <x-nav-link :href="route('fuel.aprovacoes')" :active="request()->routeIs('fuel.aprovacoes')" class="nav-item">
                        <i class="fas fa-check-double ni-icon"></i>
                        <span class="ni-text">Aprovar pedidos</span>
                        <span class="ni-badge {{ $porAprovar > 0 ? '' : 'is-zero' }}" data-por-aprovar>{{ $porAprovar }}</span>
                    </x-nav-link>
                    @endcan
                    @can('combustivel medias')
                    @foreach($menuMedias as $g => [$rotulo, $icone])
                    <x-nav-link :href="route('fuel.medias', $g)" :active="request()->routeIs('fuel.medias', 'fuel.medias.folha') && request()->route('grupo') === $g" class="nav-item">
                        <i class="fas {{ $icone }} ni-icon"></i>
                        <span class="ni-text">{{ $rotulo }}</span>
                    </x-nav-link>
                    @endforeach
                    @endcan
                    @can('combustivel frota')
                    <x-nav-link :href="route('fuel.equipamentos')" :active="request()->routeIs('fuel.equipamentos')" class="nav-item">
                        <i class="fas fa-id-card ni-icon"></i>
                        <span class="ni-text">Frota e proprietários</span>
                    </x-nav-link>
                    @endcan
                </div>
                <div class="sb-flyout">
                    <div class="sb-flyout-label">Gestão de Combustível</div>
                    @can('acesso combustivel')
                    <a href="{{ route('fuel.index') }}"><i class="fas fa-exchange-alt"></i> Movimentos</a>
                    @endcan
                    @can('aprovar-combustivel')
                    <a href="{{ route('fuel.aprovacoes') }}"><i class="fas fa-check-double"></i> Aprovar pedidos</a>
                    @endcan
                    @can('combustivel medias')
                    @foreach($menuMedias as $g => [$rotulo, $icone])
                    <a href="{{ route('fuel.medias', $g) }}"><i class="fas {{ $icone }}"></i> {{ $rotulo }}</a>
                    @endforeach
                    @endcan
                    @can('combustivel frota')
                    <a href="{{ route('fuel.equipamentos') }}"><i class="fas fa-id-card"></i> Frota e proprietários</a>
                    @endcan
                </div>
            </div>
            @endcanany

            {{-- Viaturas --}}
            @can('acesso viaturas')
            <x-nav-link :href="route('viaturas.index')" :active="request()->routeIs('viaturas.*')" class="nav-item">
                <i class="fas fa-truck-moving ni-icon"></i>
                <span class="ni-text">Docs / Viaturas</span>
            </x-nav-link>
            @endcan

            {{-- Presenças --}}
            @can('acesso presencas')
            <x-nav-link :href="route('presencas.index')" :active="request()->routeIs('presencas.*')" class="nav-item">
                <i class="fas fa-id-badge ni-icon"></i>
                <span class="ni-text">Presenças</span>
            </x-nav-link>
            @endcan

            {{-- Descarga / Navio --}}
            @canany(['acesso discharges', 'dashboard descargas', 'dashboard saidas', 'acesso saidas', 'acesso contentores', 'acesso arquivo'])
            @php
                // Camiões ainda por confirmar na balança (em operações em curso)
                $camioesPendentes = ! auth()->user()->can('acesso discharges') ? 0 : \App\Models\Discharge::whereIn('status', ['pending', 'in_transit'])
                    ->whereHas('operation', fn ($q) => $q->where('status', 'active'))
                    ->count();
                $temSaidas = \Illuminate\Support\Facades\Route::has('saidas.index');
                $temContentores = \Illuminate\Support\Facades\Route::has('contentores.index');
                // Dashboards só aparecem quando as rotas já existem (evita erro 500 no menu)
                $temDashboards = \Illuminate\Support\Facades\Route::has('dashboard.descargas')
                              && \Illuminate\Support\Facades\Route::has('dashboard.saidas');
            @endphp
            <div class="sb-dropdown"
                 x-data="{ open: {{ request()->routeIs('operations.*', 'discharges.*', 'saidas.*', 'contentores.*', 'dashboard.descargas', 'dashboard.saidas') ? 'true' : 'false' }} }">
                <div class="sb-dropdown-trigger" :class="open ? 'open' : ''" @click="open = !open" style="position:relative;">
                    <i class="fas fa-ship ni-icon"></i>
                    <span class="ni-text">Descarga / Navio</span>
                    {{-- Os badges existem sempre; a classe is-zero esconde-os a zero (o auto refresh actualiza-os via data-pendentes) --}}
                    <span class="ni-badge {{ $camioesPendentes > 0 ? '' : 'is-zero' }}" data-pendentes
                          title="Camiões por confirmar na balança">{{ $camioesPendentes }}</span>
                    <span class="sb-dot {{ $camioesPendentes > 0 ? '' : 'is-zero' }}" data-pendentes-dot></span>
                    <i class="fas fa-chevron-right sb-chevron"></i>
                </div>
                <div x-show="open" x-cloak x-collapse class="sb-dropdown-items">
                    @if($temDashboards)
                    @can('dashboard descargas')
                    <x-nav-link :href="route('dashboard.descargas')"
                        :active="request()->routeIs('dashboard.descargas')" class="nav-item">
                        <i class="fas fa-chart-line ni-icon"></i>
                        <span class="ni-text">Dashboard Descargas</span>
                    </x-nav-link>
                    @endcan
                    @can('dashboard saidas')
                    <x-nav-link :href="route('dashboard.saidas')"
                        :active="request()->routeIs('dashboard.saidas')" class="nav-item">
                        <i class="fas fa-chart-pie ni-icon"></i>
                        <span class="ni-text">Dashboard Saídas</span>
                    </x-nav-link>
                    @endcan
                    @endif
                    @can('acesso discharges')
                    <x-nav-link :href="route('operations.index')"
                        :active="request()->routeIs('operations.index', 'operations.show', 'discharges.*')" class="nav-item">
                        <i class="fas fa-anchor ni-icon"></i>
                        <span class="ni-text">Operações</span>
                        <span class="ni-badge {{ $camioesPendentes > 0 ? '' : 'is-zero' }}" data-pendentes
                              title="Camiões por confirmar na balança">{{ $camioesPendentes }}</span>
                    </x-nav-link>
                    @endcan
                    @if($temSaidas)
                    @can('acesso saidas')
                    <x-nav-link :href="route('saidas.index')"
                        :active="request()->routeIs('saidas.*')" class="nav-item">
                        <i class="fas fa-box-open ni-icon"></i>
                        <span class="ni-text">Saída de carga</span>
                    </x-nav-link>
                    @endcan
                    @endif
                    @if($temContentores)
                    @can('acesso contentores')
                    <x-nav-link :href="route('contentores.index')"
                        :active="request()->routeIs('contentores.*')" class="nav-item">
                        <i class="fas fa-cubes ni-icon"></i>
                        <span class="ni-text">Contentores</span>
                    </x-nav-link>
                    @endcan
                    @endif
                    @can('acesso arquivo')
                    <x-nav-link :href="route('operations.archive')"
                        :active="request()->routeIs('operations.archive')" class="nav-item">
                        <i class="fas fa-archive ni-icon"></i>
                        <span class="ni-text">Arquivo</span>
                    </x-nav-link>
                    @endcan
                </div>
                <div class="sb-flyout">
                    <div class="sb-flyout-label">Descarga / Navio</div>
                    @if($temDashboards)
                    @can('dashboard descargas')
                    <a href="{{ route('dashboard.descargas') }}"><i class="fas fa-chart-line"></i> Dashboard Descargas</a>
                    @endcan
                    @can('dashboard saidas')
                    <a href="{{ route('dashboard.saidas') }}"><i class="fas fa-chart-pie"></i> Dashboard Saídas</a>
                    @endcan
                    @endif
                    @can('acesso discharges')
                    <a href="{{ route('operations.index') }}">
                        <i class="fas fa-anchor"></i> Operações
                        <span class="ni-badge {{ $camioesPendentes > 0 ? '' : 'is-zero' }}" data-pendentes>{{ $camioesPendentes }}</span>
                    </a>
                    @endcan
                    @if($temSaidas)
                    @can('acesso saidas')
                    <a href="{{ route('saidas.index') }}"><i class="fas fa-box-open"></i> Saída de carga</a>
                    @endcan
                    @endif
                    @if($temContentores)
                    @can('acesso contentores')
                    <a href="{{ route('contentores.index') }}"><i class="fas fa-cubes"></i> Contentores</a>
                    @endcan
                    @endif
                    @can('acesso arquivo')
                    <a href="{{ route('operations.archive') }}"><i class="fas fa-archive"></i> Arquivo</a>
                    @endcan
                </div>
            </div>
            @endcanany

            @can('acesso caixa')
            <div class="sb-divider"></div>
            <div class="sb-section">Contabilidade</div>
            <x-nav-link :href="route('caixa.index')" :active="request()->routeIs('caixa.*')" class="nav-item">
                <i class="fas fa-cash-register ni-icon"></i>
                <span class="ni-text">Caixa e Bancos</span>
            </x-nav-link>
            @endcan

            {{-- Conta --}}
            <div class="sb-divider"></div>
            <div class="sb-section">Conta</div>

            <x-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.edit')" class="nav-item">
                <i class="fas fa-user-circle ni-icon"></i>
                <span class="ni-text">Perfil</span>
            </x-nav-link>

            {{-- Admin --}}
            @hasrole('super-admin')
            <div class="sb-section">Administração</div>
            <x-nav-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')" class="nav-item">
                <i class="fas fa-users-cog ni-icon"></i>
                <span class="ni-text">Utilizadores</span>
            </x-nav-link>
            <x-nav-link :href="route('admin.backup.index')" :active="request()->routeIs('admin.backup.*')" class="nav-item">
                <i class="fas fa-database ni-icon"></i>
                <span class="ni-text">Backup BD</span>
            </x-nav-link>
            @endhasrole

        </nav>

        {{-- Footer com utilizador --}}
        <div class="sb-footer">
            <div class="sb-user">
                <div class="sb-avatar">
                    {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                </div>
                <div class="sb-user-info">
                    <div class="sb-user-name">{{ auth()->user()->name ?? 'Utilizador' }}</div>
                    <div class="sb-user-role">{{ auth()->user()->getRoleNames()->first() ?? 'Membro' }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sb-logout">
                    <i class="fas fa-arrow-right-from-bracket" style="font-size:11px;"></i>
                    <span class="sb-logout-text">Terminar sessão</span>
                </button>
            </form>
        </div>

    </aside>

    {{-- ═══════════════════════════════
         MAIN CONTENT
    ═══════════════════════════════ --}}
    <main class="content-area">

        @include('layouts.navigation')

        @if(auth()->user()?->eVisita())
            @include('layouts._visita')
        @endif

        @if (isset($header))
        <div class="page-header">
            {{ $header }}
        </div>
        @endif

        <div class="content-body">
            @hasSection('content')
                @yield('content')
            @else
                {{ $slot }}
            @endif
        </div>

    </main>

</div>

{{-- Scripts --}}
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@include('components.feedback')

<script>
    /* ── Sidebar toggle ── */
    document.addEventListener('DOMContentLoaded', function () {
        var sidebar = document.getElementById('sidebar');
        var btn     = document.getElementById('toggleBtn');

        var abrir   = document.getElementById('sbOpenBtn');
        var gaveta  = window.matchMedia('(max-width: 991.98px)');

        function mostrarGaveta(aberta) {
            document.body.classList.toggle('sb-open', aberta);
            abrir.setAttribute('aria-expanded', aberta ? 'true' : 'false');
        }
        // Na gaveta o menu está sempre completo; "colapsado" só existe em ecrã grande
        function ajustarEcra() {
            mostrarGaveta(false);
            sidebar.classList.toggle('collapsed', !gaveta.matches && localStorage.getItem('sb-collapsed') === '1');
        }
        ajustarEcra();
        gaveta.addEventListener('change', ajustarEcra);

        // Telemóvel/tablet: ao entrar, o menu não abre; o botão do menu pulsa e um balão diz que o menu está ali
        // (uma vez por sessão; some ao fim de 6 s ou ao tocar).
        if (gaveta.matches && !sessionStorage.getItem('sb-dica')) {
            sessionStorage.setItem('sb-dica', '1');
            var bolha = document.createElement('div');
            bolha.className = 'sb-dica-bolha';
            bolha.setAttribute('role', 'status');
            bolha.innerHTML = '<b>O menu está aqui</b><span>Toque para ver todas as páginas</span>';
            function tirarDica() {
                abrir.classList.remove('sb-dica');
                bolha.classList.remove('mostrar');
                setTimeout(function () { bolha.remove(); }, 300);
            }
            setTimeout(function () {
                var r = abrir.getBoundingClientRect();
                bolha.style.top  = (r.bottom + window.scrollY + 12) + 'px';
                bolha.style.left = Math.max(8, r.left) + 'px';
                bolha.style.setProperty('--seta', (r.left + r.width / 2 - Math.max(8, r.left)) + 'px');
                document.body.appendChild(bolha);
                abrir.classList.add('sb-dica');
                requestAnimationFrame(function () { bolha.classList.add('mostrar'); });
            }, 600);
            setTimeout(tirarDica, 6600);
            abrir.addEventListener('click', tirarDica, { once: true });
            bolha.addEventListener('click', function () { tirarDica(); mostrarGaveta(true); });
        }

        abrir.addEventListener('click', function () { mostrarGaveta(true); btn.focus(); });
        document.getElementById('sbBackdrop').addEventListener('click', function () { mostrarGaveta(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && document.body.classList.contains('sb-open')) { mostrarGaveta(false); abrir.focus(); }
        });

        btn.addEventListener('click', function () {
            if (gaveta.matches) { mostrarGaveta(false); abrir.focus(); return; }
            sidebar.classList.toggle('collapsed');
            localStorage.setItem('sb-collapsed', sidebar.classList.contains('collapsed') ? '1' : '0');
        });
    });
</script>

@stack('scripts')
<script src="{{ asset('js/balanca.js') }}?v={{ @filemtime(public_path('js/balanca.js')) }}"></script>
@include('compras._lembrete')
<script>
/* ── Novidades: como no WhatsApp ──
   O número aparece no menu, no título do separador "(3) …", no ícone do separador
   e no ícone da app (quando o site está instalado como app no computador ou no tablet). */
(function () {
    const URL_NOVIDADES = @js(route('novidades'));
    const favicon = document.getElementById('faviconSigi');
    const faviconOriginal = favicon ? favicon.href : null;
    let imagem = null, ultimoTotal = null;

    function pintar(sel, n) {
        document.querySelectorAll(sel).forEach(b => {
            if (!b.classList.contains('sb-dot')) b.textContent = n > 99 ? '99+' : n;
            b.classList.toggle('is-zero', !(n > 0));
        });
    }

    function desenharFavicon(n) {
        if (!favicon || !faviconOriginal) return;
        if (!(n > 0)) { favicon.href = faviconOriginal; return; }
        const desenhar = () => {
            try {
                const c = document.createElement('canvas'); c.width = c.height = 32;
                const g = c.getContext('2d');
                if (imagem && imagem.complete && imagem.naturalWidth) g.drawImage(imagem, 0, 0, 32, 32);
                const texto = n > 9 ? '9+' : String(n);
                g.beginPath(); g.arc(22, 10, 10, 0, Math.PI * 2); g.fillStyle = '#c60a1a'; g.fill();
                g.lineWidth = 2; g.strokeStyle = '#fff'; g.stroke();
                g.fillStyle = '#fff'; g.font = 'bold 13px sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle';
                g.fillText(texto, 22, 11);
                favicon.href = c.toDataURL('image/png');
            } catch (e) { /* imagem de outro domínio: fica o ícone normal */ }
        };
        if (!imagem) { imagem = new Image(); imagem.onload = desenhar; imagem.onerror = desenhar; imagem.src = faviconOriginal; }
        else desenhar();
    }

    function mostrar(d, inicio) {
        const total = Number(d.total) || 0;
        pintar('[data-novidades="pedidos"], [data-novidades-dot="pedidos"]', Number(d.pedidos) || 0);
        if (document.querySelector('[data-por-aprovar]')) {
            pintar('[data-por-aprovar]', Number(d.combustivel) || 0);
            // A página de aprovações recarrega quando o número muda; ao abrir, já vem certo do servidor
            if (!inicio) document.dispatchEvent(new CustomEvent('por-aprovar', { detail: Number(d.combustivel) || 0 }));
        }
        document.title = (total > 0 ? '(' + (total > 99 ? '99+' : total) + ') ' : '') + document.title.replace(/^\(\d+\+?\)\s*/, '');
        if (total !== ultimoTotal) {
            desenharFavicon(total);
            try {
                if (total > 0 && navigator.setAppBadge) navigator.setAppBadge(total).catch(() => {});
                else if (navigator.clearAppBadge) navigator.clearAppBadge().catch(() => {});
            } catch (e) { /* navegador sem suporte */ }
        }
        ultimoTotal = total;
        document.dispatchEvent(new CustomEvent('novidades', { detail: d }));
    }

    let aPedir = false;
    async function atualizar() {
        if (aPedir) return;
        aPedir = true;
        try {
            const r = await fetch(URL_NOVIDADES, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (r.ok) mostrar(await r.json());
        } catch (e) { /* sem rede: fica o último número */ }
        aPedir = false;
    }
    // Qualquer página pode pedir uma actualização logo a seguir a abrir ou responder a algo
    window.atualizarNovidades = atualizar;

    mostrar(@json($novidades), true);
    // Com a página à vista: a cada 15 s. Noutro separador continua, mais devagar, para o "(3)" aparecer no título
    let ultimo = Date.now();
    setInterval(() => {
        const espera = document.hidden ? 60000 : 15000;
        if (Date.now() - ultimo >= espera) { ultimo = Date.now(); atualizar(); }
    }, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { ultimo = Date.now(); atualizar(); } });
})();
</script>
</body>
</html>