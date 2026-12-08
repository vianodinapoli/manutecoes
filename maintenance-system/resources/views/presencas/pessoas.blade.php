@php
    $iniciais = fn ($n) => collect(preg_split('/\s+/', trim($n)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $dadosJs = $pessoas->mapWithKeys(fn ($p) => [$p->id => [
        'id' => $p->id, 'empresa_id' => $p->empresa_id, 'tipo' => $p->tipo, 'nome' => $p->nome, 'funcao' => $p->funcao,
        'telefone' => $p->telefone, 'motorista_id' => $p->motorista_id, 'viatura_id' => $p->viatura_id,
        'hora_entrada' => $p->hora_entrada, 'hora_saida' => $p->hora_saida, 'notas' => $p->notas, 'codigo' => $p->cartao_codigo,
    ]]);
@endphp
<x-app-layout>
<div class="pr-wrap">
    @include('presencas._topo', [
        'titulo' => 'Pessoas e cartões',
        'sub'    => 'Cada pessoa tem um cartão com QR. O código começa pelo código da empresa.',
        'accoes' => $empresas->isEmpty() ? '' : '<button type="button" class="pr-btn" onclick="imprimirSel()"><i class="bi bi-printer"></i>Imprimir selecionados</button>'
            . '<button type="button" class="pr-btn azul" onclick="abrirPessoa()"><i class="bi bi-plus-lg"></i>Novo cartão</button>',
    ])

    @if($empresas->isEmpty())
        <div class="pr-card pr-vazio">Primeiro crie uma empresa (com o código e o horário). <a href="{{ route('presencas.empresas') }}">Criar empresa</a></div>
    @else
    <div class="pr-card">
        <div class="d-flex gap-2 align-items-center flex-wrap p-3 border-bottom">
            <input type="search" id="pBusca" class="form-control form-control-sm" style="max-width:280px" placeholder="Procurar nome, código, função ou matrícula" oninput="filtrar()">
            <select id="pEmpresa" class="form-select form-select-sm" style="max-width:220px" onchange="filtrar()">
                <option value="">Todas as empresas</option>
                @foreach($empresas as $e)<option value="{{ $e->id }}">{{ $e->nome }} ({{ $e->codigo }})</option>@endforeach
            </select>
            <select id="pTipo" class="form-select form-select-sm" style="max-width:170px" onchange="filtrar()">
                <option value="">Motoristas e trabalhadores</option>
                @foreach(\App\Models\PresencaPessoa::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}s</option>@endforeach
            </select>
            <span class="ms-auto pr-sub" id="pConta">{{ $pessoas->count() }} pessoa(s)</span>
        </div>

        @if($pessoas->isEmpty())
            <div class="pr-vazio">Ainda não há cartões. Carregue em «Novo cartão».</div>
        @else
        <div class="table-responsive">
        <table class="pr-tab">
            <thead><tr><th style="width:30px"><input type="checkbox" onclick="document.querySelectorAll('.pSel').forEach(c => { if (c.closest('tr').style.display !== 'none') c.checked = this.checked; })"></th>
                <th>Pessoa</th><th>Cartão</th><th>Empresa</th><th>Horário</th><th>Viatura</th><th class="text-end">Acções</th></tr></thead>
            <tbody>
            @foreach($pessoas as $p)
                <tr data-empresa="{{ $p->empresa_id }}" data-tipo="{{ $p->tipo }}"
                    data-busca="{{ mb_strtolower($p->nome . ' ' . $p->cartao_codigo . ' ' . $p->funcao . ' ' . $p->viatura?->matricula) }}"
                    style="{{ $p->activo ? '' : 'opacity:.55' }}">
                    <td><input type="checkbox" class="pSel" value="{{ $p->id }}" @disabled(! $p->activo)></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            @if($p->foto_path)<img src="{{ $p->fotoUrl() }}" class="pr-av" alt="">@else<span class="pr-av">{{ $iniciais($p->nome) }}</span>@endif
                            <div>
                                <a class="pr-nome" href="{{ route('presencas.pessoas.ficha', $p) }}">{{ $p->nome }}</a>
                                @if($p->positivos_count)<span class="pr-chip vermelho" title="Testes de bafómetro positivos"><i class="bi bi-exclamation-triangle-fill"></i>{{ $p->positivos_count }}</span>@endif
                                <div class="pr-sub">{{ \App\Models\PresencaPessoa::TIPOS[$p->tipo] }}{{ $p->funcao ? ' · ' . $p->funcao : '' }}{{ $p->motorista ? ' · motorista registado' : '' }}</div>
                            </div>
                        </div>
                    </td>
                    <td><span class="pr-mat">{{ $p->cartao_codigo }}</span> @unless($p->activo)<span class="pr-chip vermelho">desactivado</span>@endunless</td>
                    <td>{{ $p->empresa->nome }}</td>
                    <td>{{ $p->horaEntrada() }}–{{ $p->horaSaida() }} @if($p->hora_entrada || $p->hora_saida)<span class="pr-chip azul" title="Horário próprio">próprio</span>@endif</td>
                    <td>@if($p->viatura)<span class="pr-mat">{{ $p->viatura->matricula }}</span>@else <span class="pr-sub">-</span> @endif</td>
                    <td class="text-end text-nowrap">
                        <a class="pr-btn" style="padding:5px 9px" title="Imprimir cartão" target="_blank" href="{{ route('presencas.cartoes', ['ids' => $p->id]) }}"><i class="bi bi-printer"></i></a>
                        <button type="button" class="pr-btn" style="padding:5px 9px" title="Editar" onclick="abrirPessoa({{ $p->id }})"><i class="bi bi-pencil"></i></button>
                        <form method="post" action="{{ route('presencas.pessoas.novo-cartao', $p) }}" class="d-inline">@csrf
                            <button class="pr-btn" style="padding:5px 9px" title="Cartão perdido: novo QR"
                                    data-premir="Fazer um novo cartão para {{ $p->nome }}?" data-premir-texto="O cartão actual deixa de valer. Vai ter de imprimir o novo." data-premir-tipo="aviso" data-premir-botao="Novo cartão"><i class="bi bi-arrow-repeat"></i></button>
                        </form>
                        <form method="post" action="{{ route('presencas.pessoas.toggle', $p) }}" class="d-inline">@csrf
                            <button class="pr-btn" style="padding:5px 9px" title="{{ $p->activo ? 'Desactivar cartão' : 'Activar cartão' }}"
                                    data-premir="{{ $p->activo ? 'Desactivar' : 'Activar' }} o cartão de {{ $p->nome }}?" data-premir-tipo="{{ $p->activo ? 'perigo' : 'info' }}" data-premir-botao="{{ $p->activo ? 'Desactivar' : 'Activar' }}"><i class="bi {{ $p->activo ? 'bi-slash-circle' : 'bi-check-circle' }}"></i></button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
    @endif
</div>

{{-- Modal: criar / editar pessoa --}}
<div class="modal fade" id="mPessoa" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content pr-form" method="post" enctype="multipart/form-data" id="fPessoa" action="{{ route('presencas.pessoas.store') }}">
      @csrf
      <input type="hidden" name="_method" id="fMetodo" value="POST">
      <div class="modal-header"><h5 class="modal-title" id="mTitulo">Novo cartão</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label>Tipo</label>
            <div class="btn-group w-100" role="group">
              <input type="radio" class="btn-check" name="tipo" id="tTrab" value="trabalhador" checked onchange="tipoMudou()">
              <label class="btn btn-outline-primary" for="tTrab"><i class="bi bi-person-workspace me-1"></i>Trabalhador</label>
              <input type="radio" class="btn-check" name="tipo" id="tMot" value="motorista" onchange="tipoMudou()">
              <label class="btn btn-outline-primary" for="tMot"><i class="bi bi-truck me-1"></i>Motorista</label>
            </div>
          </div>
          <div class="col-md-6">
            <label>Empresa</label>
            <select name="empresa_id" id="fEmpresa" class="form-select" required>
              @foreach($empresas as $e)<option value="{{ $e->id }}">{{ $e->nome }} ({{ $e->codigo }}) · {{ $e->hora_entrada }}–{{ $e->hora_saida }}</option>@endforeach
            </select>
          </div>
          <div class="col-12" id="wMotorista" style="display:none">
            <label>Motorista já registado <span class="pr-sub">(opcional: liga a carta e o passaporte à ficha)</span></label>
            <select name="motorista_id" id="fMotorista" class="form-select" onchange="motoristaMudou()">
              <option value="">— Não está registado —</option>
              @foreach($motoristas as $m)<option value="{{ $m->id }}" data-nome="{{ $m->nome }}" data-tel="{{ $m->telefone }}">{{ $m->nome }}{{ $m->empresa ? ' · ' . $m->empresa : '' }}</option>@endforeach
            </select>
          </div>
          <div class="col-md-6"><label>Nome completo</label><input name="nome" id="fNome" class="form-control" required maxlength="150"></div>
          <div class="col-md-3"><label>Função</label><input name="funcao" id="fFuncao" class="form-control" maxlength="100" placeholder="Ex: Operador"></div>
          <div class="col-md-3"><label>Telefone</label><input name="telefone" id="fTel" class="form-control" maxlength="30"></div>
          <div class="col-md-6">
            <label>Viatura habitual <span class="pr-sub">(da frota)</span></label>
            <select name="viatura_id" id="fViatura" class="form-select">
              <option value="">— Sem viatura —</option>
              @foreach($viaturas as $v)<option value="{{ $v->id }}">{{ $v->matricula }}{{ $v->empresa ? ' · ' . $v->empresa : '' }}{{ $v->tipo ? ' · ' . $v->tipo : '' }}</option>@endforeach
            </select>
          </div>
          <div class="col-md-3"><label>Entrada própria</label><input type="time" name="hora_entrada" id="fEnt" class="form-control"></div>
          <div class="col-md-3"><label>Saída própria</label><input type="time" name="hora_saida" id="fSai" class="form-control"></div>
          <div class="col-12 pr-sub" style="margin-top:-6px">Deixe a entrada e a saída vazias para usar o horário da empresa.</div>
          <div class="col-md-6"><label>Foto <span class="pr-sub">(aparece no cartão e no tablet)</span></label><input type="file" name="foto" accept="image/*" class="form-control"></div>
          <div class="col-md-6"><label>Notas</label><input name="notas" id="fNotas" class="form-control" maxlength="1000"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Cancelar</button><button class="pr-btn azul" id="fBotao">Criar cartão</button></div>
    </form>
  </div>
</div>

<script>
const PESSOAS = @json($dadosJs);
const URL_UPD = @json(route('presencas.pessoas.update', '__ID__'));
const URL_NOVO = @json(route('presencas.pessoas.store'));
const URL_CARTOES = @json(route('presencas.cartoes'));

function filtrar() {
    const q = document.getElementById('pBusca').value.trim().toLowerCase();
    const e = document.getElementById('pEmpresa').value, t = document.getElementById('pTipo').value;
    let n = 0;
    document.querySelectorAll('tbody tr[data-busca]').forEach(tr => {
        const ok = (!q || tr.dataset.busca.includes(q)) && (!e || tr.dataset.empresa === e) && (!t || tr.dataset.tipo === t);
        tr.style.display = ok ? '' : 'none';
        if (ok) n++;
    });
    document.getElementById('pConta').textContent = n + ' pessoa(s)';
}
function imprimirSel() {
    const ids = [...document.querySelectorAll('.pSel:checked')].map(c => c.value);
    if (!ids.length) { showToast('Escolha as pessoas na lista (caixa à esquerda).', 'warning'); return; }
    window.open(URL_CARTOES + '?ids=' + ids.join(','), '_blank');
}
function tipoMudou() {
    document.getElementById('wMotorista').style.display = document.getElementById('tMot').checked ? '' : 'none';
}
function motoristaMudou() {
    const o = document.getElementById('fMotorista').selectedOptions[0];
    if (o && o.value) {
        document.getElementById('fNome').value = o.dataset.nome || '';
        if (o.dataset.tel) document.getElementById('fTel').value = o.dataset.tel;
    }
}
function abrirPessoa(id) {
    const p = id ? PESSOAS[id] : null, f = document.getElementById('fPessoa');
    f.reset();
    f.action = p ? URL_UPD.replace('__ID__', id) : URL_NOVO;
    document.getElementById('fMetodo').value = p ? 'PUT' : 'POST';
    document.getElementById('mTitulo').textContent = p ? 'Editar ' + p.nome + ' · ' + p.codigo : 'Novo cartão';
    document.getElementById('fBotao').textContent = p ? 'Gravar' : 'Criar cartão';
    if (p) {
        document.getElementById(p.tipo === 'motorista' ? 'tMot' : 'tTrab').checked = true;
        document.getElementById('fEmpresa').value = p.empresa_id;
        document.getElementById('fMotorista').value = p.motorista_id || '';
        document.getElementById('fNome').value = p.nome || '';
        document.getElementById('fFuncao').value = p.funcao || '';
        document.getElementById('fTel').value = p.telefone || '';
        document.getElementById('fViatura').value = p.viatura_id || '';
        document.getElementById('fEnt').value = p.hora_entrada || '';
        document.getElementById('fSai').value = p.hora_saida || '';
        document.getElementById('fNotas').value = p.notas || '';
    }
    tipoMudou();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('mPessoa')).show();
}
</script>
</x-app-layout>
