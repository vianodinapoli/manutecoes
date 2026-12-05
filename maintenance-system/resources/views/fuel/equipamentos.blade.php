@php
    use App\Models\FuelEquipamento;
    $tipos = FuelEquipamento::TIPOS;
    $rotulos = ['tipo' => 'Tipo', 'empresa' => 'Empresa', 'proprietario' => 'Proprietário', 'leitura_inicial' => 'Leitura inicial'];
    $ver = fn ($campo, $v) => $v === null || $v === '' ? '—' : ($campo === 'tipo' ? ($tipos[$v] ?? $v) : $v);

    // Números da frota toda (não só da página)
    $porTipo = FuelEquipamento::selectRaw('tipo, count(*) as n')->groupBy('tipo')->pluck('n', 'tipo');
    $total = $porTipo->sum();
    $semDono = FuelEquipamento::where(fn ($w) => $w->whereNull('proprietario')->orWhere('proprietario', ''))->count();
    $estilo = [
        'camiao'  => ['bi-truck', '#1a56db', '#eff6ff'],
        'viatura' => ['bi-car-front-fill', '#0e9f6e', '#ecfdf5'],
        'maquina' => ['bi-gear-wide-connected', '#d97706', '#fffbeb'],
        ''        => ['bi-question-lg', '#64748b', '#f1f5f9'],
    ];
    // Último motorista → motorista registado (para mostrar a foto e abrir a ficha)
    $registados = \App\Models\Motorista::porChave();
    // Ligações dos filtros, mantendo os outros
    $url = fn (array $mudar) => route('fuel.equipamentos', array_filter(array_merge(['q' => $f['q'], 'tipo' => $f['tipo'], 'falta' => $f['falta']], $mudar), fn ($v) => $v !== '' && $v !== null));
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .fq-wrap { max-width:1280px; margin:0 auto; }
    .fq-resumo { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:12px; margin-bottom:18px; }
    .fq-num { background:#fff; border:1px solid #e6e9f0; border-radius:14px; padding:14px 16px; display:flex; align-items:center; gap:12px; text-decoration:none; transition:border-color .15s, transform .15s; }
    a.fq-num:hover { border-color:#bfdbfe; transform:translateY(-1px); }
    .fq-num-ic { width:38px; height:38px; border-radius:11px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
    .fq-num b { display:block; font-size:1.35rem; font-weight:800; color:#0f172a; line-height:1.1; }
    .fq-num span { font-size:.74rem; color:#64748b; font-weight:600; }

    .fq-painel { background:#fff; border:1px solid #e6e9f0; border-radius:16px; padding:16px 18px; margin-bottom:18px; }
    .fq-painel-tit { font-size:.9rem; font-weight:800; color:#0f172a; display:flex; align-items:center; gap:8px; margin-bottom:10px; }
    .fq-painel-tit .ic { width:30px; height:30px; border-radius:9px; background:#eff6ff; color:#1a56db; display:inline-flex; align-items:center; justify-content:center; }
    .fq-ajuda { font-size:.76rem; color:#64748b; margin-top:10px; }
    .fq-sec { font-size:.66rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; margin:14px 0 6px; }
    .fq-sec.erro { color:#b91c1c; }
    .fq-mini { width:100%; border-collapse:collapse; font-size:.8rem; }
    .fq-mini th { font-size:.64rem; font-weight:700; letter-spacing:.8px; text-transform:uppercase; color:#94a3b8; padding:6px 10px; border-bottom:1px solid #eef1f5; text-align:left; }
    .fq-mini td { padding:7px 10px; border-bottom:1px solid #f1f4f8; color:#334155; vertical-align:top; }
    .fq-rolar { max-height:300px; overflow:auto; border:1px solid #eef1f5; border-radius:10px; }
    .fq-cont { display:inline-flex; align-items:center; gap:6px; font-size:.74rem; font-weight:700; border-radius:999px; padding:4px 11px; }

    .fq-card { background:#fff; border:1px solid #e6e9f0; border-radius:16px; box-shadow:0 1px 3px rgba(15,23,42,.04); overflow:hidden; }
    .fq-barra { display:flex; gap:12px; align-items:center; flex-wrap:wrap; padding:14px 18px; border-bottom:1px solid #eef1f5; }
    .fq-busca { position:relative; flex:1 1 240px; max-width:360px; margin:0; display:flex; }
    .fq-busca i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:.85rem; }
    .fq-busca input { width:100%; border:1px solid #dfe3ea; border-radius:10px; padding:9px 12px 9px 34px; font-size:.84rem; color:#0f172a; background:#f8fafc; }
    .fq-busca input:focus { outline:none; border-color:#93b4f5; background:#fff; box-shadow:0 0 0 .2rem rgba(26,86,219,.12); }
    .fq-pills { display:flex; gap:6px; flex-wrap:wrap; }
    .fq-pill { border:1px solid #e2e8f0; background:#fff; color:#475569; border-radius:999px; padding:6px 12px; font-size:.76rem; font-weight:600; display:inline-flex; align-items:center; gap:6px; transition:all .15s; white-space:nowrap; flex-shrink:0; text-decoration:none; }
    .fq-pill:hover { border-color:#cbd5e1; background:#f8fafc; color:#0f172a; }
    .fq-pill.on { background:#0f172a; border-color:#0f172a; color:#fff; }
    .fq-pill small { font-size:.7rem; opacity:.7; font-weight:700; }
    .fq-sep { width:1px; align-self:stretch; background:#e6e9f0; margin:0 2px; }

    .fq-cab, .fq-linha { display:grid; grid-template-columns:minmax(190px,1.2fr) minmax(130px,1fr) minmax(130px,1fr) minmax(170px,1.2fr) 110px 56px; gap:6px 16px; align-items:center; padding:0 18px; }
    .fq-cab { font-size:.64rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#94a3b8; background:#f8fafc; border-bottom:1px solid #eef1f5; padding-top:10px; padding-bottom:10px; }
    .fq-linha { padding-top:8px; padding-bottom:8px; border-bottom:1px solid #f1f4f8; transition:background .12s; }
    .fq-linha:last-child { border-bottom:0; }
    .fq-linha:hover { background:#fafbfd; }

    .fq-mat { display:flex; align-items:center; gap:12px; min-width:0; }
    .fq-ic { width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
    .fq-mat b { display:block; font-size:.86rem; font-weight:800; color:#0f172a; letter-spacing:.3px; line-height:1.25; }
    .fq-tipo { font-size:.72rem; color:#94a3b8; }
    .fq-semtipo { font-size:.68rem; font-weight:700; background:#fffbeb; color:#b45309; border-radius:999px; padding:1px 8px; }
    .fq-dado { font-size:.8rem; color:#334155; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .fq-falta { font-size:.76rem; color:#cbd5e1; font-weight:500; }
    .fq-mot { display:flex; align-items:center; gap:8px; min-width:0; text-decoration:none; color:#334155; font-size:.8rem; font-weight:600; }
    a.fq-mot:hover { color:#1a56db; }
    .fq-av { width:26px; height:26px; border-radius:50%; color:#fff; font-size:.62rem; font-weight:800; display:flex; align-items:center; justify-content:center; flex-shrink:0; object-fit:cover; background:#cbd5e1; }
    .fq-mot span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .fq-leit { text-align:right; font-size:.8rem; font-weight:700; color:#334155; font-variant-numeric:tabular-nums; }
    .fq-ed { width:30px; height:30px; border-radius:10px; border:1px solid #1a56db; background:#1a56db; color:#fff; display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; padding:0; transition:background .15s; justify-self:end; }
    .fq-ed:hover { background:#1648b8; }

    .fq-vazio { padding:40px 20px; text-align:center; color:#94a3b8; font-size:.85rem; }
    .fq-rodape { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px; margin-top:12px; font-size:.76rem; color:#94a3b8; }
    .fq-rodape .pagination { margin:0; }

    @media (max-width:1100px) {
        .fq-cab { display:none; }
        .fq-linha { grid-template-columns:1fr auto; grid-template-areas:"mat ed" "emp prop" "mot leit"; row-gap:6px; }
        .fq-linha > .c-mat { grid-area:mat; } .fq-linha > .c-emp { grid-area:emp; padding-left:48px; } .fq-linha > .c-prop { grid-area:prop; text-align:right; }
        .fq-linha > .c-mot { grid-area:mot; padding-left:48px; } .fq-linha > .c-leit { grid-area:leit; } .fq-linha > .c-ed { grid-area:ed; }
        .fq-linha .c-emp::before, .fq-linha .c-prop::before, .fq-linha .c-leit::before { content:attr(data-r); display:block; font-size:.62rem; font-weight:700; letter-spacing:.6px; text-transform:uppercase; color:#a0aec0; }
    }
    @media (max-width:560px) {
        .fq-resumo { grid-template-columns:1fr 1fr; }
        .fq-busca { max-width:none; }
        .fq-pills { flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px; }
        .fq-linha { padding-left:14px; padding-right:14px; }
    }
</style>
<x-modais-rolar />

<div class="container-fluid py-3 px-3 px-md-4">
<div class="fq-wrap">
    @include('fuel._abas_frota', ['aba' => 'frota'])

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;border-radius:12px;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;border-radius:12px;">{{ $errors->first() }}</div>@endif
    @if($token && ! $previsao)<div class="alert alert-warning py-2" style="font-size:.84rem;border-radius:12px;">A lista já foi gravada ou expirou. Suba-a de novo.</div>@endif

    @if($previsao)
    {{-- CONFIRMAR A LISTA SUBIDA --}}
    @php $nMudar = count($previsao['novos']) + count($previsao['mudam']); @endphp
    <div class="fq-painel" style="border-color:#bfdbfe;box-shadow:0 0 0 4px rgba(26,86,219,.06);">
        <div class="fq-painel-tit"><span class="ic"><i class="bi bi-clipboard-check"></i></span>Confirme a lista antes de gravar</div>
        <div class="d-flex flex-wrap gap-2">
            <span class="fq-cont" style="background:#ecfdf5;color:#047857;">{{ count($previsao['novos']) }} novos</span>
            <span class="fq-cont" style="background:#eff6ff;color:#1d4ed8;">{{ count($previsao['mudam']) }} mudam</span>
            <span class="fq-cont" style="background:#f1f5f9;color:#475569;">{{ $previsao['iguais'] }} iguais</span>
            <span class="fq-cont" style="{{ $previsao['erros'] ? 'background:#fef2f2;color:#b91c1c;' : 'background:#f8fafc;color:#94a3b8;' }}">{{ count($previsao['erros']) }} com erro</span>
        </div>

        @if($previsao['erros'])
        <div class="fq-sec erro">Com erro: não vão ser gravadas</div>
        <div class="fq-rolar"><table class="fq-mini"><thead><tr><th>Linha</th><th>Matrícula</th><th>Erro</th></tr></thead><tbody>
            @foreach($previsao['erros'] as $x)<tr><td>{{ $x['linha'] }}</td><td>{{ $x['matricula'] ?: '—' }}</td><td style="color:#b91c1c;">{{ $x['erro'] }}</td></tr>@endforeach
        </tbody></table></div>
        @endif

        @if($previsao['mudam'])
        <div class="fq-sec">Mudam</div>
        <div class="fq-rolar"><table class="fq-mini"><tbody>
            @foreach($previsao['mudam'] as $x)<tr><td class="fw-bold text-nowrap">{{ $x['matricula'] }}</td><td>@foreach($x['dados'] as $c => $v)<div>{{ $rotulos[$c] }}: <span class="text-muted text-decoration-line-through">{{ $ver($c, $x['antes'][$c]) }}</span> → <b>{{ $ver($c, $v) }}</b></div>@endforeach</td></tr>@endforeach
        </tbody></table></div>
        @endif

        @if($previsao['novos'])
        <div class="fq-sec">Novos</div>
        <div class="fq-rolar"><table class="fq-mini"><thead><tr><th>Matrícula</th><th>Tipo</th><th>Empresa</th><th>Proprietário</th><th>Leitura inicial</th></tr></thead><tbody>
            @foreach($previsao['novos'] as $x)<tr><td class="fw-bold text-nowrap">{{ $x['matricula'] }}</td>@foreach(array_keys($rotulos) as $c)<td>{{ $ver($c, $x['dados'][$c] ?? null) }}</td>@endforeach</tr>@endforeach
        </tbody></table></div>
        @endif

        <form method="POST" action="{{ route('fuel.equipamentos.confirmar') }}" class="d-flex flex-wrap gap-2 mt-3">
            @csrf <input type="hidden" name="lista" value="{{ $token }}">
            <button class="btn btn-primary fw-bold" @disabled($nMudar === 0)><i class="bi bi-check-lg me-1"></i>{{ $nMudar === 0 ? 'Nada para gravar' : "Gravar $nMudar" }}</button>
            <a href="{{ route('fuel.equipamentos') }}" class="btn btn-light">Cancelar</a>
        </form>
    </div>
    @endif

    {{-- SUBIR A LISTA EM EXCEL (abre pelo botão do topo) --}}
    <div class="fq-painel" id="fr-subir" @unless($errors->has('ficheiro')) hidden @endunless>
        <div class="fq-painel-tit"><span class="ic"><i class="bi bi-cloud-arrow-up"></i></span>Subir a lista em Excel</div>
        <form method="POST" action="{{ route('fuel.equipamentos.ler') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
            @csrf
            <div class="col-12 col-md-6"><label class="form-label" for="l_fich">Ficheiro (.xlsx, .xls ou .csv)</label><input type="file" id="l_fich" name="ficheiro" class="form-control" accept=".xlsx,.xls,.csv" required></div>
            <div class="col-12 col-md-4"><label class="form-label" for="l_tipo">Se a linha não disser o tipo, é</label>
                <select id="l_tipo" name="tipo" class="form-select">@foreach($tipos as $k => $r)<option value="{{ $k }}">{{ $r }}</option>@endforeach<option value="">Fica por classificar</option></select></div>
            <div class="col-12 col-md-2"><button class="btn btn-primary fw-bold w-100">Ver o que muda</button></div>
        </form>
        <div class="fq-ajuda">Colunas: <b>Matrícula</b> (obrigatória), <b>Tipo</b>, <b>Empresa</b>, <b>Proprietário</b> e <b>Leitura inicial</b> (o km anterior ao primeiro abastecimento, para haver média logo no primeiro), por qualquer ordem. A empresa é a que junta os camiões nas médias. Uma célula vazia não apaga o que já existe. Nada é gravado antes de confirmar.</div>
    </div>

    {{-- RESUMO (toque para filtrar) --}}
    <div class="fq-resumo">
        <a href="{{ route('fuel.equipamentos') }}" class="fq-num"><div class="fq-num-ic" style="background:#f1f5f9;color:#0f172a;"><i class="bi bi-grid-3x3-gap-fill"></i></div><div><b>{{ $total }}</b><span>Na frota</span></div></a>
        @foreach($tipos as $k => $r)
        <a href="{{ $url(['tipo' => $k]) }}" class="fq-num"><div class="fq-num-ic" style="background:{{ $estilo[$k][2] }};color:{{ $estilo[$k][1] }};"><i class="bi {{ $estilo[$k][0] }}"></i></div><div><b>{{ $porTipo[$k] ?? 0 }}</b><span>{{ $k === 'camiao' ? 'Camiões' : ($k === 'viatura' ? 'Viaturas' : 'Máquinas') }}</span></div></a>
        @endforeach
        <a href="{{ $url(['falta' => 'proprietario']) }}" class="fq-num"><div class="fq-num-ic" style="background:#fef2f2;color:#b91c1c;"><i class="bi bi-person-x-fill"></i></div><div><b>{{ $semDono }}</b><span>Sem proprietário</span></div></a>
    </div>

    {{-- LISTA --}}
    <div class="fq-card">
        <div class="fq-barra">
            <form method="GET" action="{{ route('fuel.equipamentos') }}" class="fq-busca" role="search">
                <i class="bi bi-search"></i>
                <input type="search" id="f_q" name="q" maxlength="100" value="{{ $f['q'] }}" placeholder="Matrícula, empresa ou proprietário" aria-label="Procurar">
                @if($f['tipo'])<input type="hidden" name="tipo" value="{{ $f['tipo'] }}">@endif
                @if($f['falta'])<input type="hidden" name="falta" value="{{ $f['falta'] }}">@endif
            </form>
            <div class="fq-pills">
                <a href="{{ $url(['tipo' => '']) }}" class="fq-pill {{ $f['tipo'] === '' ? 'on' : '' }}">Todos <small>{{ $total }}</small></a>
                @foreach($tipos as $k => $r)
                <a href="{{ $url(['tipo' => $k]) }}" class="fq-pill {{ $f['tipo'] === $k ? 'on' : '' }}"><i class="bi {{ $estilo[$k][0] }}"></i>{{ $r }} <small>{{ $porTipo[$k] ?? 0 }}</small></a>
                @endforeach
                @if($porTipo[''] ?? 0)
                <a href="{{ $url(['tipo' => 'nenhum']) }}" class="fq-pill {{ $f['tipo'] === 'nenhum' ? 'on' : '' }}">Por classificar <small>{{ $porTipo[''] }}</small></a>
                @endif
                <span class="fq-sep" aria-hidden="true"></span>
                <a href="{{ $url(['falta' => $f['falta'] === 'proprietario' ? '' : 'proprietario']) }}" class="fq-pill {{ $f['falta'] === 'proprietario' ? 'on' : '' }}">Sem proprietário</a>
                <a href="{{ $url(['falta' => $f['falta'] === 'empresa' ? '' : 'empresa']) }}" class="fq-pill {{ $f['falta'] === 'empresa' ? 'on' : '' }}">Sem empresa</a>
            </div>
        </div>

        @if($equipamentos->isEmpty())
            <div class="fq-vazio"><i class="bi bi-truck d-block mb-2" style="font-size:1.6rem;"></i>Sem equipamentos para mostrar.</div>
        @else
        <div class="fq-cab">
            <div>Matrícula / ID</div><div>Empresa</div><div>Proprietário</div><div>Último motorista</div><div class="text-end">Leitura inicial</div><div></div>
        </div>
        @foreach($equipamentos as $e)
            @php
                [$icone, $cor, $fundo] = $estilo[$e->tipo ?? ''] ?? $estilo[''];
                $mot = $e->motorista ? $registados->get(\App\Services\DividasCombustivel::chave($e->motorista)) : null;
            @endphp
            <div class="fq-linha">
                <div class="c-mat fq-mat">
                    <div class="fq-ic" style="background:{{ $fundo }};color:{{ $cor }};"><i class="bi {{ $icone }}"></i></div>
                    <div style="min-width:0;">
                        <b>{{ $e->matricula }}</b>
                        @if($e->tipo)<span class="fq-tipo">{{ $tipos[$e->tipo] }}</span>@else<span class="fq-semtipo">Por classificar</span>@endif
                    </div>
                </div>
                <div class="c-emp fq-dado" data-r="Empresa">{!! $e->empresa ? e($e->empresa) : '<span class="fq-falta">—</span>' !!}</div>
                <div class="c-prop fq-dado" data-r="Proprietário">{!! $e->proprietario ? e($e->proprietario) : '<span class="fq-falta">—</span>' !!}</div>
                <div class="c-mot">
                    @if($mot)
                        <a href="{{ route('motoristas.show', $mot) }}" class="fq-mot" title="Ficha de {{ $mot->nome }}">
                            @if($mot->foto_path)<img src="{{ route('motoristas.foto', $mot) }}" alt="" class="fq-av" loading="lazy">@else<span class="fq-av" style="background:{{ $mot->cor() }};">{{ $mot->iniciais() }}</span>@endif
                            <span>{{ $e->motorista }}</span>
                        </a>
                    @elseif($e->motorista)
                        <span class="fq-mot"><span class="fq-av" style="background:{{ \App\Models\Motorista::corDe($e->motorista) }};">{{ \App\Models\Motorista::iniciaisDe($e->motorista) }}</span><span>{{ $e->motorista }}</span></span>
                    @else
                        <span class="fq-falta">—</span>
                    @endif
                </div>
                <div class="c-leit fq-leit" data-r="Leitura inicial">{{ \App\Services\MediasCombustivel::num($e->leitura_inicial) }}</div>
                <div class="c-ed text-end">
                    <button type="button" class="fq-ed" data-equip="{{ $e->id }}" data-matricula="{{ $e->matricula }}" data-tipo="{{ $e->tipo }}" data-empresa="{{ $e->empresa }}" data-proprietario="{{ $e->proprietario }}" data-leitura="{{ $e->leitura_inicial }}" title="Editar" aria-label="Editar {{ $e->matricula }}"><i class="bi bi-pencil-fill"></i></button>
                </div>
            </div>
        @endforeach
        @endif
    </div>
    <div class="fq-rodape">
        <span>{{ $equipamentos->total() }} no total</span>
        <div class="overflow-auto">{{ $equipamentos->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
    </div>
</div>
</div>
@include('fuel._modal_equip')
</x-app-layout>
