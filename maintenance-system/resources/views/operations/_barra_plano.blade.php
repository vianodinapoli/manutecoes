{{--
    Barra de progresso contra o plano. Se passar do plano, a parte do plano fica na cor normal,
    um risco marca onde o plano acaba e o que entrou a mais aparece às riscas roxas.
    Parâmetros: $valor, $plano, $cor (cor da parte do plano), $classe ('mini-bar' | 'op-bar'), $done (op-bar completa)
--}}
@php
    $valor = (float) $valor;
    $plano = (float) $plano;
    $acima = $plano > 0 && $valor > $plano + 0.0005;
    $pctPlano = $acima ? round($plano / $valor * 100, 2) : ($plano > 0 ? min(100, round($valor / $plano * 100, 2)) : 0);
@endphp
@if($acima)
    <div class="{{ $classe }} barra-excesso" title="Acima do plano">
        <div class="bp" style="width:{{ $pctPlano }}%;{{ isset($cor) && $cor ? 'background:' . $cor . ';' : '' }}"></div>
        <div class="bx" style="width:{{ 100 - $pctPlano }}%;"></div>
    </div>
@else
    <div class="{{ $classe }} {{ !empty($done) ? 'done' : '' }}">
        <div style="width:{{ $pctPlano }}%;{{ isset($cor) && $cor ? 'background:' . $cor . ';' : '' }}"></div>
    </div>
@endif
