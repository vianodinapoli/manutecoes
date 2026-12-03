{{-- Conta de visita: só ver. O servidor recusa qualquer gravação (SoVer); aqui escondem-se os formulários
     e os botões de registar, editar e apagar, e explica-se porquê. --}}
<div role="status" class="visita-faixa">
    <i class="bi bi-eye-fill me-1"></i><b>Conta de visita.</b> Pode ver as páginas que lhe foram atribuídas.
    Os formulários e os botões de registar, editar e apagar estão ocultos, porque esta conta não pode alterar nada.
</div>
<style>
    .visita-faixa { margin:10px 16px 0; padding:9px 14px; border-radius:10px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a; font-size:.82rem; }
    .visita-oculto, [data-dica-gravar] { display:none !important; }
    form.visita-form > * { display:none !important; }
    form.visita-form::before {
        content:'Registo oculto. A sua conta é de visita: pode consultar a informação desta página, mas não pode registar, editar nem apagar.';
        display:block; padding:.8rem 1rem; border-radius:.6rem; border:1px dashed #bfdbfe; background:#eff6ff; color:#1e3a8a; font-size:.82rem; line-height:1.45;
    }
</style>
<script>
(() => {
    // Botões e ligações que alteram alguma coisa: pelo texto, pela função que chamam ou pelo endereço
    const TEXTO  = /^\s*(\+|novo|nova|registar|adicionar|editar|eliminar|apagar|remover|guardar|criar|atestar|aprovar|recusar|atender|confirmar|arquivar|reactivar|emitir|finalizar|importar|carregar ficheiro|liquidar|acertar)/i;
    const FUNCAO = /^\s*(abrir(?!.*ver)|editar|eliminar|apagar|remover|novo|nova|submeter|guardar|finalizar|enviar|registar|criar|add|ler|selecionarTipo|mudarCaixa|setAcerto)/i;
    const LIGACAO = /\/(create|edit|novo|nova)(\/|\?|$)/;
    const LIVRE  = /logout|agora-nao/;

    const temCampos = f => f.querySelector('input:not([type=hidden]), select, textarea');
    const formulario = f => (f.getAttribute('method') || 'get').toLowerCase() === 'post' && !LIVRE.test(f.action || '');

    function esconder(raiz) {
        raiz.querySelectorAll('form').forEach(f => {
            if (!formulario(f) || f.dataset.visita) return;
            f.dataset.visita = '1';
            f.classList.add(temCampos(f) ? 'visita-form' : 'visita-oculto');
            f.addEventListener('submit', e => e.preventDefault());
        });
        raiz.querySelectorAll('button, a, [role=button]').forEach(b => {
            if (b.dataset.visitaVisto || b.closest('form.visita-form, form.visita-oculto, .modal-header, .modal-footer [data-bs-dismiss]')) return;
            b.dataset.visitaVisto = '1';
            const onclick = b.getAttribute('onclick') || '';
            const alvo = b.getAttribute('data-bs-target') && document.querySelector(b.getAttribute('data-bs-target'));
            const abreFormulario = alvo && [...alvo.querySelectorAll('form')].some(f => formulario(f) && temCampos(f));
            const icone = b.querySelector('.bi-pencil, .bi-pencil-fill, .bi-pencil-square, .fa-edit, .fa-pen, .fa-pencil, .fa-pencil-alt, .bi-trash, .bi-trash-fill, .bi-trash3, .fa-trash, .fa-trash-alt');
            const marcado = b.getAttributeNames().some(n => /^data-(edit|editar|apagar|eliminar|novo|delete)/.test(n));
            if (b.matches('.btn-edit, .btn-delete, .btn-danger, .btn-acertar') || icone || marcado || abreFormulario || FUNCAO.test(onclick)
                || TEXTO.test(b.textContent || b.title || '') || (b.tagName === 'A' && LIGACAO.test(b.getAttribute('href') || ''))) {
                if (!/^\s*(fechar|cancelar|ver|visualizar|exportar|gerar|imprimir|filtrar|limpar)/i.test(b.textContent || '')) b.classList.add('visita-oculto');
            }
        });
    }
    document.addEventListener('DOMContentLoaded', () => {
        esconder(document);
        // Linhas que aparecem depois (tabelas, janelas)
        new MutationObserver(m => m.forEach(r => r.addedNodes.forEach(n => n.nodeType === 1 && esconder(n.parentNode || n)))).observe(document.body, { childList: true, subtree: true });
    });
})();
</script>
