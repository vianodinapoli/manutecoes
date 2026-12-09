@php
    $ant = $mes->copy()->subMonth()->format('Y-m');
    $seg = $mes->copy()->addMonth()->format('Y-m');
    $qs = fn ($extra = []) => array_filter(['mes' => $mes->format('Y-m'), 'empresa' => $empresaId, 'tipo' => $tipo] + $extra);
    $todasPessoas = collect($mapa['linhas'])->pluck('pessoa');
    $cel = function ($c) {
        return match ($c['estado']) {
            'ok'       => ['<i class="bi bi-check-lg"></i>', 'mp-ok'],
            'atraso'   => ['<i class="bi bi-check-lg"></i>', 'mp-atraso'],
            'meio_dia' => [e('½'), 'mp-meio'],
            'falta'    => ['<i class="bi bi-x-lg"></i>', 'mp-falta'],
            'ausencia' => [e($c['letra']), 'mp-aus'],
            'folga'    => ['', 'mp-folga'],
            'hoje'     => ['·', 'mp-hoje'],
            default    => ['', 'mp-nada'],
        };
    };
@endphp
<x-app-layout>
<style>
    .mp-wrap { overflow-x:auto; }
    .mp { border-collapse:separate; border-spacing:0; font-size:.74rem; min-width:100%; }
    .mp th, .mp td { border-bottom:1px solid #f1f4f8; text-align:center; padding:0; }
    .mp thead th { font-size:.62rem; color:#94a3b8; font-weight:700; padding:6px 0; background:#f8fafc; position:sticky; top:0; }
    .mp thead th.fds { color:#cbd5e1; }
    .mp .nm { text-align:left; padding:6px 10px; min-width:200px; position:sticky; left:0; background:#fff; z-index:1; border-right:1px solid #eef1f5; }
    .mp thead .nm { background:#f8fafc; z-index:2; }
    .mp td.d { width:28px; min-width:28px; height:30px; cursor:pointer; position:relative; font-weight:800; }
    .mp td.d:hover { outline:2px solid #93c5fd; outline-offset:-2px; }
    .mp-ok { color:#16a34a; } .mp-atraso { color:#ea580c; background:#fff7ed; } .mp-meio { color:#2563eb; background:#eff6ff; }
    .mp-falta { color:#dc2626; background:#fef2f2; } .mp-aus { color:#7c3aed; background:#f5f3ff; font-size:.68rem; }
    .mp-folga { background:repeating-linear-gradient(45deg,#f8fafc,#f8fafc 4px,#f1f5f9 4px,#f1f5f9 8px); } .mp-hoje { color:#94a3b8; } .mp-nada { }
    .mp td.d .nt { position:absolute; top:1px; right:2px; width:6px; height:6px; border-radius:50%; background:#0ea5e9; }
    .mp td.d .vt { position:absolute; bottom:1px; right:2px; font-size:.5rem; color:#c2410c; }
    .mp .tot { font-size:.7rem; font-weight:700; padding:0 8px; white-space:nowrap; color:#334155; }
    .mp-leg { display:flex; gap:14px; flex-wrap:wrap; font-size:.72rem; color:#64748b; padding:10px 14px; border-top:1px solid #eef1f5; }
    .mp-leg b { display:inline-block; width:20px; text-align:center; border-radius:4px; margin-right:3px; }
    .rk { list-style:none; padding:0; margin:0; }
    .rk li { display:flex; justify-content:space-between; padding:7px 14px; border-bottom:1px solid #f1f4f8; font-size:.8rem; }
    .rk li:last-child { border-bottom:0; }
</style>
<div class="pr-wrap" style="max-width:1500px">
    @include('presencas._topo', [
        'titulo' => 'Mapa de ' . $mes->locale('pt')->translatedFormat('F \d\e Y'),
        'sub'    => 'Clique num dia para ver as horas e escrever uma nota (fica no PDF).',
        'accoes' => '<button type="button" class="pr-btn" onclick="abrirAusencia()"><i class="bi bi-umbrella"></i>Marcar férias / baixa</button>'
            . '<a class="pr-btn" href="' . route('presencas.mapa.excel', $qs()) . '"><i class="bi bi-file-earmark-excel"></i>Excel</a>'
            . '<a class="pr-btn azul" target="_blank" href="' . route('presencas.mapa.pdf', $qs()) . '"><i class="bi bi-file-earmark-pdf"></i>PDF do mês</a>',
    ])

    <div class="pr-card mb-3">
        <form method="get" class="d-flex gap-2 align-items-center flex-wrap p-3">
            <a class="pr-btn" href="{{ route('presencas.mapa', $qs(['mes' => $ant])) }}"><i class="bi bi-chevron-left"></i></a>
            <input type="month" name="mes" value="{{ $mes->format('Y-m') }}" class="form-control form-control-sm" style="max-width:170px" onchange="this.form.submit()">
            <a class="pr-btn" href="{{ route('presencas.mapa', $qs(['mes' => $seg])) }}"><i class="bi bi-chevron-right"></i></a>
            <select name="empresa" class="form-select form-select-sm" style="max-width:220px" onchange="this.form.submit()">
                <option value="">Todas as empresas</option>
                @foreach($empresas as $e)<option value="{{ $e->id }}" @selected($empresaId === $e->id)>{{ $e->nome }}</option>@endforeach
            </select>
            <select name="tipo" class="form-select form-select-sm" style="max-width:200px" onchange="this.form.submit()">
                <option value="">Motoristas e trabalhadores</option>
                @foreach(\App\Models\PresencaPessoa::TIPOS as $k => $v)<option value="{{ $k }}" @selected($tipo === $k)>{{ $v }}s</option>@endforeach
            </select>
        </form>
    </div>

    <div class="pr-card mb-3">
        @if(empty($mapa['linhas']))
            <div class="pr-vazio">Sem pessoas para mostrar.</div>
        @else
        <div class="mp-wrap">
        <table class="mp">
            <thead><tr>
                <th class="nm">Pessoa</th>
                @foreach($mapa['dias'] as $d)<th class="{{ $d->isWeekend() ? 'fds' : '' }}">{{ $d->format('d') }}<br>{{ mb_substr($d->locale('pt')->translatedFormat('D'), 0, 1) }}</th>@endforeach
                <th class="tot" title="Dias presente">Pres.</th><th class="tot" title="Atrasos (minutos)">Atr.</th><th class="tot" title="Faltas">Falt.</th><th class="tot" title="Férias / baixa">Aus.</th>
            </tr></thead>
            <tbody>
            @foreach($mapa['linhas'] as $l)
                @php $p = $l['pessoa']; @endphp
                <tr>
                    <td class="nm"><a class="pr-nome" href="{{ route('presencas.pessoas.ficha', [$p, 'mes' => $mes->format('Y-m')]) }}">{{ $p->nome }}</a>
                        <div class="pr-sub">{{ $p->empresa->codigo }} · {{ \App\Models\PresencaPessoa::TIPOS[$p->tipo] }}</div></td>
                    @foreach($l['dias'] as $k => $c)
                        @php [$sim, $cls] = $cel($c); @endphp
                        <td class="d {{ $cls }}" data-p="{{ $p->id }}" data-nome="{{ $p->nome }}" data-dia="{{ $k }}" data-c='@json($c)' onclick="abrirDia(this)"
                            title="{{ $c['entrada'] ? $c['entrada'] . ($c['saida'] ? '–' . $c['saida'] : '') : '' }}{{ $c['estado'] === 'atraso' ? ' · atraso ' . $c['atraso'] . ' min' : '' }}{{ $c['nota'] ? ' · ' . $c['nota'] : '' }}">
                            {!! $sim !!}@if($c['nota'])<span class="nt"></span>@endif @if($c['outra_viatura'])<span class="vt">V</span>@endif
                        </td>
                    @endforeach
                    <td class="tot">{{ $l['tot']['presentes'] }}</td>
                    <td class="tot" style="color:#ea580c">{{ $l['tot']['atrasos'] }}@if($l['tot']['min_atraso'])<span class="pr-sub"> ({{ $l['tot']['min_atraso'] }}′)</span>@endif</td>
                    <td class="tot" style="color:#dc2626">{{ $l['tot']['faltas'] }}</td>
                    <td class="tot" style="color:#7c3aed">{{ $l['tot']['ausencias'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="mp-leg">
            <span><b class="mp-ok"><i class="bi bi-check-lg"></i></b>Presente</span><span><b class="mp-atraso"><i class="bi bi-check-lg"></i></b>Atrasado</span><span><b class="mp-meio">½</b>Entrou a meio do dia</span>
            <span><b class="mp-falta"><i class="bi bi-x-lg"></i></b>Falta</span><span><b class="mp-aus">F</b>Férias (B baixa, J justificada)</span>
            <span><b class="mp-folga">&nbsp;</b>Folga</span><span><b style="color:#0ea5e9">●</b>Tem nota</span><span><b style="color:#c2410c">V</b>Outra viatura</span>
        </div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="pr-card">
                <div class="p-3 border-bottom fw-bold"><i class="bi bi-alarm text-danger me-1"></i>Quem mais se atrasa</div>
                @if($atrasam->isEmpty())<div class="pr-vazio">Ninguém se atrasou neste mês.</div>@else
                <ul class="rk">@foreach($atrasam as $i => $l)<li><span>{{ $i + 1 }}. {{ $l['pessoa']->nome }} <span class="pr-sub">{{ $l['pessoa']->empresa->codigo }}</span></span><b style="color:#ea580c">{{ $l['tot']['atrasos'] }} atraso(s) · {{ $l['tot']['min_atraso'] }} min</b></li>@endforeach</ul>
                @endif
            </div>
        </div>
        <div class="col-md-6">
            <div class="pr-card">
                <div class="p-3 border-bottom fw-bold"><i class="bi bi-sunrise text-success me-1"></i>Quem chega sempre cedo</div>
                @if($cedo->isEmpty())<div class="pr-vazio">Aparece quem chegou antes da hora em 3 dias ou mais, sem nenhum atraso.</div>@else
                <ul class="rk">@foreach($cedo as $i => $l)<li><span>{{ $i + 1 }}. {{ $l['pessoa']->nome }} <span class="pr-sub">{{ $l['pessoa']->empresa->codigo }}</span></span><b style="color:#16a34a">em média {{ $l['tot']['media_cedo'] }} min antes</b></li>@endforeach</ul>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Modal: um dia --}}
<div class="modal fade" id="mDia" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content pr-form" method="post" action="{{ route('presencas.notas') }}">
      @csrf
      <input type="hidden" name="pessoa_id" id="dPessoa"><input type="hidden" name="data" id="dData">
      <div class="modal-header"><h5 class="modal-title" id="dTitulo"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div id="dInfo" class="mb-3" style="font-size:.86rem"></div>
        <label>Nota do administrador <span class="pr-sub">(vazia apaga)</span></label>
        <textarea name="nota" id="dNota" class="form-control" rows="3" maxlength="500" placeholder="Ex: Faltou por doença do filho, avisou por telefone."></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Fechar</button><button class="pr-btn azul">Gravar nota</button></div>
    </form>
  </div>
</div>

{{-- Modal: férias / baixa --}}
<div class="modal fade" id="mAus" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content pr-form" method="post" action="{{ route('presencas.ausencias.store') }}">
      @csrf
      <div class="modal-header"><h5 class="modal-title">Marcar férias, baixa ou falta justificada</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12"><label>Pessoa</label>
            <select name="pessoa_id" id="aPessoa" class="form-select" required>
              @foreach($todasPessoas as $p)<option value="{{ $p->id }}">{{ $p->nome }} · {{ $p->empresa->codigo }}</option>@endforeach
            </select></div>
          <div class="col-12"><label>Tipo</label>
            <select name="tipo" class="form-select">@foreach(\App\Models\PresencaAusencia::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
          <div class="col-6"><label>De</label><input type="date" name="de" id="aDe" class="form-control" required></div>
          <div class="col-6"><label>Até</label><input type="date" name="ate" id="aAte" class="form-control" required></div>
          <div class="col-12"><label>Nota</label><input name="nota" class="form-control" maxlength="500"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Cancelar</button><button class="pr-btn azul">Gravar</button></div>
    </form>
  </div>
</div>

<script>
const NOMES_EST = { ok: 'Presente', atraso: 'Atrasado', meio_dia: 'Entrou a meio do dia', falta: 'Falta', ausencia: 'Ausência', folga: 'Folga', hoje: 'Ainda não chegou', futuro: 'Ainda não chegou este dia', antes: 'Antes de ter cartão' };
const AUS = @json(\App\Models\PresencaAusencia::TIPOS);
function abrirDia(td) {
    const c = JSON.parse(td.dataset.c), [a, m, d] = td.dataset.dia.split('-');
    document.getElementById('dPessoa').value = td.dataset.p;
    document.getElementById('dData').value = td.dataset.dia;
    document.getElementById('dTitulo').textContent = td.dataset.nome + ' · ' + d + '/' + m + '/' + a;
    let h = '<b>' + (c.estado === 'ausencia' ? (AUS[c.tipo_ausencia] || 'Ausência') : NOMES_EST[c.estado] || '') + '</b>';
    if (c.entrada) h += '<br>Entrada ' + c.entrada + (c.saida ? ' · Saída ' + c.saida : ' · ainda sem saída');
    if (c.estado === 'atraso') h += '<br><span style="color:#ea580c">Atraso de ' + c.atraso + ' min</span>';
    if (c.atraso < 0) h += '<br><span style="color:#16a34a">Chegou ' + (-c.atraso) + ' min antes da hora</span>';
    if (c.outra_viatura) h += '<br><span style="color:#c2410c">Veio com outra viatura</span>';
    document.getElementById('dInfo').innerHTML = h;
    document.getElementById('dNota').value = c.nota || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('mDia')).show();
}
function abrirAusencia() {
    const hoje = new Date().toISOString().slice(0, 10);
    document.getElementById('aDe').value = hoje;
    document.getElementById('aAte').value = hoje;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('mAus')).show();
}
</script>
</x-app-layout>
