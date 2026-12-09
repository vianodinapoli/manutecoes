@php
    $notas = [];
    foreach ($mapa['linhas'] as $l) {
        foreach ($l['dias'] as $k => $c) {
            if ($c['nota']) { $notas[] = ['n' => count($notas) + 1, 'pessoa' => $l['pessoa']->nome, 'dia' => \Carbon\Carbon::parse($k)->format('d/m'), 'nota' => $c['nota'], 'chave' => $l['pessoa']->id . $k]; }
        }
    }
    $numNota = collect($notas)->pluck('n', 'chave');
@endphp
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 10mm 8mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 7pt; color: #0f172a; }
    .cab { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
    .cab h1 { font-size: 13pt; margin: 0; }
    .cab .sub { color: #64748b; font-size: 7.5pt; }
    table.mp { width: 100%; border-collapse: collapse; }
    .mp th, .mp td { border: 0.2mm solid #e2e8f0; text-align: center; padding: 1mm 0; }
    .mp th { background: #f1f5f9; font-size: 6pt; color: #475569; }
    .mp th.fds { color: #cbd5e1; }
    .mp td.nm { text-align: left; padding: 1mm 1.5mm; white-space: nowrap; font-size: 6.8pt; }
    .mp td.nm small { color: #64748b; font-size: 5.6pt; }
    .ok { color: #16a34a; font-weight: bold; } .atraso { color: #ea580c; background: #fff7ed; font-weight: bold; }
    .meio { color: #2563eb; background: #eff6ff; font-weight: bold; } .falta { color: #dc2626; background: #fef2f2; font-weight: bold; }
    .aus { color: #7c3aed; background: #f5f3ff; font-weight: bold; } .folga { background: #f8fafc; }
    sup { color: #0284c7; font-size: 5pt; }
    .tot { font-weight: bold; font-size: 6.5pt; }
    .leg { margin-top: 2mm; color: #64748b; font-size: 6.3pt; }
    .bloco { width: 100%; border-collapse: collapse; margin-top: 4mm; }
    .bloco td { vertical-align: top; width: 33%; padding-right: 4mm; }
    .bloco h3 { font-size: 8pt; margin: 0 0 1.5mm; border-bottom: 0.3mm solid #e2e8f0; padding-bottom: 1mm; }
    .rk { width: 100%; border-collapse: collapse; }
    .rk td { padding: .6mm 0; font-size: 6.8pt; border-bottom: 0.2mm solid #f1f5f9; }
</style>
</head>
<body>
<table class="cab"><tr>
    <td>
        <h1>Presenças · {{ ucfirst($mes->locale('pt')->translatedFormat('F \d\e Y')) }}</h1>
        <div class="sub">{{ $empresa?->nome ?? 'Todas as empresas' }}{{ $tipo ? ' · ' . \App\Models\PresencaPessoa::TIPOS[$tipo] . 's' : '' }} · gerado em {{ now('Africa/Maputo')->format('d/m/Y H:i') }}</div>
    </td>
    <td style="text-align:right">@if($logo)<img src="{{ $logo }}" style="height:11mm">@endif</td>
</tr></table>

<table class="mp">
    <thead><tr>
        <th style="text-align:left; padding-left:1.5mm">Pessoa</th>
        @foreach($mapa['dias'] as $d)<th class="{{ $d->isWeekend() ? 'fds' : '' }}">{{ $d->format('d') }}</th>@endforeach
        <th>Pres.</th><th>Atr.</th><th>Min.</th><th>Falt.</th><th>Aus.</th>
    </tr></thead>
    <tbody>
    @foreach($mapa['linhas'] as $l)
        <tr>
            <td class="nm">{{ $l['pessoa']->nome }} <small>{{ $l['pessoa']->empresa->codigo }}</small></td>
            @foreach($l['dias'] as $k => $c)
                @php
                    [$s, $cls] = match ($c['estado']) {
                        'ok' => [\App\Support\Icone::img('check', '#16a34a', 9), 'ok'], 'atraso' => [\App\Support\Icone::img('check', '#ea580c', 9), 'atraso'], 'meio_dia' => [e('½'), 'meio'],
                        'falta' => [\App\Support\Icone::img('x', '#dc2626', 9), 'falta'], 'ausencia' => [e($c['letra']), 'aus'], 'folga' => ['', 'folga'], default => ['', ''],
                    };
                    $n = $numNota[$l['pessoa']->id . $k] ?? null;
                @endphp
                <td class="{{ $cls }}">{!! $s !!}@if($n)<sup>{{ $n }}</sup>@endif</td>
            @endforeach
            <td class="tot">{{ $l['tot']['presentes'] }}</td>
            <td class="tot" style="color:#ea580c">{{ $l['tot']['atrasos'] }}</td>
            <td class="tot" style="color:#ea580c">{{ $l['tot']['min_atraso'] }}</td>
            <td class="tot" style="color:#dc2626">{{ $l['tot']['faltas'] }}</td>
            <td class="tot" style="color:#7c3aed">{{ $l['tot']['ausencias'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<div class="leg">{!! \App\Support\Icone::img('check', '#16a34a', 9) !!} presente · {!! \App\Support\Icone::img('check', '#ea580c', 9) !!} atrasado · ½ entrou a meio do dia · {!! \App\Support\Icone::img('x', '#dc2626', 9) !!} falta · F férias · B baixa · J falta justificada · número pequeno = nota do administrador (em baixo)</div>

<table class="bloco"><tr>
    <td>
        <h3>Quem mais se atrasa</h3>
        @if($atrasam->isEmpty())<div style="color:#94a3b8">Ninguém se atrasou.</div>@else
        <table class="rk">@foreach($atrasam as $i => $l)<tr><td>{{ $i + 1 }}. {{ $l['pessoa']->nome }}</td><td style="text-align:right; color:#ea580c"><b>{{ $l['tot']['atrasos'] }}×</b> · {{ $l['tot']['min_atraso'] }} min</td></tr>@endforeach</table>
        @endif
    </td>
    <td>
        <h3>Quem chega sempre cedo</h3>
        @if($cedo->isEmpty())<div style="color:#94a3b8">Sem dados suficientes (3 dias cedo, sem atrasos).</div>@else
        <table class="rk">@foreach($cedo as $i => $l)<tr><td>{{ $i + 1 }}. {{ $l['pessoa']->nome }}</td><td style="text-align:right; color:#16a34a">média {{ $l['tot']['media_cedo'] }} min antes</td></tr>@endforeach</table>
        @endif
    </td>
    <td>
        <h3>Notas do administrador</h3>
        @if(empty($notas))<div style="color:#94a3b8">Sem notas.</div>@else
        <table class="rk">@foreach($notas as $n)<tr><td><sup>{{ $n['n'] }}</sup> <b>{{ $n['pessoa'] }}</b>, {{ $n['dia'] }}: {{ $n['nota'] }}</td></tr>@endforeach</table>
        @endif
    </td>
</tr></table>
</body>
</html>
