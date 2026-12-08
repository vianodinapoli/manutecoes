@php
    $test = array_pad($t->testemunhas ?? [], 2, null);
    $viatura = $registo?->viatura?->matricula ?? $p->viatura?->matricula;
@endphp
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 18mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #0f172a; line-height: 1.45; }
    .cab { width: 100%; border-collapse: collapse; border-bottom: 0.6mm solid #b91c1c; padding-bottom: 3mm; }
    h1 { font-size: 14pt; margin: 0; }
    .sub { color: #64748b; font-size: 8.5pt; }
    .num { font-size: 8.5pt; color: #64748b; text-align: right; }
    h2 { font-size: 10pt; margin: 5mm 0 2mm; text-transform: uppercase; letter-spacing: .5pt; color: #475569; }
    table.dados { width: 100%; border-collapse: collapse; }
    .dados td { padding: 1.6mm 2mm; border: 0.2mm solid #e2e8f0; }
    .dados td.l { width: 38%; background: #f8fafc; color: #475569; font-size: 8.5pt; }
    .resultado { margin-top: 4mm; border: 0.6mm solid #dc2626; background: #fef2f2; padding: 4mm; text-align: center; }
    .resultado b { font-size: 20pt; color: #b91c1c; }
    .texto { margin-top: 5mm; text-align: justify; }
    .linhas { border-bottom: 0.2mm solid #94a3b8; height: 7mm; }
    table.ass { width: 100%; border-collapse: collapse; margin-top: 6mm; }
    .ass td { width: 25%; padding: 0 2mm; vertical-align: bottom; text-align: center; font-size: 8.5pt; }
    .ass .traco { border-top: 0.3mm solid #0f172a; padding-top: 1.5mm; margin-top: 13mm; }
    .rod { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7pt; color: #94a3b8; text-align: center; }
</style>
</head>
<body>
<table class="cab"><tr>
    <td>@if($logo)<img src="{{ $logo }}" style="height:13mm">@endif</td>
    <td style="padding-left:4mm">
        <h1>Auto de ocorrência — teste de álcool</h1>
        <div class="sub">Grupo FEM · Controlo de acesso e segurança</div>
    </td>
    <td class="num">N.º {{ str_pad($t->id, 5, '0', STR_PAD_LEFT) }}<br>{{ $em->format('d/m/Y H:i') }}</td>
</tr></table>

<h2>Pessoa testada</h2>
<table class="dados">
    <tr><td class="l">Nome</td><td><b>{{ $p->nome }}</b></td></tr>
    <tr><td class="l">Empresa</td><td>{{ $p->empresa->nome }}</td></tr>
    <tr><td class="l">Tipo / função</td><td>{{ \App\Models\PresencaPessoa::TIPOS[$p->tipo] }}{{ $p->funcao ? ' · ' . $p->funcao : '' }}</td></tr>
    <tr><td class="l">Cartão de acesso</td><td>{{ $p->cartao_codigo }}</td></tr>
    <tr><td class="l">Viatura</td><td>{{ $viatura ?: '—' }}</td></tr>
    @if($registo?->entrada_em)<tr><td class="l">Entrada nesse dia</td><td>{{ $registo->entrada_em->copy()->setTimezone('Africa/Maputo')->format('H:i') }}</td></tr>@endif
</table>

<h2>Resultado</h2>
<div class="resultado">
    <b>{{ number_format($t->valor, 2, ',', '') }} g/L</b><br>
    {{ $t->positivo ? 'POSITIVO (igual ou acima de ' . number_format(\App\Models\PresencaBafometro::LIMITE, 2, ',', '') . ' g/L)' : 'Negativo' }}
</div>
<table class="dados" style="margin-top:3mm">
    <tr><td class="l">Data e hora do teste</td><td>{{ $em->format('d/m/Y \à\s H:i') }}</td></tr>
    <tr><td class="l">Teste feito por</td><td>{{ $t->feitoPor?->name ?? '—' }}</td></tr>
</table>

<h2>Observações</h2>
@if($t->observacoes)
    <div>{{ $t->observacoes }}</div>
@else
    <div class="linhas"></div><div class="linhas"></div><div class="linhas"></div>
@endif

<div class="texto">
    Os abaixo assinados declaram que estiveram presentes no teste de álcool acima descrito, feito com o
    aparelho de medição da empresa, e que o resultado registado é o que o aparelho mostrou.
    A pessoa testada declara ter tomado conhecimento do resultado.
</div>

<table class="ass"><tr>
    <td><div class="traco">{{ $p->nome }}<br><span style="color:#64748b">Pessoa testada</span></div></td>
    <td><div class="traco">{{ $test[0] ?: 'Nome: ________________' }}<br><span style="color:#64748b">Testemunha 1</span></div></td>
    <td><div class="traco">{{ $test[1] ?: 'Nome: ________________' }}<br><span style="color:#64748b">Testemunha 2</span></div></td>
    <td><div class="traco">{{ $t->feitoPor?->name ?? 'Responsável' }}<br><span style="color:#64748b">Responsável pelo teste</span></div></td>
</tr></table>

<div class="rod">Depois de assinado, faça o scan e anexe-o na ficha da pessoa (Presenças → Pessoas → {{ $p->nome }}).</div>
</body>
</html>
