{{--
    Sugestão de matrícula (igual ao tablet): ao escrever a matrícula, mostra os camiões das listas (DO)
    e os que já fizeram viagens nesta operação. Ao escolher, preenche o motorista e, se o camião já
    tiver uma viagem, a transportadora, o tipo de atrelado e as matrículas dos atrelados.
    Recebe: $p (prefixo dos ids: cr / ed), $operation, $excluir (id do camião a editar, opcional)
--}}
<style>
.mat-sug{position:absolute;left:0;right:0;z-index:1060;max-height:280px;overflow-y:auto;background:#fff;
    border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 8px 24px rgba(15,23,42,.15);margin-top:2px}
.mat-sug button{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid #f1f5f9;background:#fff;padding:7px 10px}
.mat-sug button:last-child{border-bottom:0}
.mat-sug button:hover,.mat-sug button.ativo{background:#eff6ff}
.mat-sug .m{font-weight:700;letter-spacing:1px;font-size:.85rem;color:#1e293b}
.mat-sug .s{display:block;font-size:.7rem;color:#64748b}
</style>
<script>
(function () {
    const P = @json($p);
    const URL_SUG = @json(route('operations.carta-nova.pesquisar', $operation));
    const EXCLUIR = @json($excluir ?? null);

    const inp = document.getElementById(P + '_matricula');
    if (!inp || inp.dataset.sugestao) return;
    inp.dataset.sugestao = '1';
    inp.setAttribute('autocomplete', 'off');

    const form = inp.closest('form');
    const caixa = inp.parentElement;
    caixa.style.position = 'relative';
    const lista = document.createElement('div');
    lista.className = 'mat-sug';
    lista.style.display = 'none';
    caixa.appendChild(lista);

    let itens = [], ativo = -1, relogio = null, pedido = 0;

    const esc = (t) => String(t ?? '').replace(/[&<>"]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    const fechar = () => { lista.style.display = 'none'; ativo = -1; };

    function mostrar() {
        if (!itens.length) return fechar();
        lista.innerHTML = itens.map((s, i) => {
            const det = [s.nome_completo, s.carta_conducao ? 'carta ' + s.carta_conducao : null,
                         s.do_numero || (s.ultima ? 'já fez viagem' : null)].filter(Boolean).join(' · ');
            return `<button type="button" data-i="${i}" class="${i === ativo ? 'ativo' : ''}">
                        <span class="m">${esc(s.matricula)}</span><span class="s">${esc(det)}</span></button>`;
        }).join('');
        lista.style.display = 'block';
    }

    function pesquisar() {
        const v = inp.value.trim();
        if (v.replace(/[^A-Za-z0-9]/g, '').length < 2) { itens = []; return fechar(); }
        const n = ++pedido;
        const qs = new URLSearchParams({ q: v, historico: 1 });
        if (EXCLUIR) qs.set('excluir', EXCLUIR);
        fetch(URL_SUG + '?' + qs, { headers: { Accept: 'application/json' } })
            .then((r) => r.ok ? r.json() : { resultados: [] })
            .then((j) => { if (n !== pedido) return; itens = j.resultados || []; ativo = -1; mostrar(); })
            .catch(() => { itens = []; fechar(); });
    }

    function campo(nome) { return form.querySelector('[name="' + nome + '"]'); }

    function definirTransportadora(nome) {
        if (!nome) return;
        const sel = document.getElementById(P + '_transp_sel');
        if (sel) {
            const op = [...sel.options].find((o) => o.value && o.value !== '__nova__' && o.value.toLowerCase() === nome.toLowerCase());
            if (op) {
                sel.value = op.value;
            } else {
                sel.value = '__nova__';
                const nova = document.getElementById(P + '_transp_nova');
                if (nova) nova.value = nome;
            }
            sel.dispatchEvent(new Event('change'));
            const nova = document.getElementById(P + '_transp_nova');
            if (nova && sel.value === '__nova__') nova.dispatchEvent(new Event('input'));
        } else {
            const t = campo('transportadora');
            if (t) t.value = nome;
        }
    }

    function escolher(s) {
        inp.value = s.matricula;
        const mot = campo('motorista');
        if (mot && s.nome_completo) mot.value = s.nome_completo;

        const u = s.ultima;
        if (u) {
            if (mot && u.motorista && !s.nome_completo) mot.value = u.motorista;
            definirTransportadora(u.transportadora);
            if (u.tipo_atrelado) {
                const r = document.getElementById(P + '_atr_' + u.tipo_atrelado);
                if (r && !r.checked) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
            }
            const a1 = document.getElementById(P + '_matatr_1');
            const a2 = document.getElementById(P + '_matatr_2');
            if (a1) a1.value = u.matricula_atrelado_1 || '';
            if (a2) a2.value = u.matricula_atrelado_2 || '';
        }
        fechar();
        inp.dispatchEvent(new Event('change', { bubbles: true }));
    }

    inp.addEventListener('input', () => { clearTimeout(relogio); relogio = setTimeout(pesquisar, 250); });
    inp.addEventListener('focus', () => { if (itens.length) mostrar(); });
    inp.addEventListener('blur', () => setTimeout(fechar, 150));
    inp.addEventListener('keydown', (e) => {
        if (lista.style.display === 'none') return;
        if (e.key === 'ArrowDown') { ativo = Math.min(itens.length - 1, ativo + 1); mostrar(); e.preventDefault(); }
        else if (e.key === 'ArrowUp') { ativo = Math.max(0, ativo - 1); mostrar(); e.preventDefault(); }
        else if (e.key === 'Enter' && ativo >= 0) { escolher(itens[ativo]); e.preventDefault(); }
        else if (e.key === 'Escape') { fechar(); }
    });
    // No registo, a matrícula é o primeiro campo: o cursor fica logo nela ao abrir o formulário
    if (inp.hasAttribute('autofocus')) {
        const modal = inp.closest('.modal');
        const focar = () => { if (!inp.value) inp.focus(); };
        if (modal) modal.addEventListener('shown.bs.modal', focar, { once: true });
        setTimeout(focar, 400);
    }

    lista.addEventListener('mousedown', (e) => e.preventDefault()); // o campo não perde o foco
    lista.addEventListener('click', (e) => {
        const b = e.target.closest('button[data-i]');
        if (b) escolher(itens[+b.dataset.i]);
    });
})();
</script>
