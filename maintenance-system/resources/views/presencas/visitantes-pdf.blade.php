<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 12mm 10mm; }
    body { font-family: DejaVu Sans, sans-serif; margin: 0; color: #0f172a; }
    table.folha { border-collapse: separate; border-spacing: 6mm 5mm; margin: 0 auto; }
    td.cel { width: 85.6mm; height: 54mm; padding: 0; vertical-align: top; }
    .cartao { width: 85.6mm; height: 54mm; border: 0.3mm solid #cbd5e1; border-radius: 3mm; overflow: hidden; position: relative; background: #fff; }
    .faixa { background: #1d4ed8; color: #fff; height: 9mm; padding: 0 3mm; }
    .faixa table { width: 100%; height: 9mm; border-collapse: collapse; }
    .faixa .logo { background:#fff; border-radius:1.2mm; padding:.6mm 1.6mm; display:inline-block; }
    .faixa img { height: 5.5mm; vertical-align: middle; }
    .faixa .emp { font-size: 9pt; font-weight: bold; text-align: right; letter-spacing: 1.5pt; }
    .corpo { padding: 3mm 3mm 0; }
    .corpo table { width: 100%; border-collapse: collapse; }
    .grande { font-size: 22pt; font-weight: bold; color: #1d4ed8; letter-spacing: 1pt; }
    .info { font-size: 7pt; color: #475569; margin-top: 2mm; line-height: 1.35; }
    .qr { width: 30mm; height: 30mm; }
    .rodape { position: absolute; bottom: 0; left: 0; right: 0; font-size: 5.5pt; color: #94a3b8; text-align: center; padding: 1mm; border-top: 0.2mm solid #f1f5f9; }
</style>
</head>
<body>
@foreach($cartoes->chunk(8) as $folha)
    <table class="folha" @if(! $loop->last) style="page-break-after: always;" @endif>
        @foreach($folha->chunk(2) as $par)
        <tr>
            @foreach($par as $x)
                <td class="cel">
                    <div class="cartao">
                        <div class="faixa"><table><tr>
                            <td>@if($logo)<span class="logo"><img src="{{ $logo }}"></span>@else<b>FEM</b>@endif</td>
                            <td class="emp">VISITANTE</td>
                        </tr></table></div>
                        <div class="corpo"><table><tr>
                            <td style="vertical-align:top;">
                                <div class="grande">{{ $x['c']->codigo }}</div>
                                <div class="info">Use este cartão sempre visível dentro do recinto.<br>Devolva-o na portaria ao sair.</div>
                            </td>
                            <td style="width:31mm; vertical-align:top; text-align:center;"><img class="qr" src="{{ $x['qr'] }}"></td>
                        </tr></table></div>
                        <div class="rodape">Cartão de visitante · propriedade do Grupo FEM</div>
                    </div>
                </td>
            @endforeach
            @if($par->count() < 2)<td class="cel"></td>@endif
        </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
