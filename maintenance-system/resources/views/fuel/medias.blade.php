@php
    use App\Services\MediasCombustivel as M;
    $un    = M::unidade($emHoras);
    $fez   = $emHoras ? 'Horas' : 'Km';
    $un1   = $emHoras ? 'h' : 'km';
    $dia   = fn ($d) => \Carbon\Carbon::parse($d)->format('d/m/Y');
    $hoje  = now('Africa/Maputo');
    $atalhos = ['30 dias' => [$hoje->copy()->subDays(29)->toDateString(), $hoje->toDateString()], 'Este mês' => [$hoje->copy()->startOfMonth()->toDateString(), $hoje->toDateString()],
        'Mês passado' => [$hoje->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $hoje->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()]];
    $com   = fn (array $x) => route('fuel.medias', ['grupo' => $grupo] + array_filter($x + $f, fn ($v) => $v !== null && $v !== ''));
@endphp

<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
<style>
    .md-card{background:#fff;border-radius:14px;border:1px solid #e9ecef;box-shadow:0 2px 8px rgba(0,0,0,.04)}
    .md-lbl{font-size:.68rem;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#6c757d;margin-bottom:4px}
    .md-val{font-size:1.5rem;font-weight:800;line-height:1.1}
    .md-val small{font-size:.75rem;font-weight:600;color:#6c757d}
    .md-emp{display:block;color:inherit;text-decoration:none;border-left:4px solid #198754;height:100%}
    .md-emp:hover,.md-emp.activa{border-color:#0d6efd}
    .md-tab th{font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;white-space:nowrap}
    .md-tab td{font-size:.84rem;vertical-align:middle}
    .md-abrir{cursor:pointer}
    .md-abrir:hover{background:#f8fafc}
    .md-det td{background:#f8fafc}
    .md-grupo td{background:#eef6f1;border-top:2px solid #198754;padding-top:.55rem;padding-bottom:.55rem}
    .md-sel{position:sticky;bottom:12px;z-index:20;background:#1e293b;color:#fff;border-radius:12px;box-shadow:0 6px 20px rgba(0,0,0,.2)}
    @media (pointer:coarse){.md-page .btn,.md-page .form-control,.md-page .form-select{min-height:42px}}
</style>
<x-modais-rolar />

<div class="container-fluid py-3 px-3 px-md-4 md-page">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h5 fw-bold mb-0"><i class="bi bi-speedometer2 me-2 text-success"></i>Médias de consumo: {{ $titulo }}</h1>
            <div class="text-muted" style="font-size:.78rem;">Actualiza-se sozinha a cada abastecimento · {{ $un }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2"><a href="{{ route('fuel.medias.folha', ['grupo' => $grupo] + ($f['empresa'] !== '' ? ['empresa' => $f['empresa']] : [])) }}" class="btn btn-primary btn-sm fw-bold"><i class="bi bi-calendar-day me-1"></i>Folha do dia</a>
        @can('combustivel frota')<a href="{{ route('fuel.equipamentos') }}" class="btn btn-outline-secondary btn-sm fw-bold"><i class="bi bi-people me-1"></i>Frota e proprietários</a>
        @unless($emHoras)<a href="{{ route('motoristas.index') }}" class="btn btn-outline-secondary btn-sm fw-bold"><i class="bi bi-person-vcard me-1"></i>Motoristas</a>@endunless @endcan
        <a href="{{ route('fuel.medias.excel', ['grupo' => $grupo] + array_filter($f, fn ($v) => $v !== null && $v !== '')) }}" class="btn btn-outline-success btn-sm fw-bold"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a></div>
    </div>

    @if(session('success'))<div class="alert alert-success py-2" style="font-size:.84rem;">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('fuel.medias', $grupo) }}" class="md-card p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3"><label class="md-lbl" for="f_q">Procurar</label><input type="search" id="f_q" name="q" class="form-control form-control-sm" maxlength="100" value="{{ $f['q'] }}" placeholder="Matrícula, empresa, motorista..."></div>
            <div class="col-12 col-md-3"><label class="md-lbl" for="f_emp">Empresa dona</label>
                <select id="f_emp" name="empresa" class="form-select form-select-sm">
                    <option value="">Todas</option>
                    @foreach($nomes as $n)<option value="{{ $n }}" @selected(\App\Services\DividasCombustivel::chave($n) === \App\Services\DividasCombustivel::chave($f['empresa']))>{{ $n }}</option>@endforeach
                </select></div>
            <div class="col-6 col-md-2"><label class="md-lbl" for="f_de">De</label><input type="date" id="f_de" name="de" class="form-control form-control-sm" value="{{ $f['de'] }}"></div>
            <div class="col-6 col-md-2"><label class="md-lbl" for="f_ate">Até</label><input type="date" id="f_ate" name="ate" class="form-control form-control-sm" value="{{ $f['ate'] }}"></div>
            <div class="col-12 col-md-2"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel me-1"></i>Filtrar</button></div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-2">
            @foreach($atalhos as $rotulo => [$de, $ate])
            <a href="{{ $com(['de' => $de, 'ate' => $ate]) }}" class="btn btn-sm {{ $f['de'] === $de && $f['ate'] === $ate ? 'btn-dark' : 'btn-outline-secondary' }}">{{ $rotulo }}</a>
            @endforeach
            <a href="{{ route('fuel.medias', $grupo) }}" class="btn btn-sm btn-link">Limpar</a>
        </div>
    </form>

    <div id="medias" data-sinal="{{ $sinal }}">
        @if($porClassificar->isNotEmpty())
        <div class="alert alert-warning" style="font-size:.84rem;">
            <b><i class="bi bi-exclamation-triangle-fill me-1"></i>Por classificar: {{ $porClassificar->count() }}</b> · não contam para as médias enquanto não se disser o que são.
            <div class="d-flex flex-wrap gap-2 mt-2">
                @foreach($porClassificar as $e)
                <button type="button" @cannot('combustivel frota') disabled @endcannot class="btn btn-sm btn-outline-dark" data-equip="{{ $e->id }}" data-matricula="{{ $e->matricula }}" data-tipo="" data-empresa="{{ $e->empresa }}" data-proprietario="{{ $e->proprietario }}" data-leitura="{{ $e->leitura_inicial }}">{{ $e->matricula }}</button>
                @endforeach
            </div>
        </div>
        @endif

        <div class="row g-2 mb-3">
            @foreach([['Média geral', M::med($total['media']), $un], ['Abastecido', M::num($total['abastecido'], 0), 'L'], [$fez . ($emHoras ? ' trabalhadas' : ' percorridos'), M::num($total['feito'], 0), $un1], [$titulo, $linhas->count(), '']] as [$r, $v, $u])
            <div class="col-6 col-lg-3"><div class="md-card p-3 h-100"><div class="md-lbl">{{ $r }}</div><div class="md-val">{{ $v }} <small>{{ $u }}</small></div></div></div>
            @endforeach
        </div>

        @if($empresas->isNotEmpty())
        <h2 class="md-lbl">Por empresa</h2>
        <div class="row g-2 mb-3">
            @foreach($empresas as $e)
            @php $esta = $f['empresa'] !== '' && $e['nome'] !== 'Sem empresa'; @endphp
            <div class="col-12 col-sm-6 col-xl-3">
                <a class="md-card md-emp p-3 {{ $esta ? 'activa' : '' }}" href="{{ $e['nome'] === 'Sem empresa' ? '#tabela' : $com(['empresa' => $esta ? '' : $e['nome']]) }}">
                    <div class="fw-bold text-truncate">{{ $e['nome'] }}</div>
                    <div class="md-val text-success">{{ M::med($e['media']) }} <small>{{ $un }}</small></div>
                    <div class="text-muted" style="font-size:.76rem;">{{ $e['equipamentos'] }} {{ mb_strtolower($e['equipamentos'] === 1 ? rtrim(['camioes' => 'camião', 'viaturas' => 'viatura', 'maquinas' => 'máquina'][$grupo]) : $titulo) }} · {{ M::num($e['abastecido'], 0) }} L · {{ M::num($e['feito'], 0) }} {{ $un1 }}</div>
                </a>
            </div>
            @endforeach
        </div>
        @endif

        <div class="md-card" id="tabela">
            <div class="table-responsive">
                <table class="table md-tab mb-0">
                    <thead><tr>
                        <th style="width:34px;"><input type="checkbox" class="form-check-input" data-marcar-todos aria-label="Marcar todos"></th>
                        <th>Matrícula / ID</th><th>Proprietário</th><th>{{ $emHoras ? 'Operador' : 'Motorista' }}</th>@unless($emHoras)<th>Destino</th>@endunless<th class="text-end">Abast.</th><th class="text-end">Litros</th><th class="text-end">{{ $fez }}</th>
                        <th class="text-end">Média ({{ $un }})</th>@unless($emHoras)<th class="text-end">km/L</th>@endunless<th class="text-end">Último</th><th>Estado</th><th></th>
                    </tr></thead>
                    <tbody>
                    @php
                        // Separado por empresa, pela mesma ordem dos cartões de cima
                        $chaveEmp = fn ($n) => \App\Services\DividasCombustivel::chave($n);
                        $ordem = $empresas->pluck('nome')->map(fn ($n) => $n === 'Sem empresa' ? '' : $chaveEmp($n))->flip();
                        $porEmpresa = $linhas->groupBy(fn ($l) => $chaveEmp($l['equipamento']->empresa))->sortBy(fn ($g, $k) => $ordem[$k] ?? PHP_INT_MAX);
                        $mediaEmp = $empresas->keyBy(fn ($e) => $e['nome'] === 'Sem empresa' ? '' : $chaveEmp($e['nome']));
                    @endphp
                    @forelse($porEmpresa as $k => $grupoEmp)
                    <tr class="md-grupo"><td colspan="20">
                        <label class="d-flex flex-wrap align-items-center gap-2 mb-0">
                            <input type="checkbox" class="form-check-input mt-0" data-marcar-empresa="{{ $k }}" aria-label="Marcar todos de {{ $grupoEmp->first()['equipamento']->empresa ?: 'Sem empresa' }}">
                            <span class="fw-bold">{{ $grupoEmp->first()['equipamento']->empresa ?: 'Sem empresa' }}</span>
                            <span class="text-muted" style="font-size:.78rem;">{{ $grupoEmp->count() }} · média <b class="text-success">{{ M::med($mediaEmp[$k]['media'] ?? null) }}</b> {{ $un }}</span>
                        </label>
                    </td></tr>
                    @foreach($grupoEmp as $l)
                    @php $e = $l['equipamento']; $reg = $l['registados'][0] ?? null; @endphp
                    <tr class="md-abrir" data-abrir="{{ $e->id }}">
                        <td><input type="checkbox" class="form-check-input" data-marcar="{{ $e->id }}" data-empresa="{{ $k }}" aria-label="Marcar {{ $e->matricula }}"></td>
                        <td class="fw-bold text-nowrap"><i class="bi bi-chevron-right me-1 text-muted"></i>{{ $e->matricula }}</td>
                        <td>{{ $e->proprietario ?? '—' }}</td>
                        <td>@if($reg && auth()->user()->can('combustivel frota'))<a href="{{ route('motoristas.show', $reg) }}" class="text-decoration-none fw-semibold" title="Ver ficha e passaporte"><i class="bi bi-person-vcard me-1"></i>{{ $l['motoristas'][0] }}</a>@else{{ $l['motoristas'][0] ?? '—' }}@endif @if(count($l['motoristas']) > 1) <span class="badge bg-light text-dark border" title="{{ implode(', ', $l['motoristas']) }}">+{{ count($l['motoristas']) - 1 }}</span>@endif</td>
                        @unless($emHoras)<td>{{ $l['destinos'][0] ?? '—' }}@if(count($l['destinos']) > 1) <span class="badge bg-light text-dark border" title="{{ implode(', ', $l['destinos']) }}">+{{ count($l['destinos']) - 1 }}</span>@endif</td>@endunless
                        <td class="text-end">{{ $l['abastecimentos'] }}</td>
                        <td class="text-end">{{ M::num($l['abastecido'], 0) }}</td>
                        <td class="text-end">{{ M::num($l['feito'], $emHoras ? 1 : 0) }}</td>
                        <td class="text-end fw-bold">{{ M::med($l['media']) }}</td>
                        @unless($emHoras)<td class="text-end">{{ $l['litros'] > 0 && $l['feito'] > 0 ? M::num($l['feito'] / $l['litros'], 2) : '—' }}</td>@endunless
                        <td class="text-end">{{ M::med($l['ultima']) }}</td>
                        <td>
                            @if($l['alerta'])<span class="badge bg-danger">+{{ $l['alerta'] }}% do normal</span>@endif
                            @if($l['avisos'])<span class="badge bg-warning text-dark">{{ count($l['avisos']) }} {{ count($l['avisos']) === 1 ? 'leitura' : 'leituras' }} a corrigir</span>@endif
                            @if($l['media'] === null)<span class="badge bg-secondary">Sem dados suficientes</span>@elseif(! $l['alerta'] && ! $l['avisos'])<span class="badge bg-success">Normal</span>@endif
                        </td>
                        <td class="text-end">@can('combustivel frota')<button type="button" class="btn btn-sm btn-light" data-equip="{{ $e->id }}" data-matricula="{{ $e->matricula }}" data-tipo="{{ $e->tipo }}" data-empresa="{{ $e->empresa }}" data-proprietario="{{ $e->proprietario }}" data-leitura="{{ $e->leitura_inicial }}" aria-label="Editar {{ $e->matricula }}"><i class="bi bi-pencil"></i></button>@endcan</td>
                    </tr>
                    <tr class="md-det" data-det="{{ $e->id }}" hidden><td colspan="20">
                        @foreach($l['avisos'] as $a)
                        <div class="text-danger mb-1" style="font-size:.8rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $dia($a['data']) }}: leitura {{ M::num($a['leitura']) }} {{ $un1 }}, {{ $a['erro'] }} (antes {{ M::num($a['anterior']) }}).
                            @can('acesso combustivel')<a href="{{ route('fuel.index', ['q' => $e->matricula, 'from_date' => $a['data'], 'to_date' => $a['data']]) }}">Corrigir</a>@endcan</div>
                        @endforeach
                        @if($l['sem_leitura'])<div class="text-muted mb-1" style="font-size:.8rem;">{{ $l['sem_leitura'] }} {{ $l['sem_leitura'] === 1 ? 'abastecimento' : 'abastecimentos' }} sem leitura de {{ $emHoras ? 'horímetro' : 'km' }}: os litros contam até à leitura seguinte.</div>@endif
                        @if($l['intervalos'])
                        <table class="table table-sm mb-1"><thead><tr><th>Data</th><th>{{ $emHoras ? 'Operador' : 'Motorista' }}</th><th>Destino</th><th class="text-end">{{ $fez }} anterior</th><th class="text-end">{{ $fez }} actual</th><th class="text-end">{{ $fez }} {{ $emHoras ? 'feitas' : 'feitos' }}</th><th class="text-end">Litros</th><th class="text-end">{{ $un }}</th></tr></thead><tbody>
                            @foreach(array_slice(array_reverse($l['intervalos']), 0, 10) as $i)
                            <tr><td>{{ $dia($i['data']) }}</td><td>{{ $i['motorista'] ?? '—' }}</td><td>{{ $i['destino'] ?? '—' }}</td><td class="text-end">{{ M::num($i['de']) }}</td><td class="text-end">{{ M::num($i['ate']) }}</td><td class="text-end">{{ M::num($i['feito']) }}</td><td class="text-end">{{ M::num($i['litros']) }}</td><td class="text-end fw-bold">{{ M::med($i['media']) }}</td></tr>
                            @endforeach
                        </tbody></table>
                        @if(count($l['intervalos']) > 10)<div class="text-muted" style="font-size:.76rem;">Últimos 10 de {{ count($l['intervalos']) }}. Todos no Excel.</div>@endif
                        @else
                        <div class="text-muted" style="font-size:.8rem;">São precisas pelo menos duas leituras de {{ $emHoras ? 'horímetro' : 'km' }} para haver média.</div>
                        @endif
                    </td></tr>
                    @endforeach
                    @empty
                    <tr><td colspan="20" class="text-center text-muted py-4">Sem abastecimentos para mostrar.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="row g-3 mt-1">
            @foreach([[$emHoras ? 'Por operador' : 'Por motorista', $porMotorista], ['Por destino', $porDestino]] as [$nome, $grupoLinhas])
            @continue($grupoLinhas->isEmpty())
            <div class="col-12 col-xl-6"><div class="md-card h-100">
                <div class="md-lbl p-3 pb-0 mb-0">{{ $nome }}</div>
                <div class="table-responsive"><table class="table md-tab mb-0">
                    <thead><tr><th>Nome</th><th class="text-end">Vezes</th><th class="text-end">{{ $titulo }}</th><th class="text-end">{{ $fez }}</th><th class="text-end">Litros</th><th class="text-end">{{ $un }}</th></tr></thead>
                    <tbody>@foreach($grupoLinhas as $g)<tr><td class="fw-bold">@if(($g['registado'] ?? null) && auth()->user()->can('combustivel frota'))<a href="{{ route('motoristas.show', $g['registado']) }}" class="text-decoration-none"><i class="bi bi-person-vcard me-1"></i>{{ $g['nome'] }}</a>@else{{ $g['nome'] }}@endif</td><td class="text-end">{{ $g['vezes'] }}</td><td class="text-end">{{ $g['equipamentos'] }}</td><td class="text-end">{{ M::num($g['feito'], $emHoras ? 1 : 0) }}</td><td class="text-end">{{ M::num($g['litros'], 0) }}</td><td class="text-end fw-bold">{{ M::med($g['media']) }}</td></tr>@endforeach</tbody>
                </table></div>
            </div></div>
            @endforeach
        </div>
        <p class="text-muted mt-2 mb-0" style="font-size:.76rem;">Média = litros abastecidos depois da primeira leitura ÷ {{ $emHoras ? 'horas trabalhadas' : 'km percorridos × 100' }}. A da empresa usa os totais de todos os seus equipamentos. Alerta: o último intervalo gastou mais de 20% acima do normal do próprio equipamento.</p>
    </div>

    {{-- Fora de #medias: a actualização automática não apaga a seleção --}}
    <div class="md-sel px-3 py-2 mt-3 d-none flex-wrap align-items-center gap-2" id="barraSel">
        <span class="fw-bold me-auto"><span data-n>0</span> selecionados</span>
        <a class="btn btn-sm btn-light fw-bold" data-exportar="pdf" href="#"><i class="bi bi-file-earmark-pdf text-danger me-1"></i>PDF</a>
        <a class="btn btn-sm btn-light fw-bold" data-exportar="excel" href="#"><i class="bi bi-file-earmark-excel text-success me-1"></i>Excel</a>
        <button type="button" class="btn btn-sm btn-link text-white" data-limpar-sel>Limpar</button>
    </div>
</div>

@can('combustivel frota')@include('fuel._modal_equip')@endcan

<script>
(function () {
    // Camiões marcados para o PDF / Excel
    const sel = new Set();
    const urlSel = @js(route('fuel.medias.selecionados', ['grupo' => $grupo] + array_filter(['de' => $f['de'], 'ate' => $f['ate']])));
    const caixas = () => [...document.querySelectorAll('#medias [data-marcar]')];
    function marcar() {
        caixas().forEach(c => { c.checked = sel.has(c.dataset.marcar); });
        document.querySelectorAll('#medias [data-marcar-empresa]').forEach(g => {
            const delas = caixas().filter(c => c.dataset.empresa === g.dataset.marcarEmpresa);
            const n = delas.filter(c => c.checked).length;
            g.checked = n > 0 && n === delas.length; g.indeterminate = n > 0 && n < delas.length;
        });
        const todos = document.querySelector('#medias [data-marcar-todos]');
        if (todos) { todos.checked = sel.size > 0 && sel.size === caixas().length; todos.indeterminate = sel.size > 0 && sel.size < caixas().length; }
        const barra = document.getElementById('barraSel');
        barra.classList.toggle('d-none', sel.size === 0);
        barra.classList.toggle('d-flex', sel.size > 0);
        barra.querySelector('[data-n]').textContent = sel.size;
        const ids = [...sel].map(id => 'ids[]=' + encodeURIComponent(id)).join('&');
        barra.querySelectorAll('[data-exportar]').forEach(a => { a.href = urlSel + (urlSel.includes('?') ? '&' : '?') + 'formato=' + a.dataset.exportar + '&' + ids; });
    }
    document.addEventListener('change', e => {
        const c = e.target;
        if (c.matches('#medias [data-marcar]')) c.checked ? sel.add(c.dataset.marcar) : sel.delete(c.dataset.marcar);
        else if (c.matches('#medias [data-marcar-empresa]')) caixas().filter(x => x.dataset.empresa === c.dataset.marcarEmpresa).forEach(x => c.checked ? sel.add(x.dataset.marcar) : sel.delete(x.dataset.marcar));
        else if (c.matches('#medias [data-marcar-todos]')) caixas().forEach(x => c.checked ? sel.add(x.dataset.marcar) : sel.delete(x.dataset.marcar));
        else return;
        marcar();
    });
    document.addEventListener('click', e => { if (e.target.closest('[data-limpar-sel]')) { sel.clear(); marcar(); } });

    const abertos = new Set();
    const mostrar = () => document.querySelectorAll('#medias [data-det]').forEach(l => {
        const aberto = abertos.has(l.dataset.det);
        l.hidden = !aberto;
        const seta = document.querySelector(`#medias [data-abrir="${l.dataset.det}"] .bi-chevron-right, #medias [data-abrir="${l.dataset.det}"] .bi-chevron-down`);
        if (seta) { seta.classList.toggle('bi-chevron-right', !aberto); seta.classList.toggle('bi-chevron-down', aberto); }
    });

    document.addEventListener('click', e => {
        if (e.target.closest('[data-equip], [data-marcar], a')) return; // editar, marcar ou abrir a ficha não abrem a linha
        const l = e.target.closest('#medias [data-abrir]');
        if (l) { abertos.has(l.dataset.abrir) ? abertos.delete(l.dataset.abrir) : abertos.add(l.dataset.abrir); mostrar(); }
    });

    // Um abastecimento em qualquer lado (central, tablet ou pedido) actualiza a página sem a recarregar
    let ocupado = false;
    async function verificar() {
        if (ocupado || document.hidden || document.querySelector('.modal.show')) return;
        ocupado = true;
        try {
            const r = await fetch(@js(route('fuel.medias.sinal')), { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!r.ok) return;
            const alvo = document.getElementById('medias');
            if ((await r.json()).s === alvo.dataset.sinal) return;
            const h = await fetch(location.href, { cache: 'no-store' });
            const novo = new DOMParser().parseFromString(await h.text(), 'text/html').getElementById('medias');
            if (novo) { alvo.innerHTML = novo.innerHTML; alvo.dataset.sinal = novo.dataset.sinal; mostrar(); marcar(); }
        } catch (e) { /* sem rede: tenta no ciclo seguinte */ } finally { ocupado = false; }
    }
    setInterval(verificar, 4000);
    document.addEventListener('visibilitychange', verificar);
})();
</script>
</x-app-layout>
