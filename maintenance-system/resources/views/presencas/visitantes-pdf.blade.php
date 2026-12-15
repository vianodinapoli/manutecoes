<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 12mm 10mm; }
    body { font-family: DejaVu Sans, sans-serif; margin: 0; color: #0f172a; }
    table.folha { border-collapse: separate; border-spacing: 6mm 5mm; margin: 0 auto; }
    td.cel { width: 85.6mm; height: 54mm; padding: 0; vertical-align: top; }
    .cartao { width: 85.6mm; height: 54mm; border: 0.3mm solid #e2e8f0; border-radius: 3.5mm; overflow: hidden; position: relative; background: #fff; }
    .abs { position: absolute; }
    .logo { width: 12.5mm; height: 7.5mm; }
    .sub { font-size: 6.3pt; color: #64748b; }
    .codigo { font-size: 24pt; font-weight: bold; letter-spacing: .5pt; color: #0f172a; }
    .qr { width: 28mm; height: 28mm; }
    .faixa2 { left: 0; bottom: 12mm; width: 85.6mm; height: 1mm; background: #fca5a5; }
    .faixa { left: 0; bottom: 0; width: 85.6mm; height: 12mm; background: #b91c1c; color: #fff; }
    .faixa div { font-size: 13pt; font-weight: bold; letter-spacing: 5pt; padding: 2.8mm 0 0 4.5mm; }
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
                        <div class="abs" style="left:4.5mm; top:4mm;">@if($logo)<img class="logo" src="{{ $logo }}">@else<b style="color:#b91c1c">FEM</b>@endif</div>
                        <div class="abs sub" style="left:4.5mm; top:15mm;">CARTÃO DE ACESSO</div>
                        <div class="abs codigo" style="left:4.5mm; top:19mm;">{{ $x['c']->codigo }}</div>
                        <div class="abs sub" style="left:4.5mm; top:31mm; width:44mm;">Devolva na portaria ao sair.</div>
                        <div class="abs" style="right:4mm; top:3mm;"><img class="qr" src="{{ $x['qr'] }}"></div>
                        <div class="abs faixa2"></div>
                        <div class="abs faixa"><div>VISITANTE</div></div>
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
