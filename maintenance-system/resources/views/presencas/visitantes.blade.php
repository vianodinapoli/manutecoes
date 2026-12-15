<x-app-layout>
<div class="pr-wrap">
    @include('presencas._topo', [
        'titulo' => 'Visitantes',
        'sub'    => 'Cartões de visitante numa sequência. O porteiro lê um cartão livre no tablet, preenche os dados e a pessoa visitada é avisada. Ao sair, o cartão volta a ficar livre.',
        'accoes' => $cartoes->isNotEmpty() ? '<a class="pr-btn" target="_blank" href="' . route('presencas.visitantes.pdf') . '"><i class="bi bi-printer"></i>Imprimir cartões</a>' : '',
    ])

    @php $livres = $cartoes->filter(fn ($c) => ! $c->visitaActual)->count(); @endphp
    <div class="pr-resumo">
        <div class="pr-num"><div class="pr-num-ic" style="background:#ecfdf5;color:#047857"><i class="bi bi-person-walking"></i></div><div><b>{{ $noRecinto->count() }}</b><span>no recinto agora</span></div></div>
        <div class="pr-num"><div class="pr-num-ic" style="background:#eff6ff;color:#1d4ed8"><i class="bi bi-person-vcard"></i></div><div><b>{{ $livres }} / {{ $cartoes->count() }}</b><span>cartões livres</span></div></div>
        <div class="pr-num"><div class="pr-num-ic" style="background:#f5f3ff;color:#6d28d9"><i class="bi bi-calendar-day"></i></div><div><b>{{ $doDia->count() }}</b><span>visitas em {{ $dia->format('d/m') }}</span></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="pr-card mb-3">
                <div class="p-3 pb-2 fw-bold">No recinto agora</div>
                @if($noRecinto->isEmpty())
                    <div class="pr-vazio">Nenhum visitante no recinto.</div>
                @else
                <table class="pr-tab">
                    <thead><tr><th>Cartão</th><th>Visitante</th><th>Vem falar com</th><th>Viatura</th><th>Entrou</th><th></th></tr></thead>
                    <tbody>
                    @foreach($noRecinto as $v)
                        <tr>
                            <td style="white-space:nowrap"><span class="pr-mat">{{ $v->cartao_codigo }}</span></td>
                            <td><div class="pr-nome">{{ $v->nome }}</div><div class="pr-sub">{{ $v->motivo }}</div></td>
                            <td>{{ $v->visitado?->name ?? '—' }}</td>
                            <td>@include('presencas._visita_viatura')</td>
                            <td>{{ $v->entrada_em->setTimezone(\App\Services\Presencas::TZ)->format('H:i') }} <span class="pr-sub">há {{ $v->duracao() }}</span></td>
                            <td class="text-end">
                                <form method="post" action="{{ route('presencas.visitantes.saida', $v) }}" onsubmit="return confirm('Registar a saída de {{ e($v->nome) }} e libertar o cartão {{ $v->cartao_codigo }}?')">
                                    @csrf<button class="pr-btn" style="padding:5px 10px"><i class="bi bi-box-arrow-right"></i>Saída</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>

            <div class="pr-card">
                <form class="p-3 pb-2 d-flex justify-content-between align-items-center gap-2" method="get">
                    <span class="fw-bold">Visitas do dia</span>
                    <input type="date" name="dia" value="{{ $dia->format('Y-m-d') }}" class="form-control form-control-sm" style="max-width:170px" onchange="this.form.submit()">
                </form>
                @if($doDia->isEmpty())
                    <div class="pr-vazio">Sem visitas neste dia.</div>
                @else
                <table class="pr-tab">
                    <thead><tr><th>Cartão</th><th>Visitante</th><th>Falou com</th><th>Viatura</th><th>Entrada</th><th>Saída</th><th>Porteiro</th></tr></thead>
                    <tbody>
                    @foreach($doDia as $v)
                        <tr>
                            <td style="white-space:nowrap"><span class="pr-mat">{{ $v->cartao_codigo }}</span></td>
                            <td><div class="pr-nome">{{ $v->nome }}</div><div class="pr-sub">{{ $v->motivo }}</div></td>
                            <td>{{ $v->visitado?->name ?? '—' }}@if($v->visitado_id)<div class="pr-sub">{{ $v->avisos_enviados ? 'avisado' : 'sem notificações no telemóvel' }}</div>@endif</td>
                            <td>@include('presencas._visita_viatura')</td>
                            <td>{{ $v->entrada_em->setTimezone(\App\Services\Presencas::TZ)->format('H:i') }}</td>
                            <td>@if($v->saida_em){{ $v->saida_em->setTimezone(\App\Services\Presencas::TZ)->format('H:i') }} <span class="pr-sub">{{ $v->duracao() }}</span>@else<span class="pr-chip verde">no recinto</span>@endif</td>
                            <td class="pr-sub">{{ $v->entradaPor?->name }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            <div class="pr-card p-3 mb-3">
                <div class="fw-bold mb-1">Criar cartões</div>
                <p class="pr-sub mb-2">Continuam a sequência{{ $cartoes->isNotEmpty() ? ' a seguir a ' . $cartoes->last()->codigo : ' a partir de VIS-0001' }}.</p>
                <form method="post" action="{{ route('presencas.visitantes.gerar') }}" class="d-flex gap-2 pr-form">
                    @csrf
                    <input type="number" name="quantidade" min="1" max="200" value="10" class="form-control" style="max-width:110px">
                    <button class="pr-btn azul"><i class="bi bi-plus-lg"></i>Criar</button>
                </form>
            </div>

            <div class="pr-card p-3">
                <div class="fw-bold mb-2">Cartões</div>
                @if($cartoes->isEmpty())
                    <div class="pr-vazio" style="padding:16px">Ainda não há cartões de visitante.</div>
                @else
                <div class="d-flex flex-wrap gap-1">
                    @foreach($cartoes as $c)
                        <span class="pr-chip {{ $c->visitaActual ? 'laranja' : 'cinza' }}" title="{{ $c->visitaActual ? 'Com ' . $c->visitaActual->nome : 'Livre' }}">{{ $c->codigo }}</span>
                    @endforeach
                </div>
                <p class="pr-sub mt-2 mb-0">Cinzento: livre · Laranja: com um visitante.</p>
                @endif
            </div>
        </div>
    </div>
</div>
</x-app-layout>
