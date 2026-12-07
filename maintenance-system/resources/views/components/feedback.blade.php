{{--
    FEEDBACK — avisos (toast em faixa), confirmar antes de apagar e esqueleto das tabelas.
    Incluído uma vez no layout principal; serve todas as páginas (computador da central e tablet).

    Avisos:        showToast('Requisição guardada', 'success' | 'error' | 'warning' | 'info', 'Título opcional')
                   showToast('Falhou', true)  → o mesmo que 'error' (forma antiga de algumas páginas)
    Confirmar:     <button data-premir="Apagar o contentor?" data-premir-texto="Não dá para desfazer." data-premir-tipo="perigo|aviso|info">
                   O clique abre um aviso com Cancelar / Apagar; só ao confirmar corre a acção original (submit, onclick…).
                   O botão usa o verbo do título ("Apagar", "Arquivar"…) ou data-premir-botao="…".
                   data-premir-codigo="Código para apagar" → pede um código; vai no formulário como campo "codigo".
    Esqueleto:     esqueleto(tabelaOuContentor, true|false)
                   Aparece sozinho ao mudar de página/filtrar e enquanto uma DataTable está a processar.
--}}
<style>
    /* ── AVISOS: faixa no topo ── */
    .sigi-avisos {
        position: fixed; top: 0; left: 0; right: 0; z-index: 100000;
        display: flex; flex-direction: column; pointer-events: none;
    }
    .sigi-aviso {
        --c: #15803d; --bg: #f0fdf4; --bd: #bbf7d0;
        position: relative; pointer-events: all;
        display: flex; align-items: center; gap: 12px;
        background: var(--bg); color: #0f172a;
        border-bottom: 1px solid var(--bd);
        padding: 12px 20px 13px; min-height: 52px;
        font-family: 'DM Sans', sans-serif; font-size: 14px; line-height: 1.4;
        box-shadow: 0 6px 18px rgba(15,23,42,.08);
        transform: translateY(-100%); opacity: 0;
        transition: transform .32s cubic-bezier(.2,.9,.3,1.15), opacity .25s;
    }
    .sigi-aviso.mostrar { transform: none; opacity: 1; }
    .sigi-aviso.sair    { transform: translateY(-100%); opacity: 0; }
    .sigi-aviso.error   { --c: #c60a1a; --bg: #fef2f2; --bd: #fecaca; }
    .sigi-aviso.warning { --c: #b45309; --bg: #fffbeb; --bd: #fde68a; }
    .sigi-aviso.info    { --c: #1d4ed8; --bg: #eff6ff; --bd: #bfdbfe; }
    .sigi-aviso-ic {
        width: 30px; height: 30px; border-radius: 50%; flex-shrink: 0;
        display: flex; align-items: center; justify-content: center;
        background: var(--c); color: #fff; font-size: 13px;
    }
    .sigi-aviso-txt { flex: 1; min-width: 0; }
    .sigi-aviso-tit { font-weight: 600; color: var(--c); margin-right: 6px; }
    .sigi-aviso-x {
        flex-shrink: 0; width: 36px; height: 36px; border: 0; border-radius: 8px;
        background: transparent; color: #64748b; font-size: 15px; cursor: pointer;
    }
    .sigi-aviso-x:hover { background: rgba(15,23,42,.06); color: #0f172a; }
    .sigi-aviso-barra { position: absolute; left: 0; bottom: 0; height: 2px; width: 100%; background: var(--c); opacity: .55; transform-origin: left; }

    /* ── CONFIRMAR: aviso com Cancelar / Confirmar ── */
    .sigi-premir-fundo {
        position: fixed; inset: 0; z-index: 100001; background: rgba(15,23,42,.45);
        display: flex; align-items: center; justify-content: center; padding: 16px;
        opacity: 0; transition: opacity .15s; pointer-events: none;
    }
    .sigi-premir-fundo.mostrar { opacity: 1; pointer-events: auto; }
    .sigi-premir-bolha {
        --c: #c60a1a;
        width: 380px; max-width: 100%;
        background: #fff; color: #0f172a; border-radius: 14px; border-top: 4px solid var(--c);
        padding: 20px 22px 18px; font-family: 'DM Sans', sans-serif;
        box-shadow: 0 24px 60px rgba(15,23,42,.3);
        transform: scale(.96); transition: transform .15s;
    }
    .sigi-premir-fundo.mostrar .sigi-premir-bolha { transform: none; }
    .sigi-premir-bolha.aviso { --c: #b45309; }
    .sigi-premir-bolha.info  { --c: #1d4ed8; }
    .sigi-premir-tit { font-size: 17px; font-weight: 700; margin: 0 0 6px; }
    .sigi-premir-det { font-size: 14px; color: #64748b; margin: 0; line-height: 1.45; }
    .sigi-premir-cod { margin-top: 14px; }
    .sigi-premir-cod label { display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 5px; }
    .sigi-premir-cod input { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 15px; }
    .sigi-premir-cod input:focus { outline: none; border-color: #93b4f5; box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
    .sigi-premir-cod .erro { color: #b91c1c; font-size: 12.5px; margin-top: 5px; min-height: 1em; }
    .sigi-premir-botoes { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; }
    .sigi-premir-botoes button {
        height: 40px; padding: 0 18px; border-radius: 9px; font-size: 14px; font-weight: 600; cursor: pointer;
        font-family: inherit;
    }
    .sigi-premir-nao { background: #fff; color: #334155; border: 1px solid #cbd5e1; }
    .sigi-premir-nao:hover { background: #f8fafc; }
    .sigi-premir-sim { background: var(--c); color: #fff; border: 1px solid var(--c); }
    .sigi-premir-sim:hover { filter: brightness(.92); }

    /* ── ESQUELETO: linhas no lugar dos dados ── */
    .sigi-esq {
        position: absolute; z-index: 5; background: #fff; border-radius: 8px;
        display: flex; flex-direction: column; justify-content: space-evenly; gap: 10px; padding: 14px 12px; overflow: hidden;
    }
    .sigi-esq-linha { display: flex; gap: 12px; align-items: center; }
    .sigi-esq-linha span {
        height: 14px; border-radius: 6px; flex: 1;
        background: linear-gradient(90deg, #eceef3 25%, #f6f7fa 50%, #eceef3 75%);
        background-size: 800px 100%; animation: sigiBrilho 1.4s linear infinite;
    }
    .sigi-esq-linha.cab span { height: 10px; opacity: .7; }
    @keyframes sigiBrilho { 0% { background-position: -800px 0; } 100% { background-position: 800px 0; } }

    @media (prefers-reduced-motion: reduce) {
        .sigi-aviso, .sigi-premir-fundo, .sigi-premir-bolha { transition: none; }
        .sigi-esq-linha span { animation: none; }
    }
    @media print { .sigi-avisos, .sigi-premir-fundo, .sigi-esq { display: none !important; } }
</style>

<div class="sigi-avisos" id="sigiAvisos" role="status" aria-live="polite"></div>

<script>
(function () {
    /* ═══════════ AVISOS ═══════════ */
    var ICONES  = { success: 'fa-check', error: 'fa-xmark', warning: 'fa-exclamation', info: 'fa-info' };
    var TITULOS = { success: '', error: 'Erro:', warning: 'Atenção:', info: '' };

    window.showToast = function (msg, type, title) {
        if (type === true) type = 'error';
        if (type === false || !ICONES[type]) type = 'success';
        msg = msg == null ? '' : String(msg);
        var titulo = title != null ? title : TITULOS[type];

        var caixa = document.getElementById('sigiAvisos');
        if (!caixa) return;
        // No máximo 3 ao mesmo tempo: o mais antigo sai
        var abertos = caixa.querySelectorAll('.sigi-aviso:not(.sair)');
        if (abertos.length >= 3) fechar(abertos[0]);

        var el = document.createElement('div');
        el.className = 'sigi-aviso ' + type;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.innerHTML =
            '<div class="sigi-aviso-ic"><i class="fas ' + ICONES[type] + '"></i></div>' +
            '<div class="sigi-aviso-txt">' + (titulo ? '<span class="sigi-aviso-tit"></span>' : '') + '<span class="sigi-aviso-msg"></span></div>' +
            '<button type="button" class="sigi-aviso-x" aria-label="Fechar"><i class="fas fa-xmark"></i></button>' +
            '<div class="sigi-aviso-barra"></div>';
        if (titulo) el.querySelector('.sigi-aviso-tit').textContent = titulo;
        el.querySelector('.sigi-aviso-msg').textContent = msg; // sempre texto: mensagens podem trazer o que o utilizador escreveu
        el.querySelector('.sigi-aviso-x').addEventListener('click', function () { fechar(el); });
        caixa.appendChild(el);

        var dur = Math.max(type === 'error' ? 7000 : 4000, msg.length * 75);
        var barra = el.querySelector('.sigi-aviso-barra');
        var resta = dur, inicio, timer, anim;

        function correr() {
            inicio = Date.now();
            timer = setTimeout(function () { fechar(el); }, resta);
            if (barra.animate) {
                var feito = 1 - resta / dur;
                anim = barra.animate([{ transform: 'scaleX(' + (1 - feito) + ')' }, { transform: 'scaleX(0)' }],
                                     { duration: resta, easing: 'linear', fill: 'forwards' });
            }
        }
        function pausar() {
            clearTimeout(timer);
            resta = Math.max(800, resta - (Date.now() - inicio));
            if (anim) anim.pause();
        }
        el.addEventListener('mouseenter', pausar);
        el.addEventListener('mouseleave', correr);

        requestAnimationFrame(function () { requestAnimationFrame(function () { el.classList.add('mostrar'); }); });
        correr();
        return el;
    };

    function fechar(el) {
        if (!el || el.classList.contains('sair')) return;
        el.classList.add('sair');
        setTimeout(function () { el.remove(); }, 340);
    }
    window.dismissToast = function (elOuId) {
        fechar(typeof elOuId === 'string' ? document.getElementById(elOuId) : elOuId);
    };

    /* ═══════════ CONFIRMAR: UM CLIQUE ABRE O AVISO COM CANCELAR / CONFIRMAR ═══════════ */
    var fundo = null, bolha = null, alvo = null;

    function criarBolha() {
        if (bolha) return bolha;
        fundo = document.createElement('div');
        fundo.className = 'sigi-premir-fundo';
        bolha = document.createElement('div');
        bolha.className = 'sigi-premir-bolha';
        bolha.setAttribute('role', 'alertdialog');
        bolha.setAttribute('aria-modal', 'true');
        bolha.innerHTML = '<p class="sigi-premir-tit"></p><p class="sigi-premir-det"></p>' +
            '<div class="sigi-premir-cod" hidden><label for="sigi-premir-codigo"></label>' +
            '<input type="password" id="sigi-premir-codigo" autocomplete="off"><div class="erro"></div></div>' +
            '<div class="sigi-premir-botoes"><button type="button" class="sigi-premir-nao">Cancelar</button>' +
            '<button type="button" class="sigi-premir-sim"></button></div>';
        fundo.appendChild(bolha);
        document.body.appendChild(fundo);
        // Clicar no fundo escuro fecha
        fundo.addEventListener('click', function (e) { if (e.target === fundo) fecharBolha(); });
        bolha.querySelector('.sigi-premir-nao').addEventListener('click', fecharBolha);
        var campoCod = bolha.querySelector('#sigi-premir-codigo');
        campoCod.addEventListener('input', function () { bolha.querySelector('.sigi-premir-cod .erro').textContent = ''; });
        campoCod.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); bolha.querySelector('.sigi-premir-sim').click(); } });
        bolha.querySelector('.sigi-premir-sim').addEventListener('click', function () {
            var el = alvo;
            if (el && el.dataset.premirCodigo !== undefined) {
                var cod = campoCod.value;
                if (!cod) { bolha.querySelector('.sigi-premir-cod .erro').textContent = 'Escreva o código.'; campoCod.focus(); return; }
                var form = el.form || el.closest('form');
                if (form) {
                    var h = form.querySelector('input[name="codigo"]');
                    if (!h) { h = document.createElement('input'); h.type = 'hidden'; h.name = 'codigo'; form.appendChild(h); }
                    h.value = cod;
                }
            }
            fecharBolha();
            if (!el) return;
            el.dataset.premirOk = '1';
            el.click();                       // corre a acção original (submit, onclick…)
            setTimeout(function () { delete el.dataset.premirOk; }, 0);
        });
        return bolha;
    }

    // "Apagar o contentor?" → botão "Apagar"; sem verbo reconhecível → "Confirmar"
    function rotulo(el) {
        if (el.dataset.premirBotao) return el.dataset.premirBotao;
        var v = (el.dataset.premir || '').trim().split(/\s+/)[0] || '';
        return /^[A-ZÁÉÍÓÚ][a-zà-ú]+(ar|er|ir)$/.test(v) ? v : 'Confirmar';
    }

    function abrirBolha(el) {
        var b = criarBolha();
        alvo = el;
        b.className = 'sigi-premir-bolha ' + (el.dataset.premirTipo || 'perigo');
        b.querySelector('.sigi-premir-tit').textContent = el.dataset.premir || 'Tem a certeza?';
        var det = b.querySelector('.sigi-premir-det');
        det.textContent = el.dataset.premirTexto || '';
        det.style.display = el.dataset.premirTexto ? '' : 'none';
        b.querySelector('.sigi-premir-sim').textContent = rotulo(el);
        var cod = b.querySelector('.sigi-premir-cod'), pedeCod = el.dataset.premirCodigo !== undefined;
        cod.hidden = !pedeCod;
        cod.querySelector('label').textContent = el.dataset.premirCodigo || 'Código';
        cod.querySelector('input').value = '';
        cod.querySelector('.erro').textContent = '';
        fundo.classList.add('mostrar');   // no centro do ecrã
        // o olho embrulha o campo logo depois de criado, o que tira o foco: focar a seguir
        if (pedeCod) setTimeout(function () { cod.querySelector('input').focus({ preventScroll: true }); }, 60);
        else b.querySelector('.sigi-premir-nao').focus({ preventScroll: true });
    }

    function fecharBolha() {
        alvo = null;
        if (fundo) fundo.classList.remove('mostrar');
    }

    function premirDe(t) {
        var el = t && t.closest ? t.closest('[data-premir]') : null;
        return el && !el.disabled ? el : null;
    }

    // O clique no botão abre o aviso; a acção só corre ao carregar em Confirmar
    document.addEventListener('click', function (e) {
        var el = premirDe(e.target);
        if (el && el.dataset.premirOk !== '1') {
            e.preventDefault();
            e.stopImmediatePropagation();
            if (alvo === el) fecharBolha(); else abrirBolha(el);
            return;
        }
    }, true);

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && alvo) fecharBolha(); });

    /* ═══════════ ESQUELETO ═══════════ */
    window.esqueleto = function (el, ligar) {
        if (el && el.jquery) el = el[0];
        if (!el) return;
        // Numa DataTable cobre o bloco inteiro (pesquisa, tabela e paginação)
        var base = (el.closest && el.closest('.dataTables_wrapper')) || el;
        if (!ligar) {
            if (base._sigiEsq) { base._sigiEsq.remove(); base._sigiEsq = null; }
            return;
        }
        if (base._sigiEsq || !base.offsetParent) return;

        var tabela = base.tagName === 'TABLE' ? base : base.querySelector('table');
        var colunas = tabela ? Math.min(6, Math.max(2, (tabela.querySelector('tr') || { children: [] }).children.length)) : 4;
        var linhas = Math.min(8, Math.max(3, Math.floor(base.offsetHeight / 46)));

        var esq = document.createElement('div');
        esq.className = 'sigi-esq';
        esq.setAttribute('aria-busy', 'true');
        esq.setAttribute('aria-label', 'A carregar');
        var html = '';
        for (var i = 0; i < linhas; i++) {
            html += '<div class="sigi-esq-linha' + (i === 0 ? ' cab' : '') + '">';
            for (var c = 0; c < colunas; c++) html += '<span style="flex:' + (c === 0 ? 2 : 1) + '"></span>';
            html += '</div>';
        }
        esq.innerHTML = html;

        var pai = base.offsetParent;
        var rb = base.getBoundingClientRect(), rp = pai.getBoundingClientRect();
        esq.style.left = (rb.left - rp.left + pai.scrollLeft - pai.clientLeft) + 'px';
        esq.style.top = (rb.top - rp.top + pai.scrollTop - pai.clientTop) + 'px';
        esq.style.width = base.offsetWidth + 'px';
        esq.style.height = base.offsetHeight + 'px';
        if (getComputedStyle(pai).position === 'static') pai.style.position = 'relative';
        pai.appendChild(esq);
        base._sigiEsq = esq;
    };

    var segurancaTimer = 0;
    function esqueletoNasTabelas() {
        var zona = document.querySelector('.content-body') || document.body;
        zona.querySelectorAll('table').forEach(function (t) {
            if (t.closest('.modal, [role="dialog"]')) return;
            if (!t.tBodies.length || !t.tBodies[0].rows.length) return;
            esqueleto(t, true);
        });
        clearTimeout(segurancaTimer);
        segurancaTimer = setTimeout(tirarEsqueletos, 6000); // se a navegação não chegar a mudar de página
    }
    function tirarEsqueletos() {
        document.querySelectorAll('.sigi-esq').forEach(function (e) { e.remove(); });
        document.querySelectorAll('table, .dataTables_wrapper').forEach(function (t) { t._sigiEsq = null; });
    }
    window.addEventListener('pageshow', tirarEsqueletos);

    var NAO_E_PAGINA = /(export|pdf|excel|xlsx|csv|report|relatorio|imprimir|print|download|ticket)/i;

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.hasAttribute('download') || (a.target && a.target !== '_self')) return;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href) || a.hasAttribute('data-bs-toggle')) return;
        var url;
        try { url = new URL(a.href, location.href); } catch (er) { return; }
        if (url.origin !== location.origin || NAO_E_PAGINA.test(url.pathname + url.search)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        // Deixa os outros tratadores decidirem primeiro (ex.: links que abrem modais)
        setTimeout(function () { if (!e.defaultPrevented) esqueletoNasTabelas(); }, 0);
    });

    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!(f instanceof HTMLFormElement) || (f.method || 'get').toLowerCase() !== 'get') return;
        if (f.target && f.target !== '_self') return;
        if (NAO_E_PAGINA.test(f.getAttribute('action') || '')) return;
        setTimeout(function () { if (!e.defaultPrevented) esqueletoNasTabelas(); }, 0);
    });

    // DataTables com dados por AJAX: esqueleto enquanto processa
    if (window.jQuery) {
        jQuery(document).on('processing.dt', function (e, settings, aProcessar) {
            if (settings && settings.nTable) esqueleto(settings.nTable, aProcessar);
        });
    }
})();
</script>
