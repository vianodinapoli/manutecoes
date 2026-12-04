@php
    $hoje = now('Africa/Maputo')->startOfDay();
    $breve = $hoje->copy()->addDays(30);
    // Estado de um documento: expirado, a expirar em 30 dias ou em dia
    $estado = fn ($data) => $data === null ? null : ($data->lt($hoje) ? 'expirado' : ($data->lte($breve) ? 'breve' : 'ok'));
    $alerta = fn ($m) => in_array('expirado', [$estado($m->carta_validade), $estado($m->passaporte_validade)], true)
        ? 'expirado' : (in_array('breve', [$estado($m->carta_validade), $estado($m->passaporte_validade)], true) ? 'breve' : null);
    $nAlerta = $motoristas->filter(fn ($m) => $alerta($m) !== null)->count();
    $nFoto = $motoristas->whereNotNull('foto_path')->count();
    $empresas = $motoristas->pluck('empresa')->filter()->unique()->count();
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .mo-wrap { max-width:1280px; margin:0 auto; }
    .mo-resumo { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin-bottom:18px; }
    .mo-num { background:#fff; border:1px solid #e6e9f0; border-radius:14px; padding:14px 16px; display:flex; align-items:center; gap:12px; }
    .mo-num-ic { width:38px; height:38px; border-radius:11px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
    .mo-num b { display:block; font-size:1.35rem; font-weight:800; color:#0f172a; line-height:1.1; }
    .mo-num span { font-size:.74rem; color:#64748b; font-weight:600; }

    .mo-card { background:#fff; border:1px solid #e6e9f0; border-radius:16px; box-shadow:0 1px 3px rgba(15,23,42,.04); overflow:hidden; }
    .mo-barra { display:flex; gap:12px; align-items:center; flex-wrap:wrap; padding:14px 18px; border-bottom:1px solid #eef1f5; }
    .mo-busca { position:relative; flex:1 1 240px; max-width:360px; margin:0; }
    .mo-busca i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.85rem; }
    .mo-busca input { width:100%; border:1px solid #dfe3ea; border-radius:10px; padding:9px 12px 9px 34px; font-size:.84rem; color:#0f172a; background:#f8fafc; }
    .mo-busca input:focus { outline:none; border-color:#93b4f5; background:#fff; box-shadow:0 0 0 .2rem rgba(26,86,219,.12); }
    .mo-pills { display:flex; gap:6px; flex-wrap:wrap; }
    .mo-pill { border:1px solid #e2e8f0; background:#fff; color:#475569; border-radius:999px; padding:6px 12px; font-size:.76rem; font-weight:600; display:inline-flex; align-items:center; gap:6px; transition:all .15s; white-space:nowrap; flex-shrink:0; }
    .mo-pill:hover { border-color:#cbd5e1; background:#f8fafc; }
    .mo-pill.on { background:#0f172a; border-color:#0f172a; color:#fff; }
    .mo-pill small { font-size:.7rem; opacity:.7; font-weight:700; }

    .mo-cab, .mo-linha { display:grid; grid-template-columns:minmax(240px,1.6fr) minmax(140px,1fr) minmax(150px,1fr) minmax(150px,1fr) 124px; gap:6px 16px; align-items:center; padding:0 18px; }
    .mo-cab { font-size:.64rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; background:#f8fafc; border-bottom:1px solid #eef1f5; padding-top:10px; padding-bottom:10px; }
    .mo-linha { padding-top:8px; padding-bottom:8px; border-bottom:1px solid #f1f4f8; transition:background .12s; }
    .mo-linha:last-child { border-bottom:0; }
    .mo-linha:hover { background:#fafbfd; }

    .mo-pessoa { display:flex; align-items:center; gap:12px; min-width:0; text-decoration:none; }
    .mo-av { width:36px; height:36px; border-radius:50%; color:#fff; font-weight:800; font-size:.74rem; display:flex; align-items:center; justify-content:center; flex-shrink:0; letter-spacing:.3px; object-fit:cover; }
    .mo-nome { font-weight:700; font-size:.85rem; color:#0f172a; line-height:1.25; }
    .mo-pessoa:hover .mo-nome { color:#1a56db; }
    .mo-tambem { font-size:.72rem; color:#94a3b8; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .mo-dado b { display:block; font-size:.8rem; color:#334155; font-weight:600; line-height:1.25; }
    .mo-dado span { font-size:.74rem; color:#94a3b8; }
    .mo-dado a { color:inherit; text-decoration:none; }
    .mo-doc { display:inline-flex; align-items:center; gap:5px; font-size:.7rem; font-weight:700; border-radius:999px; padding:2px 9px; white-space:nowrap; }
    .mo-doc.ok { background:#ecfdf5; color:#047857; }
    .mo-doc.breve { background:#fffbeb; color:#b45309; }
    .mo-doc.expirado { background:#fef2f2; color:#b91c1c; }

    .mo-accoes { display:flex; justify-content:flex-end; gap:6px; }
    .mo-ic { width:30px; height:30px; border-radius:10px; border:1px solid #e2e8f0; background:#fff; color:#475569; display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; transition:all .15s; padding:0; text-decoration:none; }
    .mo-ic:hover { background:#eff6ff; border-color:#bfdbfe; color:#1a56db; }
    .mo-ic.principal { background:#1a56db; border-color:#1a56db; color:#fff; }
    .mo-ic.principal:hover { background:#1648b8; color:#fff; }

    .mo-porreg { background:#fff; border:1px dashed #bfdbfe; border-radius:14px; padding:12px 16px; margin-bottom:18px; }
    .mo-porreg-tit { font-size:.8rem; font-weight:700; color:#1e40af; margin-bottom:8px; }
    .mo-porreg button { border:1px solid #e2e8f0; background:#f8fafc; border-radius:999px; padding:4px 6px 4px 12px; font-size:.76rem; font-weight:600; color:#334155; display:inline-flex; align-items:center; gap:6px; transition:all .15s; }
    .mo-porreg button:hover { border-color:#bfdbfe; background:#eff6ff; color:#1a56db; }
    .mo-porreg button small { background:#fff; border:1px solid #e2e8f0; border-radius:999px; padding:0 7px; font-size:.68rem; color:#64748b; }

    .mo-vazio { padding:40px 20px; text-align:center; color:#94a3b8; font-size:.85rem; }

    @media (max-width:1100px) {
        .mo-cab { display:none; }
        .mo-linha { grid-template-columns:1fr auto; grid-template-areas:"pessoa accoes" "emp emp" "carta pass"; row-gap:8px; }
        .mo-linha > .c-pessoa { grid-area:pessoa; } .mo-linha > .c-emp { grid-area:emp; padding-left:48px; }
        .mo-linha > .c-carta { grid-area:carta; padding-left:48px; } .mo-linha > .c-pass { grid-area:pass; }
        .mo-linha > .c-accoes { grid-area:accoes; }
    }
    @media (max-width:560px) {
        .mo-resumo { grid-template-columns:1fr 1fr; }
        .mo-busca { max-width:none; }
        .mo-pills { flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px; }
        .mo-linha { padding-left:14px; padding-right:14px; grid-template-areas:"pessoa accoes" "emp emp" "carta carta" "pass pass"; }
        .mo-linha > .c-pass { padding-left:48px; }
    }
</style>

<div class="container-fluid py-3 px-3 px-md-4">
<div class="mo-wrap">
    @include('fuel._abas_frota', ['aba' => 'motoristas'])

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;border-radius:12px;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;border-radius:12px;">{{ $errors->first() }}</div>@endif

    {{-- RESUMO --}}
    <div class="mo-resumo">
        <div class="mo-num"><div class="mo-num-ic" style="background:#eff6ff;color:#1a56db;"><i class="bi bi-person-vcard-fill"></i></div>
            <div><b>{{ $motoristas->count() }}</b><span>Motoristas</span></div></div>
        <div class="mo-num"><div class="mo-num-ic" style="background:#ecfdf5;color:#047857;"><i class="bi bi-camera-fill"></i></div>
            <div><b>{{ $nFoto }}</b><span>Com foto</span></div></div>
        <div class="mo-num"><div class="mo-num-ic" style="background:#fef2f2;color:#b91c1c;"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div><b>{{ $nAlerta }}</b><span>Documentos a tratar</span></div></div>
        <div class="mo-num"><div class="mo-num-ic" style="background:#f1f5f9;color:#475569;"><i class="bi bi-building"></i></div>
            <div><b>{{ $empresas }}</b><span>Empresas</span></div></div>
    </div>

    {{-- NOMES DOS ABASTECIMENTOS AINDA POR REGISTAR --}}
    @if($porRegistar->isNotEmpty() && $q === '')
    <div class="mo-porreg">
        <div class="mo-porreg-tit"><i class="bi bi-lightning-charge-fill me-1"></i>Aparecem nos abastecimentos e ainda não estão registados ({{ $porRegistar->count() }}). Toque num nome para o registar.</div>
        <div class="d-flex flex-wrap gap-2">
            @foreach($porRegistar->take(40) as $p)
            <button type="button" data-bs-toggle="modal" data-bs-target="#modalMotorista" data-novo data-nome="{{ $p['nome'] }}" data-empresa="{{ $p['empresa'] }}">
                {{ $p['nome'] }} <small title="Vezes que abasteceu">{{ $p['vezes'] }}</small>
            </button>
            @endforeach
        </div>
    </div>
    @endif

    {{-- LISTA --}}
    <div class="mo-card">
        <div class="mo-barra">
            <label class="mo-busca">
                <i class="bi bi-search"></i>
                <input type="search" id="mo-busca" placeholder="Procurar por nome, empresa, telefone ou documento" oninput="moFiltrar()">
            </label>
            <div class="mo-pills" id="mo-pills">
                <button type="button" class="mo-pill on" data-f="" onclick="moPill(this)">Todos <small>{{ $motoristas->count() }}</small></button>
                @if($nAlerta)<button type="button" class="mo-pill" data-f="alerta" onclick="moPill(this)">Documentos a tratar <small>{{ $nAlerta }}</small></button>@endif
                @if($motoristas->count() - $nFoto)<button type="button" class="mo-pill" data-f="semfoto" onclick="moPill(this)">Sem foto <small>{{ $motoristas->count() - $nFoto }}</small></button>@endif
            </div>
        </div>

        @if($motoristas->isEmpty())
            <div class="mo-vazio"><i class="bi bi-person-vcard d-block mb-2" style="font-size:1.6rem;"></i>Ainda não há motoristas registados. Carregue em <b>Registar motorista</b>.</div>
        @else
        <div class="mo-cab">
            <div>Motorista</div><div>Empresa e telefone</div><div>Carta de condução</div><div>Passaporte</div><div class="text-end">Ações</div>
        </div>
        <div id="mo-lista">
        @foreach($motoristas as $m)
            @php
                $ec = $estado($m->carta_validade); $ep = $estado($m->passaporte_validade);
                $busca = mb_strtolower(implode(' ', [$m->nome, implode(' ', $m->outros_nomes ?? []), $m->empresa, $m->telefone, $m->carta_conducao, $m->passaporte_numero, $m->nacionalidade]));
                $rotuloDoc = fn ($e, $d) => $e === 'expirado' ? 'Expirou '.$d->format('d/m/Y') : ($e === 'breve' ? 'Expira '.$d->format('d/m/Y') : 'Válido até '.$d->format('d/m/Y'));
                $iconeDoc = fn ($e) => $e === 'ok' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill';
            @endphp
            <div class="mo-linha" data-busca="{{ $busca }}" data-alerta="{{ $alerta($m) ? 1 : 0 }}" data-foto="{{ $m->foto_path ? 1 : 0 }}">
                <a href="{{ route('motoristas.show', $m) }}" class="c-pessoa mo-pessoa">
                    @if($m->foto_path)
                        <img src="{{ route('motoristas.foto', $m) }}" alt="" class="mo-av" loading="lazy">
                    @else
                        <span class="mo-av" style="background:{{ $m->cor() }};" aria-hidden="true">{{ $m->iniciais() }}</span>
                    @endif
                    <div style="min-width:0;">
                        <div class="mo-nome">{{ $m->nome }}</div>
                        <div class="mo-tambem">{{ $m->outros_nomes ? 'Também: '.implode(', ', $m->outros_nomes) : ($m->nacionalidade ?? '') }}</div>
                    </div>
                </a>

                <div class="c-emp mo-dado">
                    <b>{{ $m->empresa ?: '—' }}</b>
                    <span>@if($m->telefone)<a href="tel:{{ $m->telefone }}"><i class="bi bi-telephone me-1"></i>{{ $m->telefone }}</a>@endif</span>
                </div>

                <div class="c-carta mo-dado">
                    <b>{{ $m->carta_conducao ?: '—' }}</b>
                    @if($ec)<span class="mo-doc {{ $ec }}"><i class="bi {{ $iconeDoc($ec) }}"></i>{{ $rotuloDoc($ec, $m->carta_validade) }}</span>@endif
                </div>

                <div class="c-pass mo-dado">
                    <b>{{ $m->passaporte_numero ?: '—' }} @if($m->passaporte_path)<i class="bi bi-paperclip text-muted" title="Com cópia do passaporte"></i>@endif</b>
                    @if($ep)<span class="mo-doc {{ $ep }}"><i class="bi {{ $iconeDoc($ep) }}"></i>{{ $rotuloDoc($ep, $m->passaporte_validade) }}</span>@endif
                </div>

                <div class="c-accoes mo-accoes">
                    <a href="{{ route('motoristas.show', ['motorista' => $m, 'editar' => 1]) }}" class="mo-ic principal" title="Editar dados e foto" aria-label="Editar {{ $m->nome }}"><i class="bi bi-pencil-fill"></i></a>
                    <a href="{{ route('motoristas.show', $m) }}" class="mo-ic" title="Ficha e média de consumo" aria-label="Ficha de {{ $m->nome }}"><i class="bi bi-graph-up"></i></a>
                </div>
            </div>
        @endforeach
        </div>
        <div class="mo-vazio" id="mo-vazio" style="display:none;"><i class="bi bi-search d-block mb-2" style="font-size:1.4rem;"></i>Ninguém encontrado com esse filtro.</div>
        @endif
    </div>
</div>
</div>

@include('fuel._modal_motorista', ['m' => null])

<script>
    var _moF = '';
    function moPill(b) {
        document.querySelectorAll('#mo-pills .mo-pill').forEach(function (p) { p.classList.toggle('on', p === b); });
        _moF = b.dataset.f;
        moFiltrar();
    }
    function moFiltrar() {
        var q = document.getElementById('mo-busca').value.trim().toLowerCase(), vistos = 0;
        document.querySelectorAll('#mo-lista .mo-linha').forEach(function (l) {
            var ok = (!q || l.dataset.busca.indexOf(q) !== -1)
                && (_moF !== 'alerta' || l.dataset.alerta === '1')
                && (_moF !== 'semfoto' || l.dataset.foto === '0');
            l.style.display = ok ? '' : 'none';
            if (ok) vistos++;
        });
        var v = document.getElementById('mo-vazio');
        if (v) v.style.display = vistos ? 'none' : 'block';
    }
    @if($q !== '')
    document.addEventListener('DOMContentLoaded', function () { document.getElementById('mo-busca').value = @json($q); moFiltrar(); });
    @endif
</script>
</x-app-layout>
