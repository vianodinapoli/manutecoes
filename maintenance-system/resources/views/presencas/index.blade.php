@php
    $conta = $linhas->countBy('estado');
    $atrasados = $linhas->where('atrasado', true)->count();
    $filtro = request('estado');
    $iniciais = fn ($n) => collect(preg_split('/\s+/', trim($n)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    $mostrar = $filtro ? $linhas->filter(fn ($l) => $filtro === 'atrasado' ? $l['atrasado'] : $l['estado'] === $filtro) : $linhas;
    $q = fn ($extra) => route('presencas.index', array_filter(['empresa' => $empresaId] + $extra));
@endphp
<x-app-layout>
<div class="pr-wrap">
    @include('presencas._topo', [
        'titulo' => 'Hoje, ' . $hoje->locale('pt')->translatedFormat('l, d \d\e F'),
        'sub'    => 'Quem picou o cartão hoje. Actualiza sozinha a cada minuto.',
    ])

    <div class="pr-resumo">
        <a class="pr-num" href="{{ $q(['estado' => 'presente']) }}"><div class="pr-num-ic" style="background:#ecfdf5;color:#059669;"><i class="bi bi-person-check-fill"></i></div><div><b>{{ $conta['presente'] ?? 0 }}</b><span>Presentes agora</span></div></a>
        <a class="pr-num" href="{{ $q(['estado' => 'atrasado']) }}"><div class="pr-num-ic" style="background:#fff7ed;color:#ea580c;"><i class="bi bi-alarm-fill"></i></div><div><b>{{ $atrasados }}</b><span>Chegaram atrasados</span></div></a>
        <a class="pr-num" href="{{ $q(['estado' => 'saiu']) }}"><div class="pr-num-ic" style="background:#f1f5f9;color:#475569;"><i class="bi bi-box-arrow-right"></i></div><div><b>{{ $conta['saiu'] ?? 0 }}</b><span>Já saíram</span></div></a>
        <a class="pr-num" href="{{ $q(['estado' => 'por_chegar']) }}"><div class="pr-num-ic" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-person-x-fill"></i></div><div><b>{{ $conta['por_chegar'] ?? 0 }}</b><span>Ainda não chegaram</span></div></a>
        <a class="pr-num" href="{{ $q(['estado' => 'ausente']) }}"><div class="pr-num-ic" style="background:#f5f3ff;color:#7c3aed;"><i class="bi bi-umbrella-fill"></i></div><div><b>{{ $conta['ausente'] ?? 0 }}</b><span>Férias / baixa</span></div></a>
    </div>

    <div class="pr-card">
        <div class="d-flex gap-2 align-items-center flex-wrap p-3 border-bottom">
            <form method="get" class="d-flex gap-2 align-items-center">
                @if($filtro)<input type="hidden" name="estado" value="{{ $filtro }}">@endif
                <select name="empresa" class="form-select form-select-sm" style="min-width:200px" onchange="this.form.submit()">
                    <option value="">Todas as empresas</option>
                    @foreach($empresas as $e)<option value="{{ $e->id }}" @selected($empresaId === $e->id)>{{ $e->nome }} ({{ $e->codigo }})</option>@endforeach
                </select>
            </form>
            @if($filtro)<a href="{{ $q([]) }}" class="pr-btn"><i class="bi bi-x"></i>Ver todos</a>@endif
            <span class="ms-auto pr-sub">{{ $mostrar->count() }} pessoa(s)</span>
        </div>

        @if($mostrar->isEmpty())
            <div class="pr-vazio">
                @if($linhas->isEmpty())
                    Ainda não há pessoas com cartão. <a href="{{ route('presencas.pessoas') }}">Criar cartões</a>
                @else
                    Ninguém neste estado.
                @endif
            </div>
        @else
        <div class="table-responsive">
        <table class="pr-tab">
            <thead><tr><th>Pessoa</th><th>Empresa</th><th>Estado</th><th>Entrada</th><th>Saída</th><th>Viatura</th><th class="text-end">Marcar na central</th></tr></thead>
            <tbody>
            @foreach($mostrar as $l)
                @php $p = $l['p']; $r = $l['r']; @endphp
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            @if($p->foto_path)<img src="{{ $p->fotoUrl() }}" class="pr-av" alt="">@else<span class="pr-av">{{ $iniciais($p->nome) }}</span>@endif
                            <div><a class="pr-nome" href="{{ route('presencas.pessoas.ficha', $p) }}">{{ $p->nome }}</a>
                                <div class="pr-sub">{{ \App\Models\PresencaPessoa::TIPOS[$p->tipo] }}{{ $p->funcao ? ' · ' . $p->funcao : '' }} · {{ $p->cartao_codigo }}</div></div>
                        </div>
                    </td>
                    <td>{{ $p->empresa->nome }}</td>
                    <td>
                        @switch($l['estado'])
                            @case('presente')<span class="pr-chip verde"><i class="bi bi-circle-fill" style="font-size:.45rem"></i>Presente</span>@break
                            @case('saiu')<span class="pr-chip cinza">Saiu</span>@break
                            @case('ausente')<span class="pr-chip roxo">{{ \App\Models\PresencaAusencia::TIPOS[$l['a']->tipo] }}</span>@break
                            @case('folga')<span class="pr-chip cinza">Folga</span>@break
                            @default<span class="pr-chip vermelho">Ainda não chegou</span>
                        @endswitch
                        @if($l['atrasado'])<span class="pr-chip laranja">Atraso {{ $r->atraso_min }} min</span>@endif
                        @if($r && $r->meio_dia)<span class="pr-chip azul">Entrou a meio do dia</span>@endif
                    </td>
                    <td>{{ $r?->entrada_em?->setTimezone('Africa/Maputo')->format('H:i') ?? '-' }} <span class="pr-sub">/ {{ $p->horaEntrada() }}</span></td>
                    <td>{{ $r?->saida_em?->setTimezone('Africa/Maputo')->format('H:i') ?? '-' }}</td>
                    <td>
                        @if($r?->viatura)<span class="pr-mat">{{ $r->viatura->matricula }}</span>@if($r->outra_viatura) <span class="pr-chip laranja">outra</span>@endif
                        @elseif($p->viatura)<span class="pr-sub">{{ $p->viatura->matricula }}</span>
                        @else - @endif
                    </td>
                    <td class="text-end">
                        @if(in_array($l['estado'], ['por_chegar', 'presente', 'folga', 'ausente'], true))
                        <form method="post" action="{{ route('presencas.pessoas.registar', $p) }}" class="d-inline">
                            @csrf
                            <button class="pr-btn" style="padding:5px 10px"
                                    data-premir="{{ $l['estado'] === 'presente' ? 'Marcar a saída de ' . $p->nome . ' agora?' : 'Marcar a entrada de ' . $p->nome . ' agora?' }}" data-premir-tipo="info" data-premir-botao="Marcar">{{ $l['estado'] === 'presente' ? 'Saída' : 'Entrada' }}</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
</div>
<script>setTimeout(function () { if (!document.querySelector('.modal.show')) location.reload(); }, 60000);</script>
</x-app-layout>
