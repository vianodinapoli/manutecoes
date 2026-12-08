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
    .faixa { background: #b91c1c; color: #fff; height: 9mm; padding: 0 3mm; }
    .faixa table { width: 100%; height: 9mm; border-collapse: collapse; }
    .faixa .logo { background:#fff; border-radius:1.2mm; padding:.6mm 1.6mm; display:inline-block; }
    .faixa img { height: 5.5mm; vertical-align: middle; }
    .faixa .emp { font-size: 7.5pt; font-weight: bold; text-align: right; letter-spacing: .3pt; }
    .corpo { padding: 2.5mm 3mm 0; }
    .corpo table { width: 100%; border-collapse: collapse; }
    .foto { width: 19mm; height: 23mm; border-radius: 1.5mm; border: 0.2mm solid #e2e8f0; object-fit: cover; }
    .semfoto { width: 19mm; height: 15mm; padding-top: 8mm; border-radius: 1.5mm; background: #f1f5f9; color: #94a3b8; font-size: 14pt; font-weight: bold; text-align: center; }
    .nome { font-size: 9pt; font-weight: bold; line-height: 1.15; }
    .funcao { font-size: 6.8pt; color: #475569; margin-top: .8mm; }
    .tipo { display: inline-block; margin-top: 1.5mm; font-size: 6pt; font-weight: bold; padding: .4mm 1.6mm; border-radius: 1mm; color: #fff; }
    .tipo.motorista { background: #1d4ed8; } .tipo.trabalhador { background: #0f766e; }
    .qr { width: 27mm; height: 27mm; }
    .codigo { font-size: 8.5pt; font-weight: bold; letter-spacing: 1pt; text-align: center; margin-top: .5mm; }
    .rodape { position: absolute; bottom: 0; left: 0; right: 0; font-size: 5.5pt; color: #94a3b8; text-align: center; padding: 1mm; border-top: 0.2mm solid #f1f5f9; }
</style>
</head>
<body>
@foreach($cartoes->chunk(8) as $folha)
    <table class="folha" @if(! $loop->last) style="page-break-after: always;" @endif>
        @foreach($folha->chunk(2) as $par)
        <tr>
            @foreach($par as $c)
                @php $p = $c['p']; @endphp
                <td class="cel">
                    <div class="cartao">
                        <div class="faixa"><table><tr>
                            <td>@if($logo)<span class="logo"><img src="{{ $logo }}"></span>@else<b>FEM</b>@endif</td>
                            <td class="emp">{{ mb_strtoupper($p->empresa->nome) }}</td>
                        </tr></table></div>
                        <div class="corpo"><table><tr>
                            <td style="width:21mm; vertical-align:top;">
                                @if($c['foto'])<img class="foto" src="{{ $c['foto'] }}">@else<div class="semfoto">{{ collect(preg_split('/\s+/', trim($p->nome)))->filter()->take(2)->map(fn ($x) => mb_strtoupper(mb_substr($x, 0, 1)))->implode('') }}</div>@endif
                            </td>
                            <td style="vertical-align:top; padding-left:1.5mm;">
                                <div class="nome">{{ $p->nome }}</div>
                                @if($p->funcao)<div class="funcao">{{ $p->funcao }}</div>@endif
                                <span class="tipo {{ $p->tipo }}">{{ mb_strtoupper(\App\Models\PresencaPessoa::TIPOS[$p->tipo]) }}</span>
                            </td>
                            <td style="width:28mm; vertical-align:top; text-align:center;">
                                <img class="qr" src="{{ $c['qr'] }}">
                                <div class="codigo">{{ $p->cartao_codigo }}</div>
                            </td>
                        </tr></table></div>
                        <div class="rodape">Cartão de acesso pessoal e intransmissível · Grupo FEM</div>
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
