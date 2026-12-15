{{--
    View parcial — carregada via fetch no modalPrincipal do index
    NÃO usa x-app-layout
    Recebe: $discharge, $operation, $items (saldo sem contar este camião), $actuais [id produto => qtd]
--}}
@php
    $palette = [
        ['bg' => '#e8f0fe', 'bd' => '#1a56db', 'tx' => '#1a56db'],
        ['bg' => '#fde8e8', 'bd' => '#dc3545', 'tx' => '#dc3545'],
        ['bg' => '#e6f4ec', 'bd' => '#198754', 'tx' => '#198754'],
        ['bg' => '#fff3cd', 'bd' => '#fd7e14', 'tx' => '#b35c00'],
        ['bg' => '#f3e8ff', 'bd' => '#6f42c1', 'tx' => '#6f42c1'],
        ['bg' => '#e0f7fc', 'bd' => '#0aa2c0', 'tx' => '#0aa2c0'],
    ];
    $fmt = fn ($n) => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
@endphp

@if ($errors->any())
<div class="alert alert-danger py-2 small mx-1 mb-3">
    <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif

<form action="{{ route('discharges.update', $discharge->id) }}" method="POST" id="formEditar">
    @csrf
    @method('PUT')

    <div class="alert py-2 mb-3 border-0" style="border-radius:8px;background:#fff8e6;color:#856404;font-size:.78rem;">
        <i class="bi bi-ship me-1"></i>Operação <strong>{{ $operation->navio }}</strong> · {{ $operation->empresa }}
    </div>

    {{-- Transporte --}}
    <h6 class="fw-bold text-warning border-bottom pb-2 mb-3"><i class="bi bi-truck me-1"></i> Transporte</h6>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Matrícula</label>
            <input type="text" name="matricula" id="ed_matricula" class="form-control @error('matricula') is-invalid @enderror"
                   value="{{ old('matricula', $discharge->matricula) }}" required>
            @error('matricula')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Motorista</label>
            <input type="text" name="motorista" id="ed_motorista" class="form-control @error('motorista') is-invalid @enderror"
                   value="{{ old('motorista', $discharge->motorista) }}" required>
            @error('motorista')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            @php
                $lista_ed  = collect($operation->transportadoras ?? []);
                $valTp_ed  = trim((string) old('transportadora', $discharge->transportadora));
                $naLista_ed = $valTp_ed !== '' && $lista_ed->contains(fn ($t) => mb_strtolower($t['nome']) === mb_strtolower($valTp_ed));
            @endphp
            <label class="small fw-bold text-muted">Transportadora</label>

            @if($lista_ed->isNotEmpty())
                {{-- Lista da operação + opção "Outra" --}}
                <select id="ed_transp_sel" class="form-select @error('transportadora') is-invalid @enderror"
                        onchange="edTranspChange()" required>
                    <option value="">Seleccione…</option>
                    @foreach($lista_ed as $t)
                        <option value="{{ $t['nome'] }}"
                                @selected($naLista_ed && mb_strtolower($valTp_ed) === mb_strtolower($t['nome']))>
                            {{ !empty($t['extra']) ? '(fora da lista) ' : '' }}{{ $t['nome'] }}
                        </option>
                    @endforeach
                    <option value="__nova__" @selected($valTp_ed !== '' && ! $naLista_ed)>Outra (não está na lista)…</option>
                </select>

                <input type="text" id="ed_transp_nova" class="form-control mt-2"
                       style="display:none;border:2px solid #fd7e14;background:#fff4e6;"
                       placeholder="Nome da transportadora" maxlength="100"
                       value="{{ $valTp_ed !== '' && ! $naLista_ed ? $valTp_ed : '' }}"
                       oninput="edTranspSync()">

                <div id="ed_transp_aviso" class="mt-1"
                     style="display:none;background:#fd7e14;color:#fff;border-radius:6px;padding:4px 8px;font-size:.72rem;font-weight:600;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Fora da lista desta operação. Será acrescentada e ficará a laranja.
                </div>

                <input type="hidden" name="transportadora" id="ed_transp_val" value="{{ $valTp_ed }}">
            @else
                {{-- Operação sem lista: campo livre --}}
                <input type="text" name="transportadora" class="form-control @error('transportadora') is-invalid @enderror"
                       value="{{ $valTp_ed }}" placeholder="Nome da empresa" required>
            @endif
            @error('transportadora')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        {{-- Tipo de atrelado (definido no porto) --}}
        <div class="col-md-4">
            @php $atr_ed = old('tipo_atrelado', $discharge->tipo_atrelado); @endphp
            <label class="small fw-bold text-muted">Tipo de atrelado</label>
            <div class="btn-group w-100" role="group">
                <input type="radio" class="btn-check" name="tipo_atrelado" id="ed_atr_normal" value="normal"
                       autocomplete="off" required onchange="edCalc()" {{ $atr_ed === 'normal' ? 'checked' : '' }}>
                <label class="btn btn-outline-primary" for="ed_atr_normal">Normal <small>(até {{ $operation->limiteAtreladoTexto() }})</small></label>

                <input type="radio" class="btn-check" name="tipo_atrelado" id="ed_atr_link" value="link"
                       autocomplete="off" onchange="edCalc()" {{ $atr_ed === 'link' ? 'checked' : '' }}>
                <label class="btn btn-outline-danger" for="ed_atr_link">Link <small>(mais de {{ $operation->limiteAtreladoTexto() }})</small></label>
            </div>
            @error('tipo_atrelado')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            <div id="ed_atr_aviso" class="mt-1"
                 style="display:none;background:#fd7e14;color:#fff;border-radius:6px;padding:4px 8px;font-size:.72rem;font-weight:600;"></div>
        </div>

        {{-- Matrículas dos atrelados (o link tem dois) --}}
        <div class="col-md-4" id="ed_matatr_1_wrap" style="display:none;">
            <label class="small fw-bold text-muted" for="ed_matatr_1" id="ed_matatr_1_lbl">Matrícula do atrelado</label>
            <input type="text" name="matricula_atrelado_1" id="ed_matatr_1" maxlength="20" placeholder="Opcional"
                   class="form-control text-uppercase @error('matricula_atrelado_1') is-invalid @enderror"
                   value="{{ old('matricula_atrelado_1', $discharge->matricula_atrelado_1) }}">
            @error('matricula_atrelado_1')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4" id="ed_matatr_2_wrap" style="display:none;">
            <label class="small fw-bold text-muted" for="ed_matatr_2">Matrícula do 2.º atrelado</label>
            <input type="text" name="matricula_atrelado_2" id="ed_matatr_2" maxlength="20" placeholder="Opcional"
                   class="form-control text-uppercase @error('matricula_atrelado_2') is-invalid @enderror"
                   value="{{ old('matricula_atrelado_2', $discharge->matricula_atrelado_2) }}">
            @error('matricula_atrelado_2')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>

    {{-- Identificação --}}
    <h6 class="fw-bold text-warning border-bottom pb-2 mb-3"><i class="bi bi-card-list me-1"></i> Identificação</h6>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Data</label>
            <input type="date" name="data" class="form-control @error('data') is-invalid @enderror"
                   value="{{ old('data', $discharge->data->format('Y-m-d')) }}" required>
            @error('data')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Número de Guia</label>
            <input type="text" name="numero_guia" class="form-control @error('numero_guia') is-invalid @enderror"
                   value="{{ old('numero_guia', $discharge->numero_guia) }}" required>
            @error('numero_guia')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>

    {{-- Carga: uma linha por produto do plano --}}
    <h6 class="fw-bold text-warning border-bottom pb-2 mb-3"><i class="bi bi-box-seam me-1"></i> Carga — definida no plano da operação</h6>

    @foreach($items as $i => $it)
    @php
        $c      = $palette[$i % count($palette)];
        $kgUn   = $it->unidade === 'tonelada' ? 1000 : (float) $it->peso_unitario_kg;
        $saldo  = round((float) $it->quantidade - (float) ($it->registado ?? 0), 3); // sem contar este camião
        $isSaco = $it->unidade === 'saco';
        $valor  = old('items.'.$it->id, $actuais[$it->id] ?? 0);
    @endphp
    <div class="card border-0 mb-3 ed-item" data-kg="{{ $kgUn }}" data-saldo="{{ $saldo }}" data-saco="{{ $isSaco ? 1 : 0 }}"
         style="background:{{ $c['bg'] }};border-left:4px solid {{ $c['bd'] }} !important;border-radius:8px;">
        <div class="card-body py-3 px-4">
            <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                <div>
                    <span class="badge me-2" style="background:{{ $c['bd'] }};">{{ mb_strtoupper($it->nome) }}</span>
                    <span class="small text-muted">
                        @if($isSaco) {{ $fmt($kgUn) }} kg por saco @else a granel (toneladas) @endif
                    </span>
                </div>
                <div class="small text-muted">
                    Plano <b>{{ $fmt($it->quantidade) }}</b> ·
                    Outros camiões <b>{{ $fmt($it->registado ?? 0) }}</b> ·
                    <span class="fw-bold" style="color:{{ $c['tx'] }};">Saldo do plano {{ $fmt($saldo) }} {{ $it->unidade_label }}</span>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">{{ $isSaco ? 'Nº de sacos' : 'Toneladas' }}</label>
                    <div class="input-group">
                        @if($isSaco)
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="edSet(this, 24)">24</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="edSet(this, 36)">36</button>
                        @endif
                        <input type="number" name="items[{{ $it->id }}]" class="form-control text-center ed-qtd @error('items.'.$it->id) is-invalid @enderror"
                               value="{{ $valor }}" min="0" step="{{ $isSaco ? 1 : 0.001 }}" oninput="edCalc()">
                    </div>
                    <div class="ed-aviso small fw-bold mt-1" style="color:#6d28d9;display:none;"></div>
                </div>
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">Subtotal</label>
                    <div class="input-group">
                        <input type="text" class="form-control bg-white fw-bold ed-sub" style="color:{{ $c['tx'] }};" readonly>
                        <span class="input-group-text small">kg</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endforeach

    {{-- Totais --}}
    <div class="card border-0 mb-4" style="background:#f0fdf4;border-left:4px solid #198754 !important;border-radius:8px;">
        <div class="card-body py-3 px-4">
            <div class="row g-3 align-items-center">
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">Total de Sacos</label>
                    <input type="text" id="ed_total_sacos" class="form-control bg-white fw-bold text-success" readonly>
                </div>
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">Peso Estimado Total</label>
                    <div class="input-group">
                        <input type="text" id="ed_total_peso" class="form-control bg-white fw-bold fs-5 text-success" readonly>
                        <span class="input-group-text fw-bold">kg</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Balança: os mesmos dados do modal da balança (só depois de o camião ter sido pesado) --}}
    @php
        $temBalanca = in_array($discharge->status, ['weighing', 'confirmed', 'finished'], true)
            || $discharge->peso_bruto !== null || $discharge->tara !== null;
        $confirmadosAct = $discharge->items()->pluck('quantidade_confirmada', 'operation_item_id');
        $numVal = fn ($v, $dec = 2) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, $dec, '.', ''), '0'), '.');
    @endphp
    @if($temBalanca)
    <h6 class="fw-bold text-success border-bottom pb-2 mb-3"><i class="bi bi-speedometer2 me-1"></i> Balança</h6>
    <div class="row g-3 mb-3" id="edBalanca">
        <div class="col-md-4">
            <label class="small fw-bold text-muted" for="ed_bruto">Peso cheio / bruto (kg)</label>
            <input type="number" name="peso_bruto" id="ed_bruto" step="0.01" min="0"
                   class="form-control @error('peso_bruto') is-invalid @enderror"
                   value="{{ old('peso_bruto', $numVal($discharge->peso_bruto)) }}" oninput="edBalCalc()">
            @error('peso_bruto')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted" for="ed_tara">Peso vazio / tara (kg)</label>
            <input type="number" name="tara" id="ed_tara" step="0.01" min="0"
                   class="form-control @error('tara') is-invalid @enderror"
                   value="{{ old('tara', $numVal($discharge->tara)) }}" oninput="edBalCalc()">
            @error('tara')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted" for="ed_liquido">Peso líquido (kg)</label>
            <input type="text" id="ed_liquido" class="form-control bg-light fw-bold text-success" readonly placeholder="Aguarda os 2 pesos">
        </div>
        <div class="col-12">
            <div id="ed_bal_aviso" class="small fw-bold text-danger" style="display:none;"></div>
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted" for="ed_ticket">Ticket balança</label>
            <input type="text" name="ticket_balanca" id="ed_ticket" maxlength="50"
                   class="form-control @error('ticket_balanca') is-invalid @enderror"
                   value="{{ old('ticket_balanca', $discharge->ticket_balanca) }}" placeholder="N.º do talão">
            @error('ticket_balanca')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-8">
            <label class="small fw-bold text-muted">Quantidade confirmada por produto</label>
            <div class="row g-2">
                @foreach($items as $it)
                <div class="col-sm-6">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text text-truncate" style="max-width:60%;" title="{{ $it->nome }}">{{ $it->nome }}</span>
                        <input type="number" name="confirmados[{{ $it->id }}]" min="0"
                               step="{{ $it->unidade === 'saco' ? 1 : 0.001 }}"
                               class="form-control text-center @error('confirmados.'.$it->id) is-invalid @enderror"
                               value="{{ old('confirmados.'.$it->id, $numVal($confirmadosAct[$it->id] ?? null, 3)) }}"
                               placeholder="—">
                        <span class="input-group-text">{{ $it->unidade_label }}</span>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    {{-- Observações --}}
    <div class="mb-4">
        <label class="small fw-bold text-muted" for="ed_obs">Observações</label>
        <textarea name="observacoes" id="ed_obs" rows="2" maxlength="500"
                  class="form-control @error('observacoes') is-invalid @enderror"
                  placeholder="Ex: saco rasgado, diferença de peso...">{{ old('observacoes', $discharge->observacoes) }}</textarea>
        @error('observacoes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    {{-- Registado na central: para camiões sem os 4 tempos (só acrescenta uma nota cinza na lista) --}}
    @unless($discharge->lancado_central)
    <div class="mb-4">
        <input type="hidden" name="registado_central_enviado" value="1">
        <div class="form-check form-switch d-flex align-items-start gap-2 ps-0">
            <input class="form-check-input ms-0 mt-1" type="checkbox" role="switch" id="ed_reg_central" name="registado_central" value="1"
                   {{ old('registado_central', $discharge->registado_central) ? 'checked' : '' }}>
            <label class="form-check-label" for="ed_reg_central">
                <span class="small fw-bold text-muted d-block"><i class="bi bi-building me-1"></i>Registado na central</span>
                <span class="small text-muted">Para camiões sem os 4 tempos. Mostra uma nota cinza na lista, entre o peso e o estado.</span>
            </label>
        </div>
    </div>
    @endunless

    <div class="d-flex justify-content-end gap-2 mt-2">
        <button type="button" class="btn btn-light border px-4"
                onclick="bootstrap.Modal.getInstance(document.getElementById('modalPrincipal')).hide()">
            Cancelar
        </button>
        <button type="submit" class="btn btn-warning px-5 fw-bold" id="edSubmit">
            <i class="bi bi-check-circle me-1"></i>Guardar Alterações
        </button>
    </div>
</form>

@include('discharges._sugestao_matricula', ['p' => 'ed', 'operation' => $operation, 'excluir' => $discharge->id])
<script>
function edSet(btn, n) {
    btn.closest('.input-group').querySelector('.ed-qtd').value = n;
    edCalc();
}
function edCalc() {
    let sacos = 0, kg = 0, excede = false;
    document.querySelectorAll('#formEditar .ed-item').forEach(card => {
        const inp   = card.querySelector('.ed-qtd');
        const q     = parseFloat(inp.value) || 0;
        const kgUn  = parseFloat(card.dataset.kg) || 0;
        const saldo = parseFloat(card.dataset.saldo) || 0;
        const aviso = card.querySelector('.ed-aviso');

        card.querySelector('.ed-sub').value = (q * kgUn).toLocaleString('pt-MZ');
        kg += q * kgUn;
        if (card.dataset.saco === '1') sacos += q;

        if (q > saldo + 0.0005) {
            aviso.textContent = 'Acima do plano: +' + (q - Math.max(saldo, 0)).toLocaleString('pt-MZ') + ' a mais (carga a mais). O registo continua.';
            aviso.style.display = 'block';
        } else {
            aviso.style.display = 'none';
        }
    });
    document.getElementById('ed_total_sacos').value = sacos;
    edAtreladoAviso(kg);
    document.getElementById('ed_total_peso').value  = kg.toLocaleString('pt-MZ');
    window._edExcede = excede || kg <= 0;
    edBotao();
}
function edBalCalc() {
    const b = document.getElementById('ed_bruto');
    if (!b) return;
    const t   = document.getElementById('ed_tara');
    const liq = document.getElementById('ed_liquido');
    const av  = document.getElementById('ed_bal_aviso');
    const vb = b.value.trim(), vt = t.value.trim();
    let erro = '';
    if (vb === '' && vt === '') erro = 'Um camião já pesado precisa de pelo menos um peso (cheio ou vazio).';
    else if (vb !== '' && vt !== '' && parseFloat(vb) <= parseFloat(vt)) erro = 'O peso cheio tem de ser maior que o peso vazio.';
    liq.value = (vb !== '' && vt !== '' && !erro) ? (parseFloat(vb) - parseFloat(vt)).toLocaleString('pt-MZ') : '';
    av.textContent = erro;
    av.style.display = erro ? 'block' : 'none';
    window._edBalErro = !!erro;
    edBotao();
}
function edBotao() {
    document.getElementById('edSubmit').disabled = !!window._edExcede || !!window._edBalErro;
}
edCalc();
edBalCalc();

function edTranspChange() {
    const sel = document.getElementById('ed_transp_sel');
    if (!sel) return;
    const nova  = document.getElementById('ed_transp_nova');
    const aviso = document.getElementById('ed_transp_aviso');
    const val   = document.getElementById('ed_transp_val');
    const outra = sel.value === '__nova__';

    nova.style.display  = outra ? 'block' : 'none';
    aviso.style.display = outra ? 'block' : 'none';
    nova.required       = outra;
    val.value           = outra ? nova.value.trim() : sel.value;
}
function edTranspSync() {
    document.getElementById('ed_transp_val').value =
        document.getElementById('ed_transp_nova').value.trim();
}

function edMatAtrelados() {
    const sel  = document.querySelector('input[name=tipo_atrelado]:checked');
    const tipo = sel ? sel.value : '';
    document.getElementById('ed_matatr_1_wrap').style.display = tipo ? '' : 'none';
    document.getElementById('ed_matatr_2_wrap').style.display = tipo === 'link' ? '' : 'none';
    document.getElementById('ed_matatr_1_lbl').textContent = tipo === 'link' ? 'Matrícula do 1.º atrelado' : 'Matrícula do atrelado';
}
// Limite da operação (definido na central): normal até este peso estimado, link acima.
const ED_LIMITE_T = {{ $operation->limiteAtreladoT() }};
function edAtreladoAviso(kg) {
    edMatAtrelados();
    const sel = document.querySelector('input[name=tipo_atrelado]:checked');
    const av  = document.getElementById('ed_atr_aviso');
    if (!sel || kg <= 0) { av.style.display = 'none'; return; }

    const t      = kg / 1000;
    const lim    = ED_LIMITE_T;
    const fmt    = v => v.toLocaleString('pt-PT', { maximumFractionDigits: 2 });
    const normal = sel.value === 'normal';
    const incons = (normal && t > lim + 0.0005) || (!normal && t <= lim + 0.0005);
    av.style.display = incons ? 'block' : 'none';
    av.textContent = normal
        ? fmt(t) + ' t é mais do que um atrelado normal (até ' + fmt(lim) + ' t). Confirme o tipo.'
        : fmt(t) + ' t não passa de ' + fmt(lim) + ' t. É mesmo um atrelado link?';
}
edTranspChange();
</script>