// Põe um "olho" em todos os campos de palavra-passe do sistema, para ver e confirmar o que se escreveu.
// Funciona sozinho em qualquer página (também em campos que aparecem depois, ex.: dentro de modais).
// Para não pôr: data-olho="nao" no input. O componente <x-campo-senha> já tem o seu e marca data-olho.

function porOlho(input) {
    if (input.dataset.olho) return;
    input.dataset.olho = 'auto';

    const caixa = document.createElement('span');
    caixa.style.cssText = 'position:relative;display:block;';
    input.parentNode.insertBefore(caixa, input);
    caixa.appendChild(input);
    input.style.paddingRight = '2.6rem';

    const botao = document.createElement('button');
    botao.type = 'button';
    botao.tabIndex = -1;
    botao.title = 'Mostrar';
    botao.setAttribute('aria-label', 'Mostrar a palavra-passe');
    botao.style.cssText =
        'position:absolute;top:0;bottom:0;right:0;width:2.5rem;display:flex;align-items:center;justify-content:center;' +
        'background:none;border:0;padding:0;cursor:pointer;color:#64748b;';
    botao.innerHTML = '<i class="fa-solid fa-eye"></i>';
    botao.addEventListener('click', () => {
        const ver = input.type === 'password';
        input.type = ver ? 'text' : 'password';
        botao.innerHTML = `<i class="fa-solid ${ver ? 'fa-eye-slash' : 'fa-eye'}"></i>`;
        botao.title = ver ? 'Esconder' : 'Mostrar';
        botao.setAttribute('aria-label', ver ? 'Esconder a palavra-passe' : 'Mostrar a palavra-passe');
    });
    caixa.appendChild(botao);
}

function procurar(raiz) {
    raiz.querySelectorAll?.('input[type="password"]:not([data-olho])').forEach(porOlho);
}

document.addEventListener('DOMContentLoaded', () => {
    procurar(document);
    new MutationObserver((mudancas) => {
        for (const m of mudancas) m.addedNodes.forEach((n) => n.nodeType === 1 && (n.matches?.('input[type="password"]') ? porOlho(n) : procurar(n)));
    }).observe(document.body, { childList: true, subtree: true });
});
