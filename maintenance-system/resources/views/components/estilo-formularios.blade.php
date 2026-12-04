{{--
    ESTILO DOS FORMULÁRIOS E JANELAS — o mesmo acabamento em todo o sistema (como o formulário das operações).
    Incluído uma vez no layout principal, depois do Bootstrap.

    - Janelas (modais): cabeçalho branco e limpo, cantos suaves, rodapé com botões arrumados.
      Mantêm a cor os cabeçalhos com significado: vermelho (apagar/perigo) e amarelo (aviso).
      Para uma janela manter a sua cor: <div class="modal-header sgo-cor">.
    - Campos: bordas e foco suaves, etiquetas legíveis, ícones dos input-group em cinzento claro.
    Não muda tamanhos de tabelas nem de filtros.
--}}
<style>
    /* ── Janelas ── */
    .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(15,23,42,.18); }
    .modal-backdrop.show { opacity: .45; }

    .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) {
        background: #fff !important;
        color: #0f172a !important;
        border-bottom: 1px solid #e6e9f0 !important;
        padding: 16px 22px !important;
    }
    .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) :is(h1,h2,h3,h4,h5,h6,.modal-title,span,div,small,p,i) {
        color: #0f172a !important;
    }
    .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) :is(small,p) { color: #64748b !important; }
    .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) .bi,
    .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) .fa-solid { color: #475569 !important; }
    .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) .btn-close-white { filter: none; }
    .modal .modal-title { font-size: 1.05rem; font-weight: 700; letter-spacing: -.2px; }

    .modal-body { padding: 20px 22px; }
    .modal-footer { border-top: 1px solid #e6e9f0; padding: 14px 22px; gap: 8px; background: #fff; }
    .modal-footer > * { margin: 0; }
    .modal-footer .btn { border-radius: 10px; min-height: 40px; padding-left: 18px; padding-right: 18px; font-weight: 600; }

    /* ── Campos ── */
    .form-label { font-size: .8rem; font-weight: 600; color: #334155; margin-bottom: 5px; }
    .form-control, .form-select { border-color: #dfe3ea; border-radius: 9px; }
    .form-control-sm, .form-select-sm { border-radius: 8px; }
    .form-control:focus, .form-select:focus { border-color: #93b4f5; box-shadow: 0 0 0 .2rem rgba(26,86,219,.12); }
    .form-control::placeholder { color: #a0aec0; }
    .input-group-text { background: #f8fafc; color: #64748b; border-color: #dfe3ea; }
    .input-group > :first-child { border-top-left-radius: 9px; border-bottom-left-radius: 9px; }
    .input-group > :last-child { border-top-right-radius: 9px; border-bottom-right-radius: 9px; }
    .form-check-input:checked { background-color: #1a56db; border-color: #1a56db; }
    .form-check-input:focus { box-shadow: 0 0 0 .2rem rgba(26,86,219,.12); }
    .form-text { color: #64748b; font-size: .76rem; }

    /* ── Botões dos formulários ── */
    form .btn:not(.btn-sm):not(.btn-link) { border-radius: 10px; }
    .btn-light { background: #f1f5f9; border-color: #e2e8f0; color: #334155; }
    .btn-light:hover { background: #e2e8f0; border-color: #cbd5e1; color: #0f172a; }

    @media (max-width: 576px) {
        .modal-body { padding: 16px; }
        .modal .modal-header:not(.sgo-cor):not(.bg-danger):not([style*="#b91c1c"]):not([style*="#fffbeb"]) { padding: 14px 16px !important; }
        .modal-footer { padding: 12px 16px; }
    }
</style>
