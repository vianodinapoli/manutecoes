@php
    $tz = 'Africa/Maputo';
    $t = $linha['tot'];
    $iniciais = collect(preg_split('/\s+/', trim($p->nome)))->filter()->take(2)->map(fn ($x) => mb_strtoupper(mb_substr($x, 0, 1)))->implode('');
@endphp
<x-app-layout>
<div class="pr-wrap">
    @include('presencas._topo', [
        'titulo' => $p->nome,
        'sub'    => \App\Models\PresencaPessoa::TIPOS[$p->tipo] . ' · ' . $p->empresa->nome . ' · cartão ' . $p->cartao_codigo . ($p->activo ? '' : ' (desactivado)'),
        'accoes' => '<a class="pr-btn" target="_blank" href="' . route('presencas.cartoes', ['ids' => $p->id]) . '"><i class="bi bi-printer"></i>Imprimir cartão</a>'
            . '<button type="button" class="pr-btn verm" onclick="bootstrap.Modal.getOrCreateInstance(document.getElementById(\'mBaf\')).show()"><i class="bi bi-cup-straw"></i>Teste de bafómetro</button>',
    ])

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="pr-card p-3 mb-3">
                <div class="d-flex gap-3 align-items-center mb-3">
                    @if($p->foto_path)<img src="{{ $p->fotoUrl() }}" style="width:72px;height:72px;border-radius:14px;object-fit:cover">@else<span class="pr-av" style="width:72px;height:72px;border-radius:14px;font-size:1.3rem">{{ $iniciais }}</span>@endif
                    <div><div class="pr-nome" style="font-size:1.05rem">{{ $p->nome }}</div><div class="pr-sub">{{ $p->funcao ?: '—' }}</div></div>
                </div>
                <table class="pr-tab">
                    <tr><td class="pr-sub">Horário</td><td>{{ $p->horaEntrada() }}–{{ $p->horaSaida() }} @if($p->hora_entrada || $p->hora_saida)<span class="pr-chip azul">próprio</span>@endif</td></tr>
                    <tr><td class="pr-sub">Telefone</td><td>{{ $p->telefone ?: '—' }}</td></tr>
                    <tr><td class="pr-sub">Viatura habitual</td><td>{!! $p->viatura ? '<span class="pr-mat">' . e($p->viatura->matricula) . '</span>' : '—' !!}</td></tr>
                    @if($p->motorista)
                        <tr><td class="pr-sub">Carta</td><td>{{ $p->motorista->carta_conducao ?: '—' }} @if($p->motorista->carta_validade)<span class="pr-sub">até {{ $p->motorista->carta_validade->format('d/m/Y') }}</span>@endif</td></tr>
                        <tr><td class="pr-sub">Passaporte</td><td>{{ $p->motorista->passaporte_numero ?: '—' }} @if($p->motorista->passaporte_validade)<span class="pr-sub">até {{ $p->motorista->passaporte_validade->format('d/m/Y') }}</span>@endif</td></tr>
                    @endif
                    @if($p->notas)<tr><td class="pr-sub">Notas</td><td>{{ $p->notas }}</td></tr>@endif
                </table>
            </div>

            <div class="pr-card mb-3">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center"><b>Férias e baixas</b>
                    <button type="button" class="pr-btn" style="padding:4px 10px" onclick="bootstrap.Modal.getOrCreateInstance(document.getElementById('mAus')).show()"><i class="bi bi-plus"></i>Marcar</button></div>
                @forelse($p->ausencias->sortByDesc('de') as $a)
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom" style="font-size:.8rem">
                        <div><span class="pr-chip roxo">{{ \App\Models\PresencaAusencia::TIPOS[$a->tipo] }}</span> {{ $a->de->format('d/m/Y') }} – {{ $a->ate->format('d/m/Y') }}
                            @if($a->nota)<div class="pr-sub">{{ $a->nota }}</div>@endif</div>
                        <form method="post" action="{{ route('presencas.ausencias.destroy', $a) }}">@csrf @method('DELETE')
                            <button class="pr-btn" style="padding:3px 8px" data-premir="Apagar esta ausência?" data-premir-tipo="perigo"><i class="bi bi-trash"></i></button></form>
                    </div>
                @empty
                    <div class="pr-vazio" style="padding:18px">Sem férias nem baixas.</div>
                @endforelse
            </div>

            <div class="pr-card">
                <div class="p-3 border-bottom"><b>Testes de bafómetro</b></div>
                @forelse($p->bafometros->sortByDesc('em') as $b)
                    <div class="px-3 py-2 border-bottom" style="font-size:.8rem">
                        <div class="d-flex justify-content-between">
                            <span>{{ $b->em->setTimezone($tz)->format('d/m/Y H:i') }}</span>
                            <span class="pr-chip {{ $b->positivo ? 'vermelho' : 'verde' }}">{{ number_format($b->valor, 2, ',', '') }} g/L · {{ $b->positivo ? 'POSITIVO' : 'negativo' }}</span>
                        </div>
                        @if($b->positivo)
                            <div class="d-flex gap-2 mt-2 flex-wrap align-items-center">
                                <a class="pr-btn" style="padding:4px 10px" target="_blank" href="{{ route('presencas.bafometro.auto', $b) }}"><i class="bi bi-printer"></i>Auto</a>
                                @if($b->documento_path)
                                    <a class="pr-btn" style="padding:4px 10px" target="_blank" href="{{ route('presencas.bafometro.ver-documento', $b) }}"><i class="bi bi-paperclip"></i>Auto assinado</a>
                                @endif
                                <form method="post" enctype="multipart/form-data" action="{{ route('presencas.bafometro.documento', $b) }}" class="d-flex gap-1">@csrf
                                    <input type="file" name="documento" accept="application/pdf,image/*" class="form-control form-control-sm" style="max-width:170px" required>
                                    <button class="pr-btn azul" style="padding:4px 10px">{{ $b->documento_path ? 'Substituir' : 'Anexar' }}</button>
                                </form>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="pr-vazio" style="padding:18px">Sem testes.</div>
                @endforelse
            </div>
        </div>

        <div class="col-lg-8">
            <div class="pr-card mb-3">
                <div class="p-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <b>{{ ucfirst($mes->locale('pt')->translatedFormat('F \d\e Y')) }}</b>
                    <div class="d-flex gap-1">
                        <a class="pr-btn" style="padding:4px 10px" href="{{ route('presencas.pessoas.ficha', [$p, 'mes' => $mes->copy()->subMonth()->format('Y-m')]) }}"><i class="bi bi-chevron-left"></i></a>
                        <a class="pr-btn" style="padding:4px 10px" href="{{ route('presencas.pessoas.ficha', [$p, 'mes' => $mes->copy()->addMonth()->format('Y-m')]) }}"><i class="bi bi-chevron-right"></i></a>
                    </div>
                </div>
                <div class="pr-resumo p-3 mb-0">
                    <div class="pr-num"><div><b>{{ $t['presentes'] }}</b><span>Dias presente</span></div></div>
                    <div class="pr-num"><div><b style="color:#ea580c">{{ $t['atrasos'] }}</b><span>Atrasos ({{ $t['min_atraso'] }} min)</span></div></div>
                    <div class="pr-num"><div><b style="color:#dc2626">{{ $t['faltas'] }}</b><span>Faltas</span></div></div>
                    <div class="pr-num"><div><b style="color:#7c3aed">{{ $t['ausencias'] }}</b><span>Férias / baixa</span></div></div>
                    <div class="pr-num"><div><b style="color:#16a34a">{{ $t['media_cedo'] }}′</b><span>Média antes da hora</span></div></div>
                </div>
                <div class="d-flex flex-wrap gap-1 px-3 pb-3">
                    @foreach($linha['dias'] as $k => $c)
                        @php
                            $d = \Carbon\Carbon::parse($k);
                            [$s, $bg, $cor] = match ($c['estado']) {
                                'ok' => ['<i class="bi bi-check-lg"></i>', '#ecfdf5', '#16a34a'], 'atraso' => ['<i class="bi bi-check-lg"></i>', '#fff7ed', '#ea580c'], 'meio_dia' => ['½', '#eff6ff', '#2563eb'],
                                'falta' => ['<i class="bi bi-x-lg"></i>', '#fef2f2', '#dc2626'], 'ausencia' => [e($c['letra']), '#f5f3ff', '#7c3aed'], default => ['', '#f8fafc', '#cbd5e1'],
                            };
                        @endphp
                        <div title="{{ $c['entrada'] ? $c['entrada'] . ($c['saida'] ? '–' . $c['saida'] : '') : '' }}{{ $c['nota'] ? ' · ' . $c['nota'] : '' }}"
                             style="width:44px;border-radius:8px;background:{{ $bg }};text-align:center;padding:4px 0;font-size:.66rem;color:#64748b;{{ $c['nota'] ? 'box-shadow:inset 0 0 0 2px #7dd3fc;' : '' }}">
                            {{ $d->format('d') }}<div style="font-size:.95rem;font-weight:800;color:{{ $cor }};line-height:1.2">{!! $s ?: '·' !!}</div>
                            <div style="font-size:.58rem">{{ $c['entrada'] ?? '' }}</div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="pr-card">
                <div class="p-3 border-bottom"><b>Últimos registos</b> <span class="pr-sub">carregue no lápis para corrigir as horas</span></div>
                @if($registos->isEmpty())<div class="pr-vazio">Ainda não picou o cartão.</div>@else
                <div class="table-responsive">
                <table class="pr-tab">
                    <thead><tr><th>Dia</th><th>Entrada</th><th>Saída</th><th>Atraso</th><th>Viatura</th><th>Nota</th><th></th></tr></thead>
                    <tbody>
                    @foreach($registos as $r)
                        @php
                            $ent = $r->entrada_em?->setTimezone($tz); $sai = $r->saida_em?->setTimezone($tz);
                            $dadosR = ['id' => $r->id, 'dia' => $r->data->format('d/m/Y'), 'entrada' => $ent?->format('H:i'), 'saida' => $sai?->format('H:i'), 'viatura_id' => $r->viatura_id];
                        @endphp
                        <tr>
                            <td>{{ $r->data->locale('pt')->translatedFormat('D d/m') }}</td>
                            <td>{{ $ent?->format('H:i') ?? '-' }} <div class="pr-sub">{{ $r->entradaPor?->name }}</div></td>
                            <td>{{ $sai?->format('H:i') ?? '-' }} <div class="pr-sub">{{ $r->saidaPor?->name }}</div></td>
                            <td>
                                @if($r->meio_dia)<span class="pr-chip azul">meio do dia</span>
                                @elseif($r->atraso_min > ($p->empresa->tolerancia_min ?? 10))<span class="pr-chip laranja">{{ $r->atraso_min }} min</span>
                                @elseif($r->atraso_min < 0)<span class="pr-chip verde">{{ -$r->atraso_min }} min cedo</span>
                                @else<span class="pr-sub">a horas</span>@endif
                            </td>
                            <td>{!! $r->viatura ? '<span class="pr-mat">' . e($r->viatura->matricula) . '</span>' : '-' !!} @if($r->outra_viatura)<span class="pr-chip laranja">outra</span>@endif</td>
                            <td class="pr-sub" style="max-width:220px">{{ $r->nota }}</td>
                            <td><button type="button" class="pr-btn" style="padding:4px 8px" onclick="corrigir({{ \Illuminate\Support\Js::from($dadosR) }})"><i class="bi bi-pencil"></i></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Corrigir horas --}}
<div class="modal fade" id="mCorr" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content pr-form" method="post" id="fCorr">@csrf @method('PUT')
      <div class="modal-header"><h5 class="modal-title" id="cTitulo">Corrigir</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><div class="row g-3">
        <div class="col-6"><label>Entrada</label><input type="time" name="entrada" id="cEnt" class="form-control" required></div>
        <div class="col-6"><label>Saída</label><input type="time" name="saida" id="cSai" class="form-control"></div>
        <div class="col-12"><label>Viatura</label><select name="viatura_id" id="cViat" class="form-select"><option value="">—</option>@foreach($viaturas as $v)<option value="{{ $v->id }}">{{ $v->matricula }}</option>@endforeach</select></div>
        <div class="col-12"><label>Motivo da correcção</label><input name="nota" class="form-control" maxlength="400" placeholder="Ex: esqueceu-se de picar a saída"></div>
      </div></div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Cancelar</button><button class="pr-btn azul">Gravar</button></div>
    </form>
  </div>
</div>

{{-- Férias / baixa --}}
<div class="modal fade" id="mAus" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content pr-form" method="post" action="{{ route('presencas.ausencias.store') }}">@csrf
      <input type="hidden" name="pessoa_id" value="{{ $p->id }}">
      <div class="modal-header"><h5 class="modal-title">Férias, baixa ou falta justificada</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><div class="row g-3">
        <div class="col-12"><label>Tipo</label><select name="tipo" class="form-select">@foreach(\App\Models\PresencaAusencia::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div class="col-6"><label>De</label><input type="date" name="de" class="form-control" required value="{{ now($tz)->toDateString() }}"></div>
        <div class="col-6"><label>Até</label><input type="date" name="ate" class="form-control" required value="{{ now($tz)->toDateString() }}"></div>
        <div class="col-12"><label>Nota</label><input name="nota" class="form-control" maxlength="500"></div>
      </div></div>
      <div class="modal-footer"><button type="button" class="pr-btn" data-bs-dismiss="modal">Cancelar</button><button class="pr-btn azul">Gravar</button></div>
    </form>
  </div>
</div>

@include('presencas._modal_bafometro', ['pessoaFixa' => $p])

<script>
const URL_CORR = @json(route('presencas.registos.corrigir', '__ID__'));
function corrigir(r) {
    document.getElementById('fCorr').action = URL_CORR.replace('__ID__', r.id);
    document.getElementById('cTitulo').textContent = 'Corrigir ' + r.dia;
    document.getElementById('cEnt').value = r.entrada || '';
    document.getElementById('cSai').value = r.saida || '';
    document.getElementById('cViat').value = r.viatura_id || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('mCorr')).show();
}
</script>
</x-app-layout>
