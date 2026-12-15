{{-- Modal criar/editar operação + plano. Incluir com @include('operations._modal') --}}
@php
    // Nomes já usados em camiões anteriores, para sugerir ao escrever
    $transpSugestoes = \App\Models\Discharge::query()
        ->whereNotNull('transportadora')
        ->distinct()->orderBy('transportadora')->limit(200)
        ->pluck('transportadora');
@endphp
<div class="modal fade op-modal" id="modalOperacao" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header op-head border-0">
                <div class="d-flex align-items-center gap-3">
                    <div class="op-head-ico"><i class="fa-solid fa-ship"></i></div>
                    <div>
                        <h5 class="modal-title mb-0" id="opTitulo">Nova Operação</h5>
                        <div class="op-head-sub">Planeie a descarga do navio: dados, produtos, locais e transportadoras.</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <form id="formOperacao" method="POST" action="{{ route('operations.store') }}">
                @csrf
                <input type="hidden" name="_method" id="opMethod" value="PUT" disabled>

                <div class="modal-body op-body">

                    {{-- 1. Identificação --}}
                    <section class="op-sec">
                        <header class="op-sec-head">
                            <span class="op-num">1</span>
                            <div><h6>Identificação</h6><p>O navio, a empresa e os documentos.</p></div>
                        </header>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label op-lbl" for="op_navio">Navio <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fa-solid fa-ship"></i></span>
                                    <input type="text" name="navio" id="op_navio" class="form-control" placeholder="Ex.: MSC LUNA" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label op-lbl" for="op_empresa">Empresa <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-building"></i></span>
                                    <input type="text" name="empresa" id="op_empresa" class="form-control" placeholder="Ex.: Cimpor" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label op-lbl" for="op_bl">BL</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-file-earmark-text"></i></span>
                                    <input type="text" name="bl" id="op_bl" class="form-control" placeholder="Nº do BL">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label op-lbl" for="op_factura">Factura</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-receipt"></i></span>
                                    <input type="text" name="factura" id="op_factura" class="form-control" placeholder="Nº da factura">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label op-lbl" for="op_data_chegada">Data de chegada</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-calendar-event"></i></span>
                                    <input type="date" name="data_chegada" id="op_data_chegada" class="form-control">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label op-lbl" for="op_limite_atrelado_t">Atrelado normal até</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-truck"></i></span>
                                    <input type="number" name="limite_atrelado_t" id="op_limite_atrelado_t" class="form-control"
                                           min="1" max="100" step="0.1" inputmode="decimal" placeholder="{{ \App\Models\DischargeOperation::LIMITE_ATRELADO_T_PADRAO }}">
                                    <span class="input-group-text">t</span>
                                </div>
                                <div class="form-text">Peso estimado (sacos × kg do plano). Acima disto é <b>link</b>; aparece no tablet e nos relatórios.</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label op-lbl" for="op_observacoes">Observações</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-chat-left-text"></i></span>
                                    <input type="text" name="observacoes" id="op_observacoes" class="form-control" placeholder="Notas para a equipa (opcional)">
                                </div>
                            </div>
                        </div>
                    </section>

                    {{-- 2. Plano --}}
                    <section class="op-sec">
                        <header class="op-sec-head">
                            <span class="op-num">2</span>
                            <div class="flex-grow-1"><h6>Plano da descarga <span class="text-danger">*</span></h6>
                                <p>Cada produto ou tipo de saco, o peso por saco e a quantidade esperada.</p></div>
                            <div class="op-total">
                                <span>Peso esperado</span>
                                <b id="planTotal">0 t</b>
                            </div>
                        </header>

                        <div id="planLockMsg" class="alert alert-warning d-flex align-items-center gap-2 py-2" style="display:none !important;"></div>

                        <div class="item-head">
                            <span>Produto / tipo</span><span>Unidade</span><span>Peso por saco (kg)</span><span>Quantidade</span><span></span>
                        </div>
                        <div id="itemRows" class="d-flex flex-column gap-2"></div>

                        <button type="button" id="btnAddItem" class="btn op-add mt-2" onclick="addItemRow()">
                            <i class="bi bi-plus-circle me-1"></i>Adicionar produto
                        </button>

                        <div id="motivoWrap" class="mt-3" style="display:none;">
                            <label class="form-label op-lbl" for="op_motivo">Motivo da alteração ao plano <span class="text-danger">*</span></label>
                            <input type="text" name="motivo_alteracao" id="op_motivo" class="form-control"
                                   maxlength="255" placeholder="Ex.: correcção da quantidade segundo a factura final">
                        </div>
                    </section>

                    {{-- 3. Locais --}}
                    <section class="op-sec op-sec-locais">
                        <header class="op-sec-head">
                            <span class="op-num">3</span>
                            <div><h6>Locais de descarga</h6><p>Armazém ou yard para onde vão os camiões.</p></div>
                        </header>
                        <div class="row">@include('operations._locais')</div>
                    </section>

                    {{-- 4. Transportadoras --}}
                    <section class="op-sec">
                        <header class="op-sec-head">
                            <span class="op-num">4</span>
                            <div><h6>Transportadoras</h6><p>Aparecem na lista ao lançar um camião.</p></div>
                        </header>
                        <div class="chips-box" onclick="document.getElementById('transpInput').focus()">
                            <i class="bi bi-truck text-muted ms-1"></i>
                            <span id="transpChips" style="display:contents;"></span>
                            <input type="text" id="transpInput" class="chip-input" list="transpSugestoes"
                                   maxlength="100" autocomplete="off"
                                   placeholder="Escreva o nome e carregue Enter…">
                        </div>
                        <div id="transpHidden"></div>
                        <datalist id="transpSugestoes">
                            @foreach($transpSugestoes as $nomeT)
                                <option value="{{ $nomeT }}"></option>
                            @endforeach
                        </datalist>
                        <div class="op-ajuda">
                            Uma transportadora que não esteja aqui pode ser acrescentada na hora e fica a
                            <b style="color:#fd7e14;">laranja</b>.
                        </div>
                    </section>

                    {{-- 5. Lista de camiões = DO --}}
                    <section class="op-sec op-sec-carta">
                        <header class="op-sec-head">
                            <span class="op-num">5</span>
                            <div><h6>Lista de camiões = DO</h6><p>O Excel com os camiões de cada DO, para o tablet.</p></div>
                        </header>
                        @include('operations.partials.carta-nova')
                    </section>

                    {{-- 6. Metadata --}}
                    <section class="op-sec mb-0">
                        <header class="op-sec-head">
                            <span class="op-num">6</span>
                            <div class="flex-grow-1"><h6>Dados adicionais</h6><p>Ex.: Agente = Maersk · Porto de origem = Odessa · Nº contrato = 123/2026</p></div>
                        </header>
                        <div id="metaRows" class="d-flex flex-column gap-2"></div>
                        <button type="button" class="btn op-add mt-2" onclick="addMetaRow()">
                            <i class="bi bi-plus-circle me-1"></i>Adicionar campo
                        </button>
                    </section>
                </div>

                <div class="modal-footer op-foot">
                    <span class="op-foot-nota d-none d-md-inline"><i class="bi bi-bell me-1"></i>Ao guardar, todos com notificações activas são avisados.</span>
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i>Guardar operação
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .op-modal .modal-content{border-radius:18px;overflow:hidden}
    .op-head{background:#fff;color:#0f172a;padding:18px 24px;border-bottom:1px solid #e6e9f0 !important}
    .op-head .modal-title{font-size:1.15rem;font-weight:700;letter-spacing:-.2px}
    .op-head-sub{font-size:.8rem;color:#64748b;margin-top:2px}
    .op-head-ico{width:46px;height:46px;border-radius:13px;background:#f1f5f9;color:#334155;display:flex;
                 align-items:center;justify-content:center;font-size:1.25rem;border:1px solid #e2e8f0}
    /* O <form> fica entre o cartão e o corpo: só o corpo rola, cabeçalho e botões ficam fixos */
    .op-modal #formOperacao{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}
    .op-body{background:#f4f6fb;padding:20px 24px;overflow-y:auto;min-height:0}

    .op-sec{background:#fff;border:1px solid #e6e9f0;border-radius:14px;padding:18px 20px;margin-bottom:16px;
            box-shadow:0 1px 2px rgba(15,23,42,.04)}
    .op-sec-head{display:flex;align-items:flex-start;gap:12px;margin-bottom:14px}
    .op-sec-head h6{margin:0;font-size:.95rem;font-weight:700;color:#0f172a}
    .op-sec-head p{margin:2px 0 0;font-size:.78rem;color:#64748b}
    .op-num{flex:0 0 28px;height:28px;border-radius:50%;background:#f1f5f9;color:#334155;font-weight:700;font-size:.82rem;
            display:flex;align-items:center;justify-content:center}
    .op-lbl{font-size:.78rem;font-weight:600;color:#334155;margin-bottom:5px}
    .op-modal .input-group-text{background:#f8fafc;color:#64748b;border-color:#dfe3ea}
    .op-modal .form-control,.op-modal .form-select{border-color:#dfe3ea}
    .op-modal .form-control:focus,.op-modal .form-select:focus{border-color:#93b4f5;box-shadow:0 0 0 .2rem rgba(26,86,219,.12)}
    .op-ajuda{font-size:.76rem;color:#64748b;margin-top:6px}

    .op-total{text-align:right;background:#f8fafc;color:#0f172a;border:1px solid #e2e8f0;border-radius:12px;padding:8px 16px;min-width:150px}
    .op-total span{display:block;font-size:.68rem;text-transform:uppercase;letter-spacing:.6px;color:#64748b}
    .op-total b{font-size:1.25rem;line-height:1.2}

    .op-add{border:1.5px dashed #cbd5e1;color:#334155;background:#fff;border-radius:10px;font-size:.84rem;font-weight:600;padding:8px 14px}
    .op-add:hover{background:#f8fafc;border-color:#94a3b8;color:#0f172a}

    .item-head,.item-row{display:grid;grid-template-columns:2fr 1fr 1.2fr 1.2fr 40px;gap:10px;align-items:center}
    .item-head{font-size:.68rem;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:#94a3b8;margin-bottom:2px;padding:0 2px}
    .item-row{background:#f8fafc;border:1px solid #edf0f5;border-radius:11px;padding:8px}
    .item-row .it-rm{width:40px;height:38px;border-radius:9px}

    /* Partes incluídas (locais e carta nova) com o mesmo aspecto */
    .op-sec-locais .plan-box{background:transparent;border:0;padding:0}
    .op-sec-locais .plan-box > .d-flex:first-child > div:first-child{display:none}
    .op-sec-carta #cartaNovaBox{border:0 !important;padding:0 !important}
    .op-sec-carta #cartaNovaBox > div:first-child{display:none}

    .op-foot{background:#fff;border-top:1px solid #e6e9f0;padding:14px 24px;gap:8px}
    .op-foot-nota{font-size:.76rem;color:#64748b;margin-right:auto}
    .op-foot .btn{border-radius:10px;height:42px}

    /* Stickers de transportadoras */
    .chips-box{display:flex;flex-wrap:wrap;gap:6px;align-items:center;min-height:46px;cursor:text;
               border:1px solid #dfe3ea;border-radius:10px;padding:7px 10px;background:#fff}
    .chips-box:focus-within{border-color:#93b4f5;box-shadow:0 0 0 .2rem rgba(26,86,219,.12)}
    .chip-input{flex:1;min-width:180px;border:none;outline:none;font-size:.88rem;padding:2px 4px;background:transparent}
    .tp-sticker{display:inline-flex;align-items:center;gap:6px;border-radius:20px;padding:4px 6px 4px 12px;
                font-size:.78rem;font-weight:600;background:#eef2ff;color:#3b4cca;border:1px solid #d5dcff}
    .tp-sticker.extra{background:#fd7e14;color:#fff;border-color:#fd7e14;box-shadow:0 0 0 3px rgba(253,126,20,.22)}
    .tp-sticker button{border:none;background:rgba(0,0,0,.08);color:inherit;width:18px;height:18px;border-radius:50%;
                       font-size:.6rem;line-height:18px;padding:0;cursor:pointer;display:inline-flex;
                       align-items:center;justify-content:center}
    .tp-sticker button:hover{background:rgba(0,0,0,.2)}
    @media (max-width:768px){
        .op-body{padding:14px}
        .op-sec{padding:14px}
        .item-head{display:none}
        .item-row{grid-template-columns:1fr 1fr;}
        .op-sec-head{flex-wrap:wrap}
        .op-total{width:100%;text-align:left}
    }
</style>

<script>
    const OP_STORE_URL  = @json(route('operations.store'));
    const OP_UPDATE_URL = @json(url('operations')) + '/';
    const OP_IS_SUPER   = @json(auth()->user()->temPoderesTotais());
    let itemIdx = 0;

    /* ── Metadata ── */
    function addMetaRow(k = '', v = '') {
        const row = document.createElement('div');
        row.className = 'd-flex gap-2';
        row.innerHTML = `
            <input type="text" name="metadata_keys[]" class="form-control" placeholder="Campo" style="max-width:40%;">
            <input type="text" name="metadata_values[]" class="form-control" placeholder="Valor">
            <button type="button" class="btn btn-outline-danger" style="border-radius:9px;width:42px;" onclick="this.parentNode.remove()" title="Remover">
                <i class="bi bi-x-lg"></i>
            </button>`;
        row.querySelector('[name="metadata_keys[]"]').value = k;
        row.querySelector('[name="metadata_values[]"]').value = v;
        document.getElementById('metaRows').appendChild(row);
    }

    /* ── Transportadoras (stickers) ── */
    let transp = [];   // [{nome, extra}]

    function renderTransp() {
        const box = document.getElementById('transpChips');
        const hid = document.getElementById('transpHidden');
        box.innerHTML = '';
        hid.innerHTML = '';

        transp.forEach((t, i) => {
            const chip = document.createElement('span');
            chip.className = 'tp-sticker' + (t.extra ? ' extra' : '');
            if (t.extra) chip.title = 'Fora da lista prevista. Clique no visto para aprovar.';

            if (t.extra) {
                const w = document.createElement('i');
                w.className = 'bi bi-exclamation-triangle-fill';
                chip.appendChild(w);
            }
            const nome = document.createElement('span');
            nome.textContent = t.nome;
            chip.appendChild(nome);

            if (t.extra) {
                const ok = document.createElement('button');
                ok.type = 'button'; ok.title = 'Aprovar (passa a transportadora prevista)';
                ok.innerHTML = '<i class="bi bi-check-lg"></i>';
                ok.onclick = e => { e.stopPropagation(); transp[i].extra = false; renderTransp(); };
                chip.appendChild(ok);
            }
            const rm = document.createElement('button');
            rm.type = 'button'; rm.title = 'Remover';
            rm.innerHTML = '<i class="bi bi-x-lg"></i>';
            rm.onclick = e => { e.stopPropagation(); transp.splice(i, 1); renderTransp(); };
            chip.appendChild(rm);

            box.appendChild(chip);

            const a = document.createElement('input');
            a.type = 'hidden'; a.name = 'transportadoras[]'; a.value = t.nome;
            hid.appendChild(a);
            if (t.extra) {
                const b = document.createElement('input');
                b.type = 'hidden'; b.name = 'transportadoras_extra[]'; b.value = t.nome;
                hid.appendChild(b);
            }
        });
    }

    function addTransp(txt) {
        const nome = (txt || '').replace(/\s+/g, ' ').trim();
        if (!nome) return;
        if (transp.some(t => t.nome.toLowerCase() === nome.toLowerCase())) return;
        transp.push({ nome, extra: false });
        renderTransp();
    }

    function flushTranspInput() {
        const inp = document.getElementById('transpInput');
        inp.value.split(',').forEach(addTransp);
        inp.value = '';
    }

    document.addEventListener('DOMContentLoaded', () => {
        const inp = document.getElementById('transpInput');
        if (!inp) return;

        inp.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ',') {
                e.preventDefault();
                flushTranspInput();
            } else if (e.key === 'Backspace' && inp.value === '' && transp.length) {
                transp.pop();
                renderTransp();
            }
        });
        inp.addEventListener('change', flushTranspInput);   // escolha na lista de sugestões
        inp.addEventListener('blur', flushTranspInput);
        document.getElementById('formOperacao').addEventListener('submit', flushTranspInput);
    });

    /* ── Plano: linhas de produtos ── */
    function addItemRow(it = {}) {
        const i = itemIdx++;
        const row = document.createElement('div');
        row.className = 'item-row';
        row.innerHTML = `
            <input type="hidden" name="items[${i}][id]">
            <input type="text" name="items[${i}][nome]" class="form-control" placeholder="Ex.: Alta, Baixa, Outro" maxlength="100" required>
            <select name="items[${i}][unidade]" class="form-select" onchange="syncUnidade(this.closest('.item-row'))">
                <option value="saco">Saco</option>
                <option value="tonelada">Tonelada</option>
            </select>
            <input type="number" name="items[${i}][peso_unitario_kg]" class="form-control it-peso" placeholder="kg" step="0.001" min="0.001" oninput="calcPlano()">
            <input type="number" name="items[${i}][quantidade]" class="form-control it-qtd" placeholder="Quantidade" step="0.001" min="0.001" oninput="calcPlano()">
            <button type="button" class="btn btn-outline-danger it-rm" title="Remover" onclick="this.closest('.item-row').remove();calcPlano()">
                <i class="bi bi-x-lg"></i>
            </button>`;

        row.querySelector('[name$="[id]"]').value         = it.id ?? '';
        row.querySelector('[name$="[nome]"]').value       = it.nome ?? '';
        row.querySelector('[name$="[unidade]"]').value    = it.unidade ?? 'saco';
        row.querySelector('[name$="[peso_unitario_kg]"]').value = it.peso_unitario_kg ?? '';
        row.querySelector('[name$="[quantidade]"]').value = it.quantidade ?? '';

        document.getElementById('itemRows').appendChild(row);
        syncUnidade(row);
    }

    // Em "tonelada" o peso por saco não se aplica
    function syncUnidade(row) {
        const tonelada = row.querySelector('select').value === 'tonelada';
        const peso = row.querySelector('.it-peso');
        if (tonelada) { peso.value = ''; }
        peso.disabled = tonelada;
        peso.required = !tonelada;
        calcPlano();
    }

    function calcPlano() {
        let kg = 0;
        document.querySelectorAll('#itemRows .item-row').forEach(r => {
            const qtd = parseFloat(r.querySelector('.it-qtd').value) || 0;
            const tonelada = r.querySelector('select').value === 'tonelada';
            const peso = parseFloat(r.querySelector('.it-peso').value) || 0;
            kg += tonelada ? qtd * 1000 : qtd * peso;
        });
        document.getElementById('planTotal').textContent =
            (kg / 1000).toLocaleString('pt-PT', { maximumFractionDigits: 3 }) + ' t';
    }

    function bloquearPlano(msg) {
        document.querySelectorAll('#itemRows input, #itemRows select, #itemRows button').forEach(el => el.disabled = true);
        document.getElementById('btnAddItem').style.display = 'none';
        const m = document.getElementById('planLockMsg');
        m.innerHTML = '<i class="bi bi-lock-fill"></i><span></span>';
        m.querySelector('span').textContent = msg;
        m.style.setProperty('display', 'flex', 'important');
    }

    // op = null → criar | op = {id, status, navio, items:[…], …} → editar
    function abrirOperacaoModal(op = null) {
        const f = document.getElementById('formOperacao');
        f.reset();
        document.getElementById('metaRows').innerHTML = '';
        document.getElementById('itemRows').innerHTML = '';
        document.getElementById('btnAddItem').style.display = '';
        document.getElementById('planLockMsg').style.setProperty('display', 'none', 'important');
        document.getElementById('motivoWrap').style.display = 'none';
        document.getElementById('op_motivo').required = false;
        itemIdx = 0;
        transp = (op && op.transportadoras ? op.transportadoras : []).map(t => ({ nome: t.nome, extra: !!t.extra }));
        document.getElementById('transpInput').value = '';
        renderTransp();

        resetLocais();
        const campos = ['navio','empresa','bl','factura','data_chegada','limite_atrelado_t','observacoes'];

        if (op) {
            document.getElementById('opTitulo').textContent = 'Editar Operação';
            f.action = OP_UPDATE_URL + op.id;
            document.getElementById('opMethod').disabled = false;
            campos.forEach(c => document.getElementById('op_' + c).value = op[c] ?? '');
            Object.entries(op.metadata || {}).forEach(([k, v]) => addMetaRow(k, v));
            preencherLocais(op);

            (op.items && op.items.length ? op.items : [{}]).forEach(addItemRow);

            if (op.status === 'active') {
                if (OP_IS_SUPER) {
                    document.getElementById('motivoWrap').style.display = 'block';
                    document.getElementById('op_motivo').required = true;
                    const m = document.getElementById('planLockMsg');
                    m.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i><span>A descarga já foi iniciada. Alterar o plano exige um motivo e fica registado.</span>';
                    m.style.setProperty('display', 'flex', 'important');
                } else {
                    bloquearPlano('A descarga já foi iniciada: o plano está bloqueado. Só o super-admin ou o administrador o pode alterar.');
                }
            }
        } else {
            document.getElementById('opTitulo').textContent = 'Nova Operação';
            f.action = OP_STORE_URL;
            document.getElementById('opMethod').disabled = true;
            document.getElementById('op_limite_atrelado_t').value = '{{ \App\Models\DischargeOperation::LIMITE_ATRELADO_T_PADRAO }}';
            addItemRow({ nome: 'Alta',  unidade: 'saco', peso_unitario_kg: 1200 });
            addItemRow({ nome: 'Baixa', unidade: 'saco', peso_unitario_kg: 1000 });
            addMetaRow();
        }

        cartaNovaAbrir(op && op.id ? op.id : null);
        calcPlano();
        new bootstrap.Modal(document.getElementById('modalOperacao')).show();
    }
</script>