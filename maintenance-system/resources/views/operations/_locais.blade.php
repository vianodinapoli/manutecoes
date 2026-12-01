@php
    $locations = \App\Models\Location::where('ativo', true)->orderBy('tipo')->orderBy('nome')->get();
@endphp

<div class="col-12">
    <div class="plan-box">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <div class="op-lbl" style="color:#3f9347;">Locais de descarga (armazém / yard) *</div>
                <div style="font-size:.66rem;color:#94a3b8;">
                    Escreva o nome que quiser e escolha o <b>principal</b> (vem pré-selecionado ao registar camiões).
                </div>
            </div>
            <button type="button" class="btn btn-outline-success btn-sm" style="font-size:.68rem;border-radius:6px;"
                    onclick="addLocal({}, true)">
                <i class="bi bi-plus-lg me-1"></i>Novo local
            </button>
        </div>

        <div id="locRows" class="d-flex flex-column gap-2"></div>
        <div id="locErro" class="text-danger mt-1" style="display:none;font-size:.7rem;"></div>

        @if($locations->isNotEmpty())
        <div class="mt-2" style="font-size:.66rem;color:#94a3b8;">Já usados (clique para acrescentar):</div>
        <div class="loc-sug" id="locSug">
            @foreach($locations as $loc)
                <button type="button" data-nome="{{ $loc->nome }}" data-tipo="{{ $loc->tipo }}" onclick="addLocal(this.dataset)">
                    <i class="bi {{ $loc->tipo === 'yard' ? 'bi-grid-3x3-gap' : 'bi-building' }}"></i> {{ $loc->nome }}
                </button>
            @endforeach
        </div>
        @endif

        <div style="font-size:.66rem;color:#94a3b8;margin-top:6px;">
            Mudar o nome de um local que outra operação também usa só o muda nesta.
        </div>
    </div>
</div>

<style>
    .loc-row{display:grid;grid-template-columns:2fr 1fr auto 36px;gap:8px;align-items:center}
    .loc-main-wrap{display:flex;align-items:center;gap:5px;margin:0;color:#64748b;font-size:.7rem;cursor:pointer;white-space:nowrap}
    .loc-sug{display:flex;flex-wrap:wrap;gap:6px;margin-top:4px}
    .loc-sug button{border:1px solid #bae0be;background:#f0f9f1;color:#2a6130;border-radius:20px;padding:3px 11px;font-size:.7rem}
    .loc-sug button:disabled{opacity:.4}
    @media (max-width:768px){ .loc-row{grid-template-columns:1fr auto 40px} .loc-row>input[type=text]{grid-column:1/-1} }
    @media (pointer:coarse){ .loc-sug button,.loc-main-wrap{min-height:38px} }
</style>

<script>
    let locIdx = 0;
    const locChave = n => String(n || '').replace(/\s+/g, ' ').trim().toLowerCase();

    function addLocal(l = {}, focar = false) {
        const nomes = [...document.querySelectorAll('#locRows .loc-nome')];
        if (l.nome && nomes.some(n => locChave(n.value) === locChave(l.nome))) return;

        const i = locIdx++;
        const row = document.createElement('div');
        row.className = 'loc-row';
        row.innerHTML = `
            <input type="hidden" name="locais[${i}][id]">
            <input type="text" name="locais[${i}][nome]" class="form-control form-control-sm loc-nome" maxlength="100" required
                   placeholder="Ex.: Armazém da Beira" aria-label="Nome do local">
            <select name="locais[${i}][tipo]" class="form-select form-select-sm" aria-label="Tipo de local">
                <option value="armazem">Armazém</option>
                <option value="yard">Yard</option>
            </select>
            <label class="loc-main-wrap"><input type="radio" name="local_principal" value="${i}" class="loc-main"> principal</label>
            <button type="button" class="btn btn-outline-danger btn-sm loc-rm" style="border-radius:6px;" aria-label="Remover local">
                <i class="bi bi-x-lg"></i>
            </button>`;
        row.querySelector('[name$="[id]"]').value   = l.id ?? '';
        row.querySelector('[name$="[nome]"]').value = l.nome ?? '';
        row.querySelector('[name$="[tipo]"]').value = l.tipo ?? 'armazem';
        row.querySelector('.loc-main').checked      = !!l.principal;
        row.querySelector('.loc-rm').onclick = () => { row.remove(); locaisMudaram(); };
        row.querySelector('.loc-nome').oninput = locaisMudaram;
        document.getElementById('locRows').appendChild(row);
        locaisMudaram();
        if (focar) row.querySelector('.loc-nome').focus();
    }

    // Há sempre um principal; nomes repetidos são assinalados; sugestões já usadas ficam apagadas
    function locaisMudaram() {
        const radios = [...document.querySelectorAll('#locRows .loc-main')];
        if (radios.length && !radios.some(r => r.checked)) radios[0].checked = true;

        const vistos = new Set();
        let erro = '';
        document.querySelectorAll('#locRows .loc-nome').forEach(n => {
            const k = locChave(n.value);
            const repetido = k !== '' && vistos.has(k);
            n.classList.toggle('is-invalid', repetido);
            if (repetido) erro = 'O local "' + n.value.trim() + '" está repetido.';
            vistos.add(k);
        });
        mostrarErroLocais(erro);
        document.querySelectorAll('#locSug button').forEach(b => { b.disabled = vistos.has(locChave(b.dataset.nome)); });
        return erro;
    }

    function mostrarErroLocais(msg) {
        const e = document.getElementById('locErro');
        e.textContent = msg;
        e.style.display = msg ? 'block' : 'none';
    }

    function resetLocais() {
        document.getElementById('locRows').innerHTML = '';
        locIdx = 0;
        locaisMudaram();
    }

    // op.locations = [{id, nome, tipo, principal}]
    function preencherLocais(op) {
        resetLocais();
        (op.locations || []).forEach(l => addLocal(l));
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('formOperacao').addEventListener('submit', e => {
            const msg = locaisMudaram()
                || (document.querySelector('#locRows .loc-row') ? '' : 'Indique pelo menos um local de descarga.');
            if (!msg) return;
            e.preventDefault();
            mostrarErroLocais(msg);
            document.getElementById('locErro').scrollIntoView({ block: 'center' });
        });
    });
</script>
