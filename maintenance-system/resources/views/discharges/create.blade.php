{{--
    View parcial — carregada via fetch no modalPrincipal do index
    NÃO usa x-app-layout
    Recebe: $operation, $items (produtos do plano com ->registado e ->saldo)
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

<form action="{{ route('discharges.store') }}" method="POST" id="formCriar">
    @csrf
    <input type="hidden" name="operation_id" value="{{ $operation->id }}">

    <div class="alert py-2 mb-3 border-0" style="border-radius:8px;background:#e8f4fd;color:#1a56db;font-size:.78rem;">
        <i class="bi bi-ship me-1"></i>Operação <strong>{{ $operation->navio }}</strong>
        · {{ $operation->empresa }}
        @if($operation->bl) · BL {{ $operation->bl }} @endif
    </div>

    <div class="d-flex gap-2 align-items-start py-2 px-3 mb-3" style="border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;font-size:.76rem;color:#475569;">
        <i class="bi bi-building-check" style="color:#1a56db;font-size:1rem;line-height:1;"></i>
        <div><b style="color:#0f172a;">Lançado directamente da Central.</b> Não passa pela saída do porto e leva essa nota. Sem pesos ou com os dois pesos fica logo concluído; só com o peso cheio fica «A pesar» até pesar o vazio. As horas ficam registadas e os telemóveis são avisados. A assinatura e os pesos são opcionais.</div>
    </div>

    {{-- Transporte --}}
    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-truck me-1"></i> Transporte</h6>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Matrícula</label>
            <input type="text" name="matricula" id="cr_matricula" autofocus class="form-control @error('matricula') is-invalid @enderror"
                   value="{{ old('matricula') }}" placeholder="Ex: MZB-1234-A" required>
            @error('matricula')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Motorista</label>
            <input type="text" name="motorista" id="cr_motorista" class="form-control @error('motorista') is-invalid @enderror"
                   value="{{ old('motorista') }}" placeholder="Nome completo" required>
            @error('motorista')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            @php
                $lista_cr  = collect($operation->transportadoras ?? []);
                $valTp_cr  = trim((string) old('transportadora', ''));
                $naLista_cr = $valTp_cr !== '' && $lista_cr->contains(fn ($t) => mb_strtolower($t['nome']) === mb_strtolower($valTp_cr));
            @endphp
            <label class="small fw-bold text-muted">Transportadora</label>

            @if($lista_cr->isNotEmpty())
                {{-- Lista da operação + opção "Outra" --}}
                <select id="cr_transp_sel" class="form-select @error('transportadora') is-invalid @enderror"
                        onchange="crTranspChange()" required>
                    <option value="">Seleccione…</option>
                    @foreach($lista_cr as $t)
                        <option value="{{ $t['nome'] }}"
                                @selected($naLista_cr && mb_strtolower($valTp_cr) === mb_strtolower($t['nome']))>
                            {{ !empty($t['extra']) ? '(fora da lista) ' : '' }}{{ $t['nome'] }}
                        </option>
                    @endforeach
                    <option value="__nova__" @selected($valTp_cr !== '' && ! $naLista_cr)>Outra (não está na lista)…</option>
                </select>

                <input type="text" id="cr_transp_nova" class="form-control mt-2"
                       style="display:none;border:2px solid #fd7e14;background:#fff4e6;"
                       placeholder="Nome da transportadora" maxlength="100"
                       value="{{ $valTp_cr !== '' && ! $naLista_cr ? $valTp_cr : '' }}"
                       oninput="crTranspSync()">

                <div id="cr_transp_aviso" class="mt-1"
                     style="display:none;background:#fd7e14;color:#fff;border-radius:6px;padding:4px 8px;font-size:.72rem;font-weight:600;">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>Fora da lista desta operação. Será acrescentada e ficará a laranja.
                </div>

                <input type="hidden" name="transportadora" id="cr_transp_val" value="{{ $valTp_cr }}">
            @else
                {{-- Operação sem lista: campo livre --}}
                <input type="text" name="transportadora" class="form-control @error('transportadora') is-invalid @enderror"
                       value="{{ $valTp_cr }}" placeholder="Nome da empresa" required>
            @endif
            @error('transportadora')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>

        {{-- Tipo de atrelado (definido no porto) --}}
        <div class="col-md-4">
            @php $atr_cr = old('tipo_atrelado', null); @endphp
            <label class="small fw-bold text-muted">Tipo de atrelado</label>
            <div class="btn-group w-100" role="group">
                <input type="radio" class="btn-check" name="tipo_atrelado" id="cr_atr_normal" value="normal"
                       autocomplete="off" required onchange="crCalc()" {{ $atr_cr === 'normal' ? 'checked' : '' }}>
                <label class="btn btn-outline-primary" for="cr_atr_normal">Normal <small>(até {{ $operation->limiteAtreladoTexto() }})</small></label>

                <input type="radio" class="btn-check" name="tipo_atrelado" id="cr_atr_link" value="link"
                       autocomplete="off" onchange="crCalc()" {{ $atr_cr === 'link' ? 'checked' : '' }}>
                <label class="btn btn-outline-danger" for="cr_atr_link">Link <small>(mais de {{ $operation->limiteAtreladoTexto() }})</small></label>
            </div>
            @error('tipo_atrelado')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            <div id="cr_atr_aviso" class="mt-1"
                 style="display:none;background:#fd7e14;color:#fff;border-radius:6px;padding:4px 8px;font-size:.72rem;font-weight:600;"></div>
        </div>

        {{-- Matrículas dos atrelados (o link tem dois) --}}
        <div class="col-md-4" id="cr_matatr_1_wrap" style="display:none;">
            <label class="small fw-bold text-muted" for="cr_matatr_1" id="cr_matatr_1_lbl">Matrícula do atrelado</label>
            <input type="text" name="matricula_atrelado_1" id="cr_matatr_1" maxlength="20" placeholder="Opcional"
                   class="form-control text-uppercase @error('matricula_atrelado_1') is-invalid @enderror"
                   value="{{ old('matricula_atrelado_1') }}">
            @error('matricula_atrelado_1')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4" id="cr_matatr_2_wrap" style="display:none;">
            <label class="small fw-bold text-muted" for="cr_matatr_2">Matrícula do 2.º atrelado</label>
            <input type="text" name="matricula_atrelado_2" id="cr_matatr_2" maxlength="20" placeholder="Opcional"
                   class="form-control text-uppercase @error('matricula_atrelado_2') is-invalid @enderror"
                   value="{{ old('matricula_atrelado_2') }}">
            @error('matricula_atrelado_2')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>

    {{-- Identificação --}}
    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-card-list me-1"></i> Identificação</h6>
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Data</label>
            <input type="date" name="data" class="form-control @error('data') is-invalid @enderror"
                   value="{{ old('data', date('Y-m-d')) }}" required>
            @error('data')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="small fw-bold text-muted">Número de Guia</label>
            <input type="text" name="numero_guia" class="form-control @error('numero_guia') is-invalid @enderror"
                   value="{{ old('numero_guia') }}" placeholder="Ex: GU-2026-001" required>
            @error('numero_guia')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>

    {{-- Carga: uma linha por produto do plano --}}
    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-box-seam me-1"></i> Carga — definida no plano da operação</h6>

    @foreach($items as $i => $it)
    @php
        $c      = $palette[$i % count($palette)];
        $kgUn   = $it->unidade === 'tonelada' ? 1000 : (float) $it->peso_unitario_kg;
        $saldo  = round((float) $it->quantidade - (float) ($it->registado ?? 0), 3);
        $isSaco = $it->unidade === 'saco';
    @endphp
    <div class="card border-0 mb-3 cr-item" data-kg="{{ $kgUn }}" data-saldo="{{ $saldo }}" data-saco="{{ $isSaco ? 1 : 0 }}"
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
                    No porto <b>{{ $fmt($it->registado ?? 0) }}</b> ·
                    <span class="fw-bold" style="color:{{ $saldo > 0 ? $c['tx'] : '#dc3545' }};">Saldo {{ $fmt($saldo) }} {{ $it->unidade_label }}</span>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">{{ $isSaco ? 'Nº de sacos' : 'Toneladas' }}</label>
                    <div class="input-group">
                        @if($isSaco)
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="crSet(this, 24)">24</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="crSet(this, 36)">36</button>
                        @endif
                        <input type="number" name="items[{{ $it->id }}]" class="form-control text-center cr-qtd @error('items.'.$it->id) is-invalid @enderror"
                               value="{{ old('items.'.$it->id, 0) }}" min="0" step="{{ $isSaco ? 1 : 0.001 }}"
                               oninput="crCalc()">
                    </div>
                    <div class="cr-aviso small fw-bold mt-1" style="color:#6d28d9;display:none;"></div>
                </div>
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">Subtotal</label>
                    <div class="input-group">
                        <input type="text" class="form-control bg-white fw-bold cr-sub" style="color:{{ $c['tx'] }};" readonly placeholder="0">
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
                    <input type="text" id="cr_total_sacos" class="form-control bg-white fw-bold text-success" readonly placeholder="0">
                </div>
                <div class="col-md-6">
                    <label class="small fw-bold text-muted">Peso Estimado Total</label>
                    <div class="input-group">
                        <input type="text" id="cr_total_peso" class="form-control bg-white fw-bold fs-5 text-success" readonly placeholder="0">
                        <span class="input-group-text fw-bold">kg</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Pesagem (opcional) --}}
    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-speedometer2 me-1"></i> Pesagem <span class="text-muted fw-normal small">(opcional)</span></h6>
    <div class="row g-3 mb-4">
        <div class="col-6">
            <label class="small fw-bold text-muted">Peso cheio</label>
            <div class="input-group">
                <input type="number" name="peso_bruto" step="0.01" min="0" inputmode="decimal" class="form-control @error('peso_bruto') is-invalid @enderror" value="{{ old('peso_bruto') }}">
                <span class="input-group-text">kg</span>
            </div>
        </div>
        <div class="col-6">
            <label class="small fw-bold text-muted">Peso vazio</label>
            <div class="input-group">
                <input type="number" name="tara" step="0.01" min="0" inputmode="decimal" class="form-control @error('tara') is-invalid @enderror" value="{{ old('tara') }}">
                <span class="input-group-text">kg</span>
            </div>
        </div>
        <div class="col-12 col-md-5">
            <label class="small fw-bold text-muted">Ticket balança</label>
            <input type="text" name="ticket_balanca" maxlength="50" class="form-control @error('ticket_balanca') is-invalid @enderror" value="{{ old('ticket_balanca') }}" placeholder="N.º do talão">
        </div>
        <div class="col-12 col-md-7">
            <label class="small fw-bold text-muted">Observações</label>
            <input type="text" name="observacoes" maxlength="500" class="form-control" value="{{ old('observacoes') }}" placeholder="Ex.: dados do talão da balança">
        </div>
    </div>

    {{-- Assinatura do motorista (caneta do tablet / dedo / rato) --}}
    <h6 class="fw-bold text-primary border-bottom pb-2 mb-3"><i class="bi bi-pen me-1"></i> Assinatura do motorista <span class="text-muted fw-normal small">(opcional)</span></h6>
    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="small text-muted">Assina: <b id="sig_nome">o motorista</b></span>
            <button type="button" id="sig_limpar" class="btn btn-outline-secondary btn-sm py-0 px-3">
                <i class="bi bi-eraser me-1"></i>Limpar
            </button>
        </div>
        <div style="position:relative;">
            <canvas id="sig_canvas"
                    style="display:block;width:100%;height:190px;touch-action:none;cursor:crosshair;background:#fff;
                           border:2px dashed #94a3b8;border-radius:10px;"></canvas>
            <div id="sig_dica" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;
                                      pointer-events:none;color:#cbd5e1;font-size:1.1rem;letter-spacing:1px;">
                <i class="bi bi-pen me-1"></i>Assine aqui
            </div>
            <div style="position:absolute;left:24px;right:24px;bottom:42px;border-bottom:1px solid #e2e8f0;pointer-events:none;"></div>
        </div>
        <input type="hidden" name="assinatura" id="sig_data">
        <div id="sig_aviso" class="mt-1"
             style="display:none;background:#dc3545;color:#fff;border-radius:6px;padding:4px 10px;font-size:.78rem;font-weight:600;">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>A assinatura do motorista é obrigatória.
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-2">
        <button type="button" class="btn btn-light border px-4"
                onclick="bootstrap.Modal.getInstance(document.getElementById('modalPrincipal')).hide()">
            Cancelar
        </button>
        <button type="submit" class="btn btn-primary px-5 fw-bold" id="crSubmit">
            <i class="bi bi-check-circle me-1"></i>Lançar camião
        </button>
    </div>
</form>

@include('discharges._sugestao_matricula', ['p' => 'cr', 'operation' => $operation])
<script>
function crSet(btn, n) {
    btn.closest('.input-group').querySelector('.cr-qtd').value = n;
    crCalc();
}
function crCalc() {
    let sacos = 0, kg = 0, excede = false;
    document.querySelectorAll('#formCriar .cr-item').forEach(card => {
        const inp   = card.querySelector('.cr-qtd');
        const q     = parseFloat(inp.value) || 0;
        const kgUn  = parseFloat(card.dataset.kg) || 0;
        const saldo = parseFloat(card.dataset.saldo) || 0;
        const aviso = card.querySelector('.cr-aviso');

        card.querySelector('.cr-sub').value = (q * kgUn).toLocaleString('pt-MZ');
        kg += q * kgUn;
        if (card.dataset.saco === '1') sacos += q;

        if (q > saldo + 0.0005) {
            aviso.textContent = 'Acima do plano: +' + (q - Math.max(saldo, 0)).toLocaleString('pt-MZ') + ' a mais (carga a mais). O registo continua.';
            aviso.style.display = 'block';
        } else {
            aviso.style.display = 'none';
        }
    });
    document.getElementById('cr_total_sacos').value = sacos;
    crAtreladoAviso(kg);
    document.getElementById('cr_total_peso').value  = kg.toLocaleString('pt-MZ');
    document.getElementById('crSubmit').disabled = excede || kg <= 0;
}
crCalc();

function crTranspChange() {
    const sel = document.getElementById('cr_transp_sel');
    if (!sel) return;
    const nova  = document.getElementById('cr_transp_nova');
    const aviso = document.getElementById('cr_transp_aviso');
    const val   = document.getElementById('cr_transp_val');
    const outra = sel.value === '__nova__';

    nova.style.display  = outra ? 'block' : 'none';
    aviso.style.display = outra ? 'block' : 'none';
    nova.required       = outra;
    val.value           = outra ? nova.value.trim() : sel.value;
}
function crTranspSync() {
    document.getElementById('cr_transp_val').value =
        document.getElementById('cr_transp_nova').value.trim();
}

function crMatAtrelados() {
    const sel  = document.querySelector('input[name=tipo_atrelado]:checked');
    const tipo = sel ? sel.value : '';
    document.getElementById('cr_matatr_1_wrap').style.display = tipo ? '' : 'none';
    document.getElementById('cr_matatr_2_wrap').style.display = tipo === 'link' ? '' : 'none';
    document.getElementById('cr_matatr_1_lbl').textContent = tipo === 'link' ? 'Matrícula do 1.º atrelado' : 'Matrícula do atrelado';
}
// Limite da operação (definido na central): normal até este peso estimado, link acima.
const CR_LIMITE_T = {{ $operation->limiteAtreladoT() }};
function crAtreladoAviso(kg) {
    crMatAtrelados();
    const sel = document.querySelector('input[name=tipo_atrelado]:checked');
    const av  = document.getElementById('cr_atr_aviso');
    if (!sel || kg <= 0) { av.style.display = 'none'; return; }

    const t      = kg / 1000;
    const lim    = CR_LIMITE_T;
    const fmt    = v => v.toLocaleString('pt-PT', { maximumFractionDigits: 2 });
    const normal = sel.value === 'normal';
    const incons = (normal && t > lim + 0.0005) || (!normal && t <= lim + 0.0005);
    av.style.display = incons ? 'block' : 'none';
    av.textContent = normal
        ? fmt(t) + ' t é mais do que um atrelado normal (até ' + fmt(lim) + ' t). Confirme o tipo.'
        : fmt(t) + ' t não passa de ' + fmt(lim) + ' t. É mesmo um atrelado link?';
}
crTranspChange();
</script>

<script>
(function () {
    const cv    = document.getElementById('sig_canvas');
    if (!cv) return;
    const ctx   = cv.getContext('2d');
    const dica  = document.getElementById('sig_dica');
    const data  = document.getElementById('sig_data');
    const aviso = document.getElementById('sig_aviso');
    const form  = cv.closest('form');

    let ink = false, drawing = false, last = null, mid = null, penSeen = false;

    // Ajusta a resolução ao ecrã (nítido em tablets) — só depois de o modal estar visível
    function preparar() {
        const r = cv.getBoundingClientRect();
        if (!r.width) { requestAnimationFrame(preparar); return; }
        const ratio = window.devicePixelRatio || 1;
        cv.width  = Math.round(r.width  * ratio);
        cv.height = Math.round(r.height * ratio);
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        ctx.lineCap = 'round'; ctx.lineJoin = 'round';
        ctx.strokeStyle = '#0f172a'; ctx.fillStyle = '#0f172a';
    }
    preparar();

    // O nome do motorista aparece por cima do campo
    const inpMot = form.querySelector('[name=motorista]');
    const nome   = document.getElementById('sig_nome');
    const mostraNome = () => { nome.textContent = (inpMot && inpMot.value.trim()) || 'o motorista'; };
    if (inpMot) inpMot.addEventListener('input', mostraNome);
    mostraNome();

    function pos(e) {
        const r = cv.getBoundingClientRect();
        const p = e.pressure && e.pressure !== 0.5 ? e.pressure : 0.5;   // rato = 0.5; caneta = pressão real
        return { x: e.clientX - r.left, y: e.clientY - r.top, p };
    }
    function guardar() { data.value = ink ? cv.toDataURL('image/png') : ''; }

    cv.addEventListener('pointerdown', e => {
        if (e.pointerType === 'pen') penSeen = true;
        if (e.pointerType === 'touch' && penSeen) return;          // ignora a palma da mão quando se usa caneta
        e.preventDefault();
        cv.setPointerCapture(e.pointerId);
        drawing = true;
        last = mid = pos(e);
        ctx.beginPath(); ctx.arc(last.x, last.y, 1.3, 0, Math.PI * 2); ctx.fill();
        ink = true; dica.style.display = 'none'; aviso.style.display = 'none';
    });

    cv.addEventListener('pointermove', e => {
        if (!drawing) return;
        if (e.pointerType === 'touch' && penSeen) return;
        e.preventDefault();
        const p = pos(e);
        const m = { x: (last.x + p.x) / 2, y: (last.y + p.y) / 2 };   // curva suave entre pontos
        ctx.lineWidth = 1.4 + p.p * 2.8;
        ctx.beginPath();
        ctx.moveTo(mid.x, mid.y);
        ctx.quadraticCurveTo(last.x, last.y, m.x, m.y);
        ctx.stroke();
        last = p; mid = m;
    });

    function fim() { if (!drawing) return; drawing = false; guardar(); }
    cv.addEventListener('pointerup', fim);
    cv.addEventListener('pointercancel', fim);

    document.getElementById('sig_limpar').addEventListener('click', () => {
        ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, cv.width, cv.height);
        ctx.restore();
        ink = false; data.value = ''; dica.style.display = 'flex';
    });

    // Assinatura opcional na Central: só segue se o motorista assinou.
    form.addEventListener('submit', () => { guardar(); if (!ink) data.value = ''; });
})();
</script>