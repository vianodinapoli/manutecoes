<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">

@php
    // Cargo de cada pessoa: chave, nome, ícone (usado nos filtros e nos selos)
    $cargoDe = function ($u) {
        if ($u->hasRole('super-admin')) return ['super-admin', 'Super Admin', 'bi-shield-fill-check'];
        if ($u->hasRole('admin'))       return ['admin', 'Administrador', 'bi-shield-lock-fill'];
        if ($u->hasRole('gestor'))      return ['gestor', 'Gestor', 'bi-briefcase-fill'];
        if ($u->hasRole('visita'))      return ['visita', 'Visita', 'bi-eye-fill'];
        return ['utilizador', 'Utilizador', 'bi-person-fill'];
    };
    $contagem = $users->groupBy(fn ($u) => $cargoDe($u)[0])->map->count();
    $filtros = [
        'super-admin' => 'Super Admin', 'admin' => 'Administradores', 'gestor' => 'Gestores',
        'utilizador' => 'Utilizadores', 'visita' => 'Visitas',
    ];
    $coresAvatar = ['#1a56db', '#0e9f6e', '#d97706', '#7c3aed', '#db2777', '#0891b2', '#475569', '#dc2626'];
    $iniciais = function ($nome) {
        $p = preg_split('/\s+/', trim($nome));
        return mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    };
@endphp

<style>
    .us-wrap { max-width: 1280px; margin: 0 auto; }
    .us-topo { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:18px; }
    .us-eyebrow { font-size:.66rem; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; margin-bottom:4px; }
    .us-titulo { font-size:1.45rem; font-weight:800; color:#0f172a; letter-spacing:-.4px; margin:0; }
    .us-sub { font-size:.82rem; color:#64748b; margin:3px 0 0; }
    .us-btn-novo { background:#1a56db; color:#fff; border:0; border-radius:10px; padding:10px 18px; font-size:.85rem; font-weight:700;
        display:inline-flex; align-items:center; gap:8px; box-shadow:0 6px 16px rgba(26,86,219,.25); transition:background .15s, transform .15s; }
    .us-btn-novo:hover { background:#1648b8; transform:translateY(-1px); }

    .us-resumo { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin-bottom:18px; }
    .us-num { background:#fff; border:1px solid #e6e9f0; border-radius:14px; padding:14px 16px; display:flex; align-items:center; gap:12px; }
    .us-num-ic { width:38px; height:38px; border-radius:11px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
    .us-num b { display:block; font-size:1.35rem; font-weight:800; color:#0f172a; line-height:1.1; }
    .us-num span { font-size:.74rem; color:#64748b; font-weight:600; }

    .us-card { background:#fff; border:1px solid #e6e9f0; border-radius:16px; box-shadow:0 1px 3px rgba(15,23,42,.04); overflow:hidden; }
    .us-barra { display:flex; gap:12px; align-items:center; flex-wrap:wrap; padding:14px 18px; border-bottom:1px solid #eef1f5; }
    .us-busca { position:relative; flex:1 1 240px; max-width:360px; }
    .us-busca i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.85rem; }
    .us-busca input { width:100%; border:1px solid #dfe3ea; border-radius:10px; padding:9px 12px 9px 34px; font-size:.84rem; color:#0f172a; background:#f8fafc; }
    .us-busca input:focus { outline:none; border-color:#93b4f5; background:#fff; box-shadow:0 0 0 .2rem rgba(26,86,219,.12); }
    .us-pills { display:flex; gap:6px; flex-wrap:wrap; }
    .us-pill { border:1px solid #e2e8f0; background:#fff; color:#475569; border-radius:999px; padding:6px 12px; font-size:.76rem; font-weight:600; display:inline-flex; align-items:center; gap:6px; transition:all .15s; white-space:nowrap; flex-shrink:0; }
    .us-pill:hover { border-color:#cbd5e1; background:#f8fafc; }
    .us-pill.on { background:#0f172a; border-color:#0f172a; color:#fff; }
    .us-pill small { font-size:.7rem; opacity:.7; font-weight:700; }

    .us-cab, .us-linha { display:grid; grid-template-columns: minmax(240px,1.6fr) minmax(140px,1fr) 150px minmax(200px,1.4fr) 124px; gap:6px 16px; align-items:center; padding:0 18px; }
    .us-cab { font-size:.64rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; background:#f8fafc; border-bottom:1px solid #eef1f5; padding-top:10px; padding-bottom:10px; }
    .us-linha { padding-top:8px; padding-bottom:8px; border-bottom:1px solid #f1f4f8; transition:background .12s; }
    .us-linha:last-child { border-bottom:0; }
    .us-linha:hover { background:#fafbfd; }

    .us-pessoa { display:flex; align-items:center; gap:12px; min-width:0; }
    .us-av { width:32px; height:32px; border-radius:9px; font-size:.72rem !important; color:#fff; font-weight:800; font-size:.82rem; display:flex; align-items:center; justify-content:center; flex-shrink:0; letter-spacing:.3px; }
    .us-nome { font-weight:700; font-size:.84rem; line-height:1.25; color:#0f172a; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
    .us-voce { font-size:.62rem; font-weight:700; background:#ecfdf5; color:#047857; border-radius:6px; padding:1px 7px; }
    .us-email { font-size:.76rem; color:#64748b; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .us-desde { display:none; }
    .us-avw { position:relative; flex-shrink:0; }
    .us-on { position:absolute; right:-3px; bottom:-3px; width:12px; height:12px; border-radius:50%; background:#22c55e; border:2px solid #fff; box-shadow:0 0 0 0 rgba(34,197,94,.6); animation:usPulso 2s infinite; }
    @keyframes usPulso { 0%{box-shadow:0 0 0 0 rgba(34,197,94,.55)} 70%{box-shadow:0 0 0 6px rgba(34,197,94,0)} 100%{box-shadow:0 0 0 0 rgba(34,197,94,0)} }
    .us-orig { display:flex; flex-wrap:wrap; gap:4px 10px; margin-top:2px; }
    .us-o { display:inline-flex; align-items:center; gap:4px; font-size:.68rem; color:#94a3b8; white-space:nowrap; }
    .us-o i { font-size:.8rem; color:#64748b; }
    .us-o.on { color:#16a34a; font-weight:600; }
    .us-o.on i { color:#16a34a; }
    .us-o.nunca { opacity:.45; }
    .us-pill .us-pdot { display:inline-block; width:8px; height:8px; border-radius:50%; background:#22c55e; margin-right:4px; vertical-align:1px; }
    .us-dep b { display:block; font-size:.8rem; line-height:1.25; color:#334155; font-weight:600; }
    .us-dep span { font-size:.74rem; color:#94a3b8; }

    .us-cargo { display:inline-flex; align-items:center; gap:6px; white-space:nowrap; padding:3px 10px; border-radius:999px; font-size:.72rem; font-weight:700; }
    .us-cargo.super-admin { background:#fef2f2; color:#b91c1c; }
    .us-cargo.admin       { background:#f5f3ff; color:#6d28d9; }
    .us-cargo.gestor      { background:#fffbeb; color:#b45309; }
    .us-cargo.visita      { background:#ecfeff; color:#0e7490; }
    .us-cargo.utilizador  { background:#eff6ff; color:#1d4ed8; }

    .us-chips { display:flex; flex-wrap:wrap; gap:5px; }
    .us-chip { font-size:.7rem; font-weight:600; color:#334155; background:#f1f5f9; border-radius:7px; padding:3px 8px; white-space:nowrap; }
    .us-chip.tudo { background:#ecfdf5; color:#047857; }
    .us-chip.mais { background:#fff; border:1px dashed #cbd5e1; color:#64748b; cursor:help; }
    .us-chip.nada { background:none; color:#a0aec0; font-style:italic; padding-left:0; }

    .us-ver { border:1px solid #e2e8f0; background:#fff; color:#334155; border-radius:8px; padding:3px 10px; font-size:.72rem; font-weight:600; display:inline-flex; align-items:center; gap:6px; transition:all .15s; }
    .us-ver:hover { border-color:#bfdbfe; background:#eff6ff; color:#1a56db; }
    .us-ver[aria-expanded="true"] { background:#eff6ff; border-color:#bfdbfe; color:#1a56db; }
    .us-seta { font-size:.62rem; transition:transform .2s; }
    .us-ver[aria-expanded="true"] .us-seta { transform:rotate(180deg); }
    .us-det { grid-column:1 / -1; display:flex; flex-wrap:wrap; gap:5px; align-items:center; background:#f8fafc; border:1px solid #eef1f5; border-radius:10px; padding:8px 10px; margin:2px 0 4px 44px; }
    .us-det[hidden] { display:none; }
    .us-det-tit { font-size:.66rem; font-weight:700; letter-spacing:.6px; text-transform:uppercase; color:#94a3b8; margin-right:4px; }
    .us-accoes { display:flex; justify-content:flex-end; gap:6px; }
    .us-ic { width:30px; height:30px; font-size:.8rem !important; border-radius:10px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; font-size:.88rem; transition:all .15s; padding:0; }
    .us-ic:hover { background:#eff6ff; border-color:#bfdbfe; color:#1a56db; }
    .us-ic.perigo:hover { background:#fef2f2; border-color:#fecaca; color:#dc2626; }
    .us-ic.principal { background:#1a56db; border-color:#1a56db; color:#fff; }
    .us-ic.principal:hover { background:#1648b8; color:#fff; }

    .us-vazio { padding:40px 20px; text-align:center; color:#94a3b8; font-size:.85rem; display:none; }
    .us-nota { margin-top:14px; text-align:center; font-size:.74rem; color:#94a3b8; }
    .us-aviso { border-radius:12px; padding:11px 16px; font-size:.82rem; display:flex; align-items:center; gap:9px; margin-bottom:16px; }

    @media (max-width: 1100px) {
        .us-cab { display:none; }
        .us-linha { grid-template-columns: 1fr auto; grid-template-areas: "pessoa accoes" "dep cargo" "chips chips"; row-gap:10px; }
        .us-linha > .c-pessoa { grid-area:pessoa; } .us-linha > .c-dep { grid-area:dep; }
        .us-linha > .c-cargo { grid-area:cargo; justify-self:end; } .us-linha > .c-chips { grid-area:chips; }
        .us-linha > .c-accoes { grid-area:accoes; }
        .us-linha { grid-template-areas: "pessoa accoes" "dep cargo" "chips chips" "det det"; }
        .us-det { grid-area:det; margin-left:0; }
    }
    @media (max-width: 560px) {
        .us-titulo { font-size:1.2rem; }
        .us-btn-novo { width:100%; justify-content:center; }
        .us-resumo { grid-template-columns:1fr 1fr; }
        .us-busca { max-width:none; }
        .us-pills { flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px; }
        .us-linha { padding-left:14px; padding-right:14px; }
    }

    /* ── Janelas de criar / editar (mesmo acabamento do resto do sistema) ── */
    .modal-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,.45); z-index:1050; align-items:flex-start; justify-content:center; padding:24px 16px; overflow-y:auto; }
    .modal-overlay.show { display:flex; }
    .modal-box { background:#fff; border-radius:18px; width:100%; max-width:640px; box-shadow:0 24px 60px rgba(15,23,42,.18); animation:modalIn .2s ease; margin:auto; overflow:hidden; }
    @keyframes modalIn { from{opacity:0;transform:translateY(12px) scale(.98)} to{opacity:1;transform:none} }
    .modal-box .modal-header { padding:18px 24px; border-bottom:1px solid #e6e9f0; display:flex; align-items:center; justify-content:space-between; gap:12px; }
    .modal-box .modal-title { font-size:1.05rem; font-weight:800; color:#0f172a; display:flex; align-items:center; gap:10px; }
    .modal-box .modal-title .mt-ic { width:34px; height:34px; border-radius:10px; background:#eff6ff; color:#1a56db; display:inline-flex; align-items:center; justify-content:center; font-size:.95rem; }
    .modal-subtitle { font-size:.76rem; color:#64748b; margin-top:2px; font-weight:500; }
    .modal-close { background:#f1f5f9; border:none; cursor:pointer; color:#64748b; width:34px; height:34px; border-radius:10px; font-size:.9rem; }
    .modal-close:hover { background:#e2e8f0; color:#0f172a; }
    .modal-box .modal-body { padding:20px 24px; }
    .modal-box .modal-footer { padding:14px 24px; border-top:1px solid #e6e9f0; display:flex; justify-content:flex-end; gap:8px; background:#fafbfd; }
    .form-label-sm { font-size:.78rem; font-weight:600; color:#334155; margin-bottom:5px; display:block; }
    .form-input { width:100%; padding:9px 12px; border:1px solid #dfe3ea; border-radius:9px; font-size:.85rem; color:#0f172a; transition:border-color .15s, box-shadow .15s; background:#fff; }
    .form-input:focus { outline:none; border-color:#93b4f5; box-shadow:0 0 0 .2rem rgba(26,86,219,.12); }
    .form-input.invalido { border-color:#f87171; background:#fffafa; }
    .form-input.invalido:focus { border-color:#ef4444; box-shadow:0 0 0 .2rem rgba(239,68,68,.12); }
    .form-input.valido { border-color:#6ee7b7; }
    .campo-erro { font-size:.74rem; color:#b91c1c; margin-top:4px; display:flex; gap:5px; align-items:flex-start; }
    .campo-ok { font-size:.74rem; color:#047857; margin-top:4px; }
    .form-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    .mb-14 { margin-bottom:14px; }
    .modulos-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; }
    .modulo-check { border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; cursor:pointer; transition:all .15s; display:flex; align-items:center; gap:9px; background:#fff; }
    .modulo-check:hover { border-color:#bfdbfe; background:#f8fbff; }
    .modulo-check input[type=checkbox] { accent-color:#1a56db; width:15px; height:15px; flex-shrink:0; cursor:pointer; }
    .modulo-check.checked { border-color:#1a56db; background:#eff6ff; }
    .modulo-label { font-size:.74rem; font-weight:600; color:#334155; display:flex; align-items:center; gap:6px; line-height:1.3; }
    .modulo-label i { color:#1a56db; font-size:.75rem; width:14px; flex-shrink:0; }
    .modulo-grupo { margin-bottom:12px; }
    .modulo-todos { background:none; border:0; padding:4px 0; margin-bottom:4px; font-size:.74rem; font-weight:700; color:#334155; text-decoration:underline; text-underline-offset:3px; text-decoration-color:#cbd5e1; cursor:pointer; }
    .modulo-todos:hover { color:#1a56db; }
    .modulos-note { font-size:.74rem; color:#64748b; margin-top:6px; }
    .section-title { font-size:.68rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; margin:4px 0 12px; display:flex; align-items:center; gap:7px; }
    .section-title::after { content:''; flex:1; height:1px; background:#eef1f5; }
    .btn-cancel { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:9px 18px; font-size:.84rem; font-weight:600; color:#475569; cursor:pointer; }
    .btn-cancel:hover { background:#f1f5f9; }
    .btn-save, .btn-save-dark { background:#1a56db; color:#fff; border:none; border-radius:10px; padding:9px 20px; font-size:.84rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:7px; }
    .btn-save:hover, .btn-save-dark:hover { background:#1648b8; }
    .required-star { color:#dc2626; margin-left:2px; }
    @media (max-width:768px) {
        .form-row-2 { grid-template-columns:1fr; }
        .modulos-grid { grid-template-columns:repeat(2,1fr); }
    }
</style>

<div class="container-fluid py-3 px-3 px-md-4">
<div class="us-wrap">

    {{-- TOPO --}}
    <div class="us-topo">
        <div>
            <div class="us-eyebrow">Administração</div>
            <h1 class="us-titulo">Utilizadores</h1>
            <p class="us-sub">Quem entra no sistema e que páginas pode ver e usar.</p>
        </div>
        <button class="us-btn-novo" onclick="abrirCriar()">
            <i class="bi bi-person-plus-fill"></i> Novo utilizador
        </button>
    </div>

    @if(session('success'))
    <div class="us-aviso" style="background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;">
        <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
    </div>
    @endif
    @if($errors->any() && ! in_array(old('_modal'), ['criar', 'editar'], true))
    <div class="us-aviso" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;">
        <i class="bi bi-exclamation-circle-fill"></i> {{ $errors->first() }}
    </div>
    @endif
    @if(session('error'))
    <div class="us-aviso" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;">
        <i class="bi bi-exclamation-circle-fill"></i> {{ session('error') }}
    </div>
    @endif

    {{-- RESUMO --}}
    <div class="us-resumo">
        <div class="us-num">
            <div class="us-num-ic" style="background:#eff6ff;color:#1a56db;"><i class="bi bi-people-fill"></i></div>
            <div><b>{{ $users->count() }}</b><span>Utilizadores</span></div>
        </div>
        <div class="us-num">
            <div class="us-num-ic" style="background:#fef2f2;color:#b91c1c;"><i class="bi bi-shield-fill-check"></i></div>
            <div><b>{{ ($contagem['super-admin'] ?? 0) + ($contagem['admin'] ?? 0) }}</b><span>Administração</span></div>
        </div>
        <div class="us-num">
            <div class="us-num-ic" style="background:#fffbeb;color:#b45309;"><i class="bi bi-briefcase-fill"></i></div>
            <div><b>{{ $contagem['gestor'] ?? 0 }}</b><span>Gestores</span></div>
        </div>
        <div class="us-num">
            <div class="us-num-ic" style="background:#f1f5f9;color:#475569;"><i class="bi bi-person-fill"></i></div>
            <div><b>{{ ($contagem['utilizador'] ?? 0) + ($contagem['visita'] ?? 0) }}</b><span>Utilizadores e visitas</span></div>
        </div>
    </div>

    {{-- LISTA --}}
    <div class="us-card">
        <div class="us-barra">
            <label class="us-busca">
                <i class="bi bi-search"></i>
                <input type="search" id="us-busca" placeholder="Procurar por nome, email ou departamento" oninput="usFiltrar()">
            </label>
            <div class="us-pills" id="us-pills">
                <button type="button" class="us-pill on" data-cargo="" onclick="usCargo(this)">Todos <small>{{ $users->count() }}</small></button>
                @php $nOnline = $users->filter(fn ($u) => $u->ultimo_acesso && $u->ultimo_acesso->gt(now()->subMinutes(\App\Http\Middleware\RegistarAcesso::ONLINE_MINUTOS)))->count(); @endphp
                <button type="button" class="us-pill" data-cargo="__online__" onclick="usCargo(this)" title="Usaram a plataforma nos últimos {{ \App\Http\Middleware\RegistarAcesso::ONLINE_MINUTOS }} minutos"><span class="us-pdot"></span>Online <small>{{ $nOnline }}</small></button>
                @foreach($filtros as $chave => $nome)
                    @if(($contagem[$chave] ?? 0) > 0)
                    <button type="button" class="us-pill" data-cargo="{{ $chave }}" onclick="usCargo(this)">{{ $nome }} <small>{{ $contagem[$chave] }}</small></button>
                    @endif
                @endforeach
            </div>
        </div>

        <div class="us-cab">
            <div>Utilizador</div>
            <div>Departamento</div>
            <div>Cargo</div>
            <div>Páginas</div>
            <div class="text-end">Ações</div>
        </div>

        <div id="us-lista">
        @foreach($users as $user)
            @php
                $isSelf        = $user->id === auth()->id();
                $isSuperAdmin  = $user->hasRole('super-admin');
                $isGestor      = $user->hasRole('gestor');
                $permsDirectas = $user->getDirectPermissions()->pluck('name');
                [$cargoChave, $cargoNome, $cargoIcone] = $cargoDe($user);
                $nomesPaginas  = $permsDirectas->map(fn ($p) => $modulos[$p]['label'] ?? $p)->values();
                $cor           = $coresAvatar[crc32($user->email) % count($coresAvatar)];
                $busca         = mb_strtolower($user->name.' '.$user->email.' '.$user->departamento.' '.$user->funcao);
                $online        = $user->ultimo_acesso && $user->ultimo_acesso->gt(now()->subMinutes(\App\Http\Middleware\RegistarAcesso::ONLINE_MINUTOS));
            @endphp
            <div class="us-linha" data-cargo="{{ $cargoChave }}" data-online="{{ $online ? 1 : 0 }}" data-busca="{{ $busca }}">
                <div class="c-pessoa us-pessoa">
                    <div class="us-avw" title="{{ $online ? 'Online agora' : 'Offline' }}"><div class="us-av" style="background:{{ $cor }};">{{ $iniciais($user->name) }}</div>@if($online)<span class="us-on" aria-label="Online"></span>@endif</div>
                    <div style="min-width:0;">
                        <div class="us-nome">{{ $user->name }} @if($isSelf)<span class="us-voce">Você</span>@endif</div>
                        <div class="us-email" title="{{ $user->email }}">{{ $user->email }}</div>
                        <div class="us-desde">Desde {{ $user->created_at->format('d/m/Y') }}</div>
                        @php
                            // Por onde entrou: app (tablet/telefone) e central (computador)
                            $origens = [
                                ['bi-phone', 'App (app.femoperacoes.com)', $user->ultimo_acesso_app],
                                ['bi-laptop', 'Central (femoperacoes.com)', $user->ultimo_acesso_central],
                            ];
                        @endphp
                        <div class="us-orig">
                            @foreach($origens as [$icone, $nomeOrigem, $em])
                                @php $agora = $em && $em->gt(now()->subMinutes(\App\Http\Middleware\RegistarAcesso::ONLINE_MINUTOS)); @endphp
                                <span class="us-o {{ $agora ? 'on' : '' }} {{ $em ? '' : 'nunca' }}"
                                      title="{{ $nomeOrigem }}: {{ $em ? ($agora ? 'online agora' : 'último acesso '.$em->timezone('Africa/Maputo')->format('d/m/Y H:i')) : 'nunca entrou' }}">
                                    <i class="bi {{ $icone }}"></i>{{ $em ? ($agora ? 'agora' : $em->locale('pt')->shortRelativeToNowDiffForHumans()) : '—' }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="c-dep us-dep">
                    <b>{{ $user->departamento ?: '—' }}</b>
                    <span>{{ $user->funcao ?: '' }}</span>
                </div>

                <div class="c-cargo">
                    <span class="us-cargo {{ $cargoChave }}"><i class="bi {{ $cargoIcone }}"></i> {{ $cargoNome }}</span>
                </div>

                @php
                    // O que se mostra ao abrir: páginas (ou avisos, no gestor)
                    $detalhe = $isGestor
                        ? collect($user->avisos_sempre ?? [])->map(fn ($a) => \Illuminate\Support\Str::before($tiposAvisos[$a] ?? $a, ' ('))
                        : ($isSuperAdmin ? collect() : $nomesPaginas);
                    $rotulo = $isGestor
                        ? ($detalhe->count() === 1 ? '1 aviso' : $detalhe->count().' avisos')
                        : ($detalhe->count() === 1 ? '1 página' : $detalhe->count().' páginas');
                @endphp
                <div class="c-chips us-chips">
                    @if($isSuperAdmin)
                        <span class="us-chip tudo"><i class="bi bi-infinity me-1"></i>Acesso total</span>
                    @else
                        @if($isGestor)<span class="us-chip tudo"><i class="bi bi-infinity me-1"></i>Todas as páginas</span>@endif
                        @if($user->hasRole('visita'))<span class="us-chip tudo"><i class="bi bi-eye me-1"></i>Só ver</span>@endif
                        @if($detalhe->isNotEmpty())
                            <button type="button" class="us-ver" aria-expanded="false" aria-controls="us-det-{{ $user->id }}" onclick="usVer(this)">
                                <i class="bi {{ $isGestor ? 'bi-bell' : 'bi-grid' }}"></i> {{ $rotulo }} <i class="bi bi-chevron-down us-seta"></i>
                            </button>
                        @elseif(! $isGestor)
                            <span class="us-chip nada">Nenhuma página</span>
                        @endif
                    @endif
                </div>

                <div class="c-accoes us-accoes">
                    <button class="us-ic principal" title="Editar dados e permissões" aria-label="Editar {{ $user->name }}" onclick="abrirEditar({{ $user->id }})">
                        <i class="bi bi-pencil-fill"></i>
                    </button>
                    @if($emailActivo)
                    <form action="{{ route('admin.users.boas-vindas', $user) }}" method="POST">
                        @csrf
                        <button type="submit" class="us-ic" title="Enviar email de boas-vindas" aria-label="Enviar email de boas-vindas a {{ $user->name }}"
                                data-premir="Enviar email a {{ $user->name }}?" data-premir-tipo="info" data-premir-botao="Enviar"
                                data-premir-texto="Vai para {{ $user->email }}, com um link novo (48 h) para criar a palavra-passe e o QR code da app.">
                            <i class="bi bi-envelope"></i>
                        </button>
                    </form>
                    @endif
                    @if(!$isSelf)
                    <form action="{{ route('admin.users.destroy', $user) }}" method="POST">
                        @csrf @method('DELETE')
                        <button type="submit" class="us-ic perigo" title="Apagar utilizador" aria-label="Apagar {{ $user->name }}"
                                data-premir="Apagar {{ $user->name }}?"
                                data-premir-texto="O utilizador é apagado permanentemente.">
                            <i class="bi bi-trash3"></i>
                        </button>
                    </form>
                    @endif
                </div>
                @if($detalhe->isNotEmpty())
                <div class="us-det" id="us-det-{{ $user->id }}" hidden>
                    <span class="us-det-tit">{{ $isGestor ? 'Avisos que recebe sempre' : 'Páginas que pode ver e usar' }}</span>
                    @foreach($detalhe as $d)<span class="us-chip">{{ $d }}</span>@endforeach
                </div>
                @endif
            </div>

            <script>
                window._userData = window._userData || {};
                window._userData[{{ $user->id }}] = {
                    id:           {{ $user->id }},
                    name:         "{{ addslashes($user->name) }}",
                    email:        "{{ addslashes($user->email) }}",
                    departamento: "{{ addslashes($user->departamento ?? '') }}",
                    funcao:       "{{ addslashes($user->funcao ?? '') }}",
                    role:         "{{ $user->roles->first()?->name ?? 'utilizador' }}",
                    isSelf:       {{ $isSelf ? 'true' : 'false' }},
                    isSuperAdmin: {{ $isSuperAdmin ? 'true' : 'false' }},
                    perms:        {!! json_encode($permsDirectas->values()) !!},
                    avisos:       {!! json_encode(array_values($user->avisos_sempre ?? [])) !!},
                };
            </script>
        @endforeach
        </div>
        <div class="us-vazio" id="us-vazio"><i class="bi bi-search d-block mb-2" style="font-size:1.4rem;"></i>Ninguém encontrado com esse filtro.</div>
    </div>

    <p class="us-nota">
        <i class="bi bi-info-circle"></i> O Super Admin tem acesso a tudo. Os restantes só veem e só usam as páginas que lhes foram atribuídas.
    </p>
</div>
</div>

<script>
    var _usCargo = '';
    function usCargo(b) {
        document.querySelectorAll('#us-pills .us-pill').forEach(function (p) { p.classList.toggle('on', p === b); });
        _usCargo = b.dataset.cargo;
        usFiltrar();
    }
    function usVer(b) {
        var abrir = b.getAttribute('aria-expanded') !== 'true';
        b.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        document.getElementById(b.getAttribute('aria-controls')).hidden = !abrir;
    }
    function usFiltrar() {
        var q = document.getElementById('us-busca').value.trim().toLowerCase(), vistos = 0;
        document.querySelectorAll('#us-lista .us-linha').forEach(function (l) {
            var ok = (!_usCargo || l.dataset.cargo === _usCargo || (_usCargo === '__online__' && l.dataset.online === '1')) && (!q || l.dataset.busca.indexOf(q) !== -1);
            l.style.display = ok ? '' : 'none';
            if (ok) vistos++;
        });
        document.getElementById('us-vazio').style.display = vistos ? 'none' : 'block';
    }
</script>


{{-- ═══════════════════════════════════
     MODAL — CRIAR UTILIZADOR
═══════════════════════════════════ --}}
<div class="modal-overlay" id="modalCriar">
    <div class="modal-box">
        <div class="modal-header">
            <div>
                <div class="modal-title"><span class="mt-ic"><i class="bi bi-person-plus-fill"></i></span><span>Novo utilizador<div class="modal-subtitle">Dados, cargo e páginas que pode usar</div></span></div>
            </div>
            <button class="modal-close" onclick="fecharModal('modalCriar')"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="POST" action="{{ route('admin.users.store') }}" id="formCriar" novalidate>
            @csrf
            <input type="hidden" name="_modal" value="criar">
            <div class="modal-body">

                @if($errors->any() && old('_modal') === 'criar')
                <div class="us-aviso alert-erros" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;margin-bottom:14px;">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <div><b>Não foi guardado:</b>
                        <ul style="margin:4px 0 0;padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                    </div>
                </div>
                @endif

                <div class="section-title"><i class="bi bi-person-fill"></i> Dados pessoais</div>

                <div class="form-row-2 mb-14">
                    <div>
                        <label class="form-label-sm">Nome <span class="required-star">*</span></label>
                        <input type="text" name="name" class="form-input" required placeholder="Nome completo"
                               value="{{ old('name') }}">
                    </div>
                    <div>
                        <label class="form-label-sm">Email <span class="required-star">*</span></label>
                        <input type="email" name="email" class="form-input" required placeholder="email@exemplo.com"
                               value="{{ old('email') }}">
                    </div>
                </div>

                <div class="form-row-2 mb-14">
                    <div>
                        <label class="form-label-sm">Departamento</label>
                        <input type="text" name="departamento" class="form-input" placeholder="Ex: Produção"
                               value="{{ old('departamento') }}">
                    </div>
                    <div>
                        <label class="form-label-sm">Função</label>
                        <input type="text" name="funcao" class="form-input" placeholder="Ex: Técnico"
                               value="{{ old('funcao') }}">
                    </div>
                </div>

                <div class="form-row-2 mb-14">
                    <div>
                        <label class="form-label-sm">Palavra-passe <span class="required-star senha-obrig" style="display:none;">*</span></label>
                        <input type="password" name="password" id="criar-senha" class="form-input" autocomplete="new-password" placeholder="Opcional com o email">
                    </div>
                    <div>
                        <label class="form-label-sm">Confirmar palavra-passe <span class="required-star senha-obrig" style="display:none;">*</span></label>
                        <input type="password" name="password_confirmation" id="criar-senha2" class="form-input" autocomplete="new-password" placeholder="Opcional com o email">
                    </div>
                </div>

                <label class="modulo-check {{ $emailActivo ? 'checked' : '' }}" style="display:flex;align-items:flex-start;gap:10px;margin:-2px 0 16px;padding:12px 14px;">
                    <input type="checkbox" name="enviar_email" value="1" @checked($emailActivo) @disabled(! $emailActivo) id="criar-enviar-email"
                           onchange="this.closest('.modulo-check').classList.toggle('checked', this.checked); _senhaObrigatoria(!this.checked); _validar(this.form, 'criar')">
                    <span>
                        <b style="font-size:.82rem;"><i class="bi bi-envelope me-1"></i>Enviar email de boas-vindas</b>
                        <span style="display:block;font-size:.74rem;color:#64748b;margin-top:2px;">
                            Com os dados de entrada, um botão para a pessoa criar a sua palavra-passe (48 h) e o QR code para instalar a app.
                            Pode deixar a palavra-passe em branco.
                        </span>
                        @unless($emailActivo)
                        <span style="display:block;font-size:.74rem;color:#92400e;margin-top:4px;">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>O servidor ainda não está configurado para enviar emails. Escreva uma palavra-passe.
                        </span>
                        @endunless
                    </span>
                </label>

                <div class="section-title"><i class="bi bi-shield-fill"></i> Cargo</div>

                <div class="mb-14">
                    <label class="form-label-sm">Cargo <span class="required-star">*</span></label>
                    <select name="role" id="criar-role" class="form-input" onchange="togglePermissoesCriar(this.value)">
                        @foreach($roles as $role)
                        <option value="{{ $role->name }}" @selected(old('_modal') === 'criar' && old('role') === $role->name)>{{ $nomesCargos[$role->name] ?? ucfirst(str_replace('-', ' ', $role->name)) }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="cargo-info-criar" class="modulos-note" style="margin:-4px 0 12px;"></div>

                <div id="avisos-section-criar" style="display:none;">
                    <div class="section-title"><i class="bi bi-bell-fill"></i> Avisos que recebe sempre no telemóvel</div>
                    <div class="modulos-grid" style="margin-bottom:12px;">
                        @foreach($tiposAvisos as $tipo => $label)
                        <label class="modulo-check">
                            <input type="checkbox" name="avisos_sempre[]" value="{{ $tipo }}" @checked(old('_modal') === 'criar' && in_array($tipo, old('avisos_sempre', []), true))
                                   onchange="this.closest('.modulo-check').classList.toggle('checked', this.checked)">
                            <span class="modulo-label"><i class="bi bi-bell"></i> {{ $label }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <div id="permissoes-section-criar">
                    <div class="section-title"><i class="bi bi-key-fill"></i> Páginas que pode ver e usar</div>
                    @foreach($grupos as $nomeGrupo => $paginas)
                    <div class="modulo-grupo">
                        <button type="button" class="modulo-todos" onclick="marcarGrupo(this)">{{ $nomeGrupo }}</button>
                        <div class="modulos-grid">
                        @foreach($paginas as $perm => $info)
                        <label class="modulo-check">
                            <input type="checkbox" name="permissoes[]" value="{{ $perm }}" @checked(old('_modal') === 'criar' && in_array($perm, old('permissoes', []), true))
                                   onchange="this.closest('.modulo-check').classList.toggle('checked', this.checked)">
                            <span class="modulo-label">
                                <i class="fas {{ $info['icon'] }}"></i>
                                {{ $info['label'] }}
                            </span>
                        </label>
                        @endforeach
                        </div>
                    </div>
                    @endforeach
                    <p class="modulos-note">
                        <i class="bi bi-info-circle"></i>
                        Só vê no menu e só abre as páginas marcadas. Toque no nome do grupo para marcar todas. “Aprovar pedidos” só vale com o cargo Gestor. Super Admin tem acesso a tudo.
                    </p>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="fecharModal('modalCriar')">Cancelar</button>
                <button type="submit" class="btn-save-dark"><i class="bi bi-person-plus-fill"></i> Criar utilizador</button>
            </div>
        </form>
    </div>
</div>

{{-- ═══════════════════════════════════
     MODAL — EDITAR UTILIZADOR
═══════════════════════════════════ --}}
<div class="modal-overlay" id="modalEditar">
    <div class="modal-box">
        <div class="modal-header">
            <div>
                <div class="modal-title"><span class="mt-ic"><i class="bi bi-person-gear"></i></span><span>Editar utilizador<div class="modal-subtitle" id="modal-subtitle">Dados e permissões de acesso</div></span></div>
            </div>
            <button class="modal-close" onclick="fecharModal('modalEditar')"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="POST" id="formEditar" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="_modal" value="editar">
            <input type="hidden" name="_user" id="edit-user-id" value="">
            <div class="modal-body">

                @if($errors->any() && old('_modal') === 'editar')
                <div class="us-aviso alert-erros" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;margin-bottom:14px;">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <div><b>Não foi guardado:</b>
                        <ul style="margin:4px 0 0;padding-left:18px;">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                    </div>
                </div>
                @endif

                <div class="section-title"><i class="bi bi-person-fill"></i> Dados pessoais</div>

                <div class="form-row-2 mb-14">
                    <div>
                        <label class="form-label-sm">Nome <span class="required-star">*</span></label>
                        <input type="text" name="name" id="edit-name" class="form-input" required>
                    </div>
                    <div>
                        <label class="form-label-sm">Email <span class="required-star">*</span></label>
                        <input type="email" name="email" id="edit-email" class="form-input" required>
                    </div>
                </div>

                <div class="form-row-2 mb-14">
                    <div>
                        <label class="form-label-sm">Departamento</label>
                        <input type="text" name="departamento" id="edit-departamento" class="form-input" placeholder="Ex: Produção">
                    </div>
                    <div>
                        <label class="form-label-sm">Função</label>
                        <input type="text" name="funcao" id="edit-funcao" class="form-input" placeholder="Ex: Técnico">
                    </div>
                </div>

                <div class="form-row-2 mb-14">
                    <div>
                        <label class="form-label-sm">Nova palavra-passe <span style="font-weight:400;text-transform:none;letter-spacing:0;color:#94a3b8;">(vazio = não altera)</span></label>
                        <input type="password" name="password" id="edit-password" class="form-input" autocomplete="new-password">
                    </div>
                    <div>
                        <label class="form-label-sm">Confirmar palavra-passe</label>
                        <input type="password" name="password_confirmation" class="form-input" autocomplete="new-password">
                    </div>
                </div>

                <div class="section-title"><i class="bi bi-shield-fill"></i> Cargo</div>

                <div class="mb-14">
                    <label class="form-label-sm">Cargo</label>
                    <select name="role" id="edit-role" class="form-input" onchange="togglePermissoesEditar(this.value)">
                        @foreach($roles as $role)
                        <option value="{{ $role->name }}">{{ $nomesCargos[$role->name] ?? ucfirst(str_replace('-', ' ', $role->name)) }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="cargo-info-editar" class="modulos-note" style="margin:-4px 0 12px;"></div>

                <div id="avisos-section-editar" style="display:none;">
                    <div class="section-title"><i class="bi bi-bell-fill"></i> Avisos que recebe sempre no telemóvel</div>
                    <div class="modulos-grid" style="margin-bottom:12px;">
                        @foreach($tiposAvisos as $tipo => $label)
                        <label class="modulo-check">
                            <input type="checkbox" name="avisos_sempre[]" value="{{ $tipo }}"
                                   onchange="this.closest('.modulo-check').classList.toggle('checked', this.checked)">
                            <span class="modulo-label"><i class="bi bi-bell"></i> {{ $label }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <div id="permissoes-section-editar">
                    <div class="section-title"><i class="bi bi-key-fill"></i> Páginas que pode ver e usar</div>
                    @foreach($grupos as $nomeGrupo => $paginas)
                    <div class="modulo-grupo">
                        <button type="button" class="modulo-todos" onclick="marcarGrupo(this)">{{ $nomeGrupo }}</button>
                        <div class="modulos-grid">
                        @foreach($paginas as $perm => $info)
                        <label class="modulo-check">
                            <input type="checkbox" name="permissoes[]" value="{{ $perm }}"
                                   onchange="this.closest('.modulo-check').classList.toggle('checked', this.checked)">
                            <span class="modulo-label">
                                <i class="fas {{ $info['icon'] }}"></i>
                                {{ $info['label'] }}
                            </span>
                        </label>
                        @endforeach
                        </div>
                    </div>
                    @endforeach
                    <p class="modulos-note">
                        <i class="bi bi-info-circle"></i>
                        Super Admin tem acesso a tudo automaticamente — as checkboxes são ignoradas.
                    </p>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="fecharModal('modalEditar')">Cancelar</button>
                <button type="submit" class="btn-save"><i class="bi bi-check-lg"></i> Guardar alterações</button>
            </div>
        </form>
    </div>
</div>

<script>
    function abrirCriar(manter) {
        if (!manter) {
            document.getElementById('formCriar').reset();
            _limparValidacao(document.getElementById('formCriar'));
            document.querySelectorAll('#modalCriar .alert-erros').forEach(function (el) { el.remove(); });
        }
        document.querySelectorAll('#modalCriar .modulo-check').forEach(function(el) {
            var cb = el.querySelector('input[type=checkbox]');
            el.classList.toggle('checked', !!(cb && cb.checked));
        });
        togglePermissoesCriar(document.getElementById('criar-role').value);
        var cbEmail = document.getElementById('criar-enviar-email');
        cbEmail.closest('.modulo-check').classList.toggle('checked', cbEmail.checked);
        _senhaObrigatoria(!cbEmail.checked);
        document.getElementById('modalCriar').classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function abrirEditar(userId, manterErros) {
        var u = window._userData[userId];
        if (!u) return;
        if (!manterErros) document.querySelectorAll('#modalEditar .alert-erros').forEach(function (el) { el.remove(); });
        _limparValidacao(document.getElementById('formEditar'));

        document.getElementById('formEditar').action = '/admin/users/' + u.id;
        document.getElementById('edit-user-id').value = u.id;
        document.getElementById('edit-name').value         = u.name;
        document.getElementById('edit-email').value        = u.email;
        document.getElementById('edit-departamento').value = u.departamento || '';
        document.getElementById('edit-funcao').value       = u.funcao       || '';
        document.getElementById('edit-password').value     = '';
        document.getElementById('modal-subtitle').textContent = u.email;
        document.getElementById('edit-role').value         = u.role;

        // Desmarcar tudo
        document.querySelectorAll('#modalEditar [name="permissoes[]"]').forEach(function(cb) {
            cb.checked = false;
            cb.closest('.modulo-check').classList.remove('checked');
        });
        // Marcar as do utilizador
        u.perms.forEach(function(p) {
            var cb = document.querySelector('#modalEditar [name="permissoes[]"][value="' + p + '"]');
            if (cb) { cb.checked = true; cb.closest('.modulo-check').classList.add('checked'); }
        });
        document.querySelectorAll('#modalEditar [name="avisos_sempre[]"]').forEach(function(cb) {
            cb.checked = u.avisos.indexOf(cb.value) !== -1;
            cb.closest('.modulo-check').classList.toggle('checked', cb.checked);
        });

        togglePermissoesEditar(u.role);
        document.getElementById('modalEditar').classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function fecharModal(id) {
        document.getElementById(id).classList.remove('show');
        document.body.style.overflow = '';
    }

    function marcarGrupo(b) {
        var cbs = Array.from(b.parentNode.querySelectorAll('input[type=checkbox]')).filter(function(c){ return !c.disabled; });
        var todas = cbs.every(function(c){ return c.checked; });
        cbs.forEach(function(c){ c.checked = !todas; c.closest('.modulo-check').classList.toggle('checked', c.checked); });
    }
    function _senhaObrigatoria(sim) {
        ['criar-senha', 'criar-senha2'].forEach(function (id) {
            var i = document.getElementById(id);
            i.required = sim;
            i.placeholder = sim ? '' : 'Opcional com o email';
        });
        document.querySelectorAll('.senha-obrig').forEach(function (s) { s.style.display = sim ? '' : 'none'; });
    }
    function togglePermissoesCriar(role) { _togglePerms('#permissoes-section-criar', role); _cargo('criar', role); }
    function togglePermissoesEditar(role) { _togglePerms('#permissoes-section-editar', role); _cargo('editar', role); }

    var INFO_CARGOS = {
        'super-admin': 'Acesso a tudo, incluindo utilizadores e cópias de segurança.',
        'admin': 'Pode fazer tudo o que o super-admin faz (alterar planos já iniciados, apagar, mudar estados, aprovar), mas só nas páginas marcadas abaixo. Não gere utilizadores nem cópias de segurança.',
        'gestor': 'Vê e usa todas as páginas e aprova pedidos de combustível. Escolha abaixo os avisos que recebe sempre, mesmo sem ser escolhido.',
        'visita': 'Só vê as páginas marcadas abaixo. Não cria, não edita e não apaga nada. No tablet é informado disso ao entrar.',
        'utilizador': 'Vê e usa só as páginas marcadas abaixo.'
    };
    function _cargo(sufixo, role) {
        document.getElementById('cargo-info-' + sufixo).innerHTML = '<i class="bi bi-info-circle"></i> ' + (INFO_CARGOS[role] || '');
        document.getElementById('avisos-section-' + sufixo).style.display = role === 'gestor' ? '' : 'none';
    }

    function _togglePerms(sectionSelector, role) {
        var inputs = document.querySelectorAll(sectionSelector + ' input[type=checkbox]');
        if (role === 'super-admin' || role === 'gestor') {
            inputs.forEach(function(cb) {
                cb.disabled = true;
                cb.checked  = true;
                cb.closest('.modulo-check').classList.add('checked');
                cb.closest('.modulo-check').style.opacity = '.5';
                cb.closest('.modulo-check').style.cursor  = 'not-allowed';
            });
        } else {
            inputs.forEach(function(cb) {
                cb.disabled = false;
                cb.closest('.modulo-check').style.opacity = '1';
                cb.closest('.modulo-check').style.cursor  = 'pointer';
            });
        }
    }

    ['modalCriar','modalEditar'].forEach(function(id) {
        document.getElementById(id).addEventListener('click', function(e) {
            if (e.target === this) fecharModal(id);
        });
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { ['modalCriar','modalEditar'].forEach(fecharModal); }
    });

    // ── Validação ao escrever: cada campo diz logo o que está mal, sem esperar pelo botão ──
    // As mesmas regras do servidor (UserController): nome obrigatório, email válido e único,
    // palavra-passe com 8+ caracteres e confirmação igual (obrigatória no novo, salvo com email de boas-vindas).
    var EMAIL_OK = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

    function _msg(input, texto, ok) {
        var caixa = input.closest('div');
        var m = caixa.querySelector(':scope > .campo-erro, :scope > .campo-ok');
        if (!m) { m = document.createElement('div'); caixa.appendChild(m); }
        m.className = texto ? (ok ? 'campo-ok' : 'campo-erro') : '';
        m.innerHTML = texto ? (ok ? '<i class="bi bi-check-circle"></i> ' : '<i class="bi bi-exclamation-circle"></i> ') + texto : '';
        input.classList.toggle('invalido', !!texto && !ok);
        input.classList.toggle('valido', !!ok);
    }

    function _emailUsado(email, excepto) {
        email = email.trim().toLowerCase();
        return Object.values(window._userData || {}).some(function (u) {
            return u.id !== excepto && (u.email || '').toLowerCase() === email;
        });
    }

    // tocou: só mostra erros nos campos onde a pessoa já mexeu (ou em todos ao carregar em Guardar)
    function _validar(form, modo, todos) {
        var f = function (n) { return form.querySelector('[name="' + n + '"]'); };
        var tocou = function (el) { return todos || el.dataset.tocou; };
        var falhas = 0;
        var poe = function (el, erro, ok) { if (erro) falhas++; if (tocou(el)) { if (erro) _msg(el, erro, false); else _msg(el, ok || '', !!ok); } };

        var nome = f('name'), email = f('email'), s1 = f('password'), s2 = f('password_confirmation');
        poe(nome, nome.value.trim() ? '' : 'Escreva o nome.');

        var e = email.value.trim(), eu = modo === 'editar' ? Number(document.getElementById('edit-user-id').value) : null;
        poe(email, !e ? 'Escreva o email.' : !EMAIL_OK.test(e) ? 'Este email não é válido.' :
            _emailUsado(e, eu) ? 'Já existe um utilizador com este email.' : '');

        var comEmail = modo === 'criar' && document.getElementById('criar-enviar-email').checked;
        var precisa = modo === 'criar' && !comEmail;
        var a = s1.value, b = s2.value;
        if (!a && !b) {
            poe(s1, precisa ? 'Escreva uma palavra-passe, ou marque «Enviar email de boas-vindas».' : '');
            poe(s2, '');
            if (!precisa) { _msg(s1, ''); _msg(s2, ''); }
        } else {
            poe(s1, a.length < 8 ? 'Tem ' + a.length + ' de 8 caracteres no mínimo.' : '', 'Palavra-passe com tamanho suficiente.');
            poe(s2, !b ? 'Repita a palavra-passe.' : a !== b ? 'Não é igual à palavra-passe.' : '', 'As duas são iguais.');
        }
        return falhas === 0;
    }

    function _limparValidacao(form) {
        form.querySelectorAll('[data-tocou]').forEach(function (el) { delete el.dataset.tocou; });
        form.querySelectorAll('.form-input').forEach(function (el) { _msg(el, ''); });
    }

    [['formCriar', 'criar'], ['formEditar', 'editar']].forEach(function (par) {
        var form = document.getElementById(par[0]);
        form.addEventListener('input', function (ev) {
            if (ev.target.name) ev.target.dataset.tocou = '1';
            // a confirmação reage também quando se muda a primeira palavra-passe
            if (ev.target.name === 'password' && form.querySelector('[name="password_confirmation"]').value)
                form.querySelector('[name="password_confirmation"]').dataset.tocou = '1';
            _validar(form, par[1]);
        });
        form.addEventListener('change', function () { _validar(form, par[1]); });
        form.addEventListener('submit', function (ev) {
            if (!_validar(form, par[1], true)) {
                ev.preventDefault();
                var primeiro = form.querySelector('.form-input.invalido');
                if (primeiro) { primeiro.focus(); primeiro.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            }
        });
    });

    // Se a gravação falhar, o formulário volta a abrir com o que foi escrito e os erros à vista
    @if($errors->any() && old('_modal') === 'criar')
        document.addEventListener('DOMContentLoaded', function() { abrirCriar(true); });
    @elseif($errors->any() && old('_modal') === 'editar' && old('_user'))
        document.addEventListener('DOMContentLoaded', function() {
            abrirEditar({{ (int) old('_user') }}, true);
            var v = {{ Js::from(['name' => old('name'), 'email' => old('email'), 'departamento' => old('departamento'), 'funcao' => old('funcao'), 'role' => old('role')]) }};
            if (v.name !== null) document.getElementById('edit-name').value = v.name;
            if (v.email !== null) document.getElementById('edit-email').value = v.email;
            document.getElementById('edit-departamento').value = v.departamento || '';
            document.getElementById('edit-funcao').value = v.funcao || '';
            if (v.role) { document.getElementById('edit-role').value = v.role; togglePermissoesEditar(v.role); }
        });
    @endif
</script>

</x-app-layout>