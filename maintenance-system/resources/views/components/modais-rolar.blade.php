{{--
    Modais sempre inteiros no ecrã: o cabeçalho e os botões ficam fixos e o meio desliza.

    A margem tem de ser dada pela variável do Bootstrap e não só pelo "margin": é com ela que o
    .modal-dialog-scrollable calcula a sua altura. Com valores diferentes, o topo sai do ecrã.
    O <form> entre o .modal-content e o .modal-body também precisa de ser flexível, senão nada desliza.
--}}
<style>
    .modal{--bs-modal-margin:.5rem}
    .modal .modal-dialog{margin:.5rem auto;max-width:min(var(--bs-modal-width,500px),calc(100vw - 1rem))}
    .modal .modal-content{max-height:calc(100vh - 1rem);max-height:calc(100dvh - 1rem);
                          display:flex;flex-direction:column;overflow:hidden}
    .modal .modal-content>form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;max-height:inherit;overflow:hidden}
    .modal .modal-header,.modal .modal-footer{flex-shrink:0}
    .modal .modal-body{overflow-y:auto;min-height:0;-webkit-overflow-scrolling:touch}
</style>
