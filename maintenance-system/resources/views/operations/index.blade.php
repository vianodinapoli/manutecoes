<x-app-layout>
<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">

<style>
    /* ── Cabeçalho ───────────────────────────────────────── */
    .page-title{font-size:clamp(1rem,1.8vw,1.1rem);font-weight:700;color:#1e293b;margin:0}
    .page-sub{font-size:.74rem;color:#64748b;margin:2px 0 0}
    .btn-op{border-radius:8px;font-weight:600;font-size:.78rem;padding:.4rem .8rem;min-height:36px;
            display:inline-flex;align-items:center;justify-content:center;gap:.35rem}

    /* ── Cartões ─────────────────────────────────────────── */
    .op-card{position:relative;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;
             height:100%;display:flex;flex-direction:column;
             transition:box-shadow .15s,transform .15s}
    .op-card:hover{box-shadow:0 8px 22px rgba(15,23,42,.09);transform:translateY(-1px)}
    .op-card.planned{border-style:dashed;background:#fbfcfe}
    .op-card.alert-warn{border:2px solid #f59e0b;background:#fffbeb}
    .op-card.alert-danger{border:2px solid #dc3545;background:#fef2f2}
    /* Conferência: cartão com borda azul e tira no topo; aviso no topo da página */
    .op-card.conf-em{border:2px solid #3b82f6;background:#f5f9ff}
    .conf-tira{display:flex;align-items:center;gap:7px;margin:-14px -16px 12px;padding:8px 16px;border-radius:10px 10px 0 0;font-size:.76rem;font-weight:700}
    .conf-tira-azul{background:#2563eb;color:#fff}
    .conf-tira-verde{background:#e6f4ec;color:#146c43}
    .conf-tira small{font-weight:500;opacity:.9}
    .conf-ponto{width:8px;height:8px;border-radius:50%;background:#fff;animation:conf-pisca 1.4s infinite}
    @keyframes conf-pisca{0%,100%{opacity:1}50%{opacity:.25}}
    .conf-aviso{display:flex;align-items:center;gap:12px;background:#eaf2ff;border:1px solid #b6d0fb;color:#0b4fb3;border-radius:12px;padding:12px 16px;margin-bottom:16px}
    .conf-aviso .bi{font-size:1.5rem}
    .conf-aviso a{color:#0b4fb3;font-weight:700}
    .op-navio{font-size:.92rem;font-weight:800;color:#1e293b;line-height:1.25;text-decoration:none;word-break:break-word}
    .op-navio:hover{color:#0d6efd}
    .op-empresa{font-size:.74rem;color:#64748b}
    .op-ref{font-size:.7rem;color:#64748b;display:flex;flex-wrap:wrap;gap:3px 12px}
    .op-ref b{color:#334155;font-weight:600}
    .op-ref i{color:#94a3b8;margin-right:3px}

    .op-bar{height:8px;border-radius:6px;background:#eef1f5;overflow:hidden;margin:10px 0 5px}
    .op-bar>div{height:100%;border-radius:6px;background:linear-gradient(90deg,#1a56db,#0dcaf0);transition:width .4s}
    .op-bar.done>div{background:#198754}
    .op-nums{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:.72rem;color:#64748b}

    .op-chip{display:inline-flex;align-items:center;gap:4px;border-radius:20px;padding:3px 9px;
             font-size:.68rem;font-weight:600;white-space:nowrap}
    .chip-transit{background:#e0f7fc;color:#0a8aa5}
    .chip-ok{background:#e6f4ec;color:#157347}
    .chip-plan{background:#fff3cd;color:#7a5c00}
    .chip-warn{background:#fef3c7;color:#b45309}
    .chip-danger{background:#fee2e2;color:#b91c1c}
    .chip-danger.pulse{animation:pulse-red 1.4s infinite}
    @keyframes pulse-red{0%,100%{opacity:1}50%{opacity:.55}}

    .prod-chip{display:inline-block;background:#eef2ff;color:#3b4cca;border-radius:6px;
               font-size:.68rem;font-weight:600;padding:2px 7px;margin:3px 4px 0 0}

    .op-foot{display:flex;justify-content:space-between;align-items:center;gap:8px;
             margin-top:auto;padding-top:10px}
    .op-open{font-size:.76rem;font-weight:600;color:#0d6efd;display:inline-flex;align-items:center;gap:5px}
    .op-del{position:relative;z-index:2;margin:0}
    /* ── Arquivadas ── */
    .arq-titulo{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:28px 0 10px}
    .arq-titulo h2{font-size:.95rem;font-weight:700;color:#475569;margin:0;display:flex;align-items:center;gap:8px}
    .arq-titulo a{font-size:.76rem;font-weight:600;color:#0d6efd;text-decoration:none}
    .arq-card{background:#fff;border-color:#e2e8f0}
    .arq-topo{display:flex;justify-content:space-between;align-items:center;gap:8px;margin:-14px -16px 12px;padding:7px 16px;
              background:#f8fafc;border-bottom:1px solid #eef1f5;border-radius:12px 12px 0 0;font-size:.7rem;font-weight:600;color:#64748b}
    .arq-topo i{margin-right:5px}
    .arq-conf{color:#198754;background:#e8f5ee;border-radius:20px;padding:1px 8px}
    .arq-rot{font-size:.62rem;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:#94a3b8}
    .arq-num{font-size:1.35rem;font-weight:800;color:#0f172a;line-height:1.1}
    .arq-num small{font-size:.75rem;color:#94a3b8;font-weight:600}
    .arq-pct{font-size:.72rem;color:#64748b}
    .arq-pct b{font-size:.95rem;color:#334155}
    .arq-acoes{display:flex;flex-wrap:wrap;gap:6px;margin-top:auto;padding-top:12px}
    .arq-acoes .btn{border-radius:8px;font-size:.74rem;font-weight:600;display:inline-flex;align-items:center;gap:5px;min-height:32px}   /* acima do link que cobre o cartão */
    .op-del .btn{border-radius:8px;font-size:.74rem;font-weight:600;min-height:32px;padding:.25rem .6rem}

    /* ── Modais sem zoom ao tocar (o deslizar está em x-modais-rolar) ──────── */
    @media (max-width:767.98px){
        /* 16px evita o zoom automático do iPhone/iPad ao tocar num campo */
        .modal input,.modal select,.modal textarea{font-size:16px !important}
        .modal .modal-footer{flex-wrap:wrap}
        .modal .modal-footer .btn{flex:1 1 140px}
    }
    @media (pointer:coarse){
        .modal .btn,.modal .form-control,.modal .form-select{min-height:42px}
    }
</style>
<x-modais-rolar />

<div class="container-fluid py-3 px-3 px-md-4">

    {{-- Cabeçalho --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="page-title"><i class="bi bi-water me-2 text-primary"></i>Operações de Descarga</h1>
            <div class="page-sub">Uma operação por navio. Defina o plano antes de iniciar.</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('acesso arquivo')<a href="{{ route('operations.archive') }}" class="btn btn-outline-secondary btn-op">
                <i class="bi bi-archive"></i>Arquivo
            </a>@endcan
            <button type="button" class="btn btn-primary btn-op shadow-sm" onclick="abrirOperacaoModal()">
                <i class="bi bi-plus-lg"></i>Nova Operação
            </button>
        </div>
    </div>

    {{-- Mensagens --}}
    @if(session('success'))
        <div class="alert alert-success d-flex align-items-center gap-2 py-2 js-auto-fechar" role="alert" style="font-size:.8rem;border-radius:10px;">
            <i class="bi bi-check-circle-fill"></i><div>{{ session('success') }}</div>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger d-flex align-items-center gap-2 py-2" role="alert" style="font-size:.8rem;border-radius:10px;">
            <i class="bi bi-exclamation-triangle-fill"></i><div>{{ session('error') }}</div>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2" role="alert" style="font-size:.8rem;border-radius:10px;">
            <div class="d-flex align-items-center gap-2 fw-semibold mb-1">
                <i class="bi bi-exclamation-triangle-fill"></i>Não foi possível guardar. Verifique:
            </div>
            <ul class="mb-0 ps-4">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Tempo real: verifica a cada 2s se houve alterações e só então recarrega a lista (rede de segurança: 60s) --}}
    <x-auto-refresh :segundos="60" :verificar="route('operations.sinal')" :verificar-segundos="2" />

    <div id="conteudo-atualizavel">
        @php $emConferencia = $operations->where('conferencia', 'em_curso'); @endphp
        @if($emConferencia->isNotEmpty())
        <div class="conf-aviso" role="status">
            <i class="bi bi-clipboard-data"></i>
            <div>
                <div class="fw-bold">Em conferência:
                    @foreach($emConferencia as $c)<a href="{{ route('operations.show', $c) }}">{{ $c->navio }}</a>@if(! $loop->last), @endif @endforeach
                </div>
                <div style="font-size:.78rem">{{ $emConferencia->count() === 1 ? 'A descarga terminou e os números estão a ser conferidos na central.' : 'As descargas terminaram e os números estão a ser conferidos na central.' }}</div>
            </div>
        </div>
        @endif
        <div class="row g-3">
            @forelse($operations as $op)
            @php
                $recebido = round(((float) $op->discharges_sum_peso_liquido) / 1000, 3);
                $esperado = (float) $op->quantidade_esperada;
                $pct = $esperado > 0 ? min(100, round($recebido / $esperado * 100, 1)) : 0;

                // Tempo do camião pendente mais antigo (porto -> balança)
                $desde = ($op->pendentes_count > 0 && $op->pendente_desde)
                    ? \Carbon\Carbon::parse($op->pendente_desde)
                    : null;
                $min = $desde ? max(0, (int) $desde->diffInMinutes(now())) : 0;
                $nivel = $desde ? ($min >= config('operacoes.atraso_vermelho_min', 80) ? 'danger' : ($min >= config('operacoes.atraso_laranja_min', 60) ? 'warn' : '')) : '';

                $chegada = $op->data_chegada ? \Carbon\Carbon::parse($op->data_chegada)->format('d/m/Y') : null;
                // Em curso não se apaga: só depois de terminada (no arquivo) ou enquanto ainda está planeada
                $podeApagar = auth()->user()->temPoderesTotais() && ! $op->isActive();
                $nCamioes = (int) $op->discharges_count;
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <div class="op-card {{ $op->isPlanned() ? 'planned' : '' }} {{ $op->conferencia === 'em_curso' ? 'conf-em' : ($nivel ? 'alert-'.$nivel : '') }}"
                     @if($desde) data-desde="{{ $desde->timestamp * 1000 }}" @endif>

                    @if($op->conferencia === 'em_curso')
                        <div class="conf-tira conf-tira-azul"><span class="conf-ponto"></span><i class="bi bi-clipboard-data"></i>Em conferência <small>· números a ser conferidos na central</small></div>
                    @elseif($op->conferencia === 'concluida')
                        <div class="conf-tira conf-tira-verde"><i class="bi bi-patch-check"></i>Conferida na central</div>
                    @endif

                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="min-w-0">
                            {{-- O link cobre o cartão inteiro (stretched-link) --}}
                            <a href="{{ route('operations.show', $op) }}" class="op-navio stretched-link">{{ $op->navio }}</a>
                            <div class="op-empresa">{{ $op->empresa }}</div>
                        </div>

                        @if($op->isPlanned())
                            <span class="op-chip chip-plan"><i class="bi bi-clipboard-check"></i>Planeada</span>
                        @elseif($op->pendentes_count > 0)
                            <span class="op-chip {{ $nivel ? 'chip-'.$nivel : 'chip-transit' }} {{ $nivel === 'danger' ? 'pulse' : '' }}" data-chip>
                                <i class="bi {{ $nivel ? 'bi-exclamation-triangle-fill' : 'bi-truck' }}"></i>
                                {{ $op->pendentes_count }} por confirmar
                                @if($desde)
                                    <i class="bi bi-clock ms-1"></i><span data-tempo>{{ intdiv($min, 60) }}h{{ str_pad($min % 60, 2, '0', STR_PAD_LEFT) }}</span>
                                @endif
                            </span>
                        @elseif($op->discharges_count > 0)
                            <span class="op-chip chip-ok"><i class="bi bi-check-circle-fill"></i>Tudo confirmado</span>
                        @else
                            <span class="op-chip chip-transit"><i class="bi bi-play-circle"></i>Em curso</span>
                        @endif
                    </div>

                    <div class="op-ref mt-2">
                        <span><i class="bi bi-file-earmark-text"></i>BL: <b>{{ $op->bl ?: '-' }}</b></span>
                        <span><i class="bi bi-receipt"></i>Factura: <b>{{ $op->factura ?: '-' }}</b></span>
                        <span><i class="bi bi-truck"></i>Camiões: <b>{{ $op->discharges_count }}</b></span>
                        @if($op->cartasNovas->isNotEmpty())<span title="Listas de camiões (DO) carregadas"><i class="bi bi-list-ol"></i>DO: <b>{{ $op->cartasNovas->map(fn ($c) => $c->do_numero . ($c->total_camioes ? ' (' . $c->total_camioes . ' na lista)' : ''))->implode(' · ') }}</b></span>@endif
                        @if($chegada)<span><i class="bi bi-calendar-event"></i><b>{{ $chegada }}</b></span>@endif
                    </div>

                    @if($op->items->isNotEmpty())
                    <div class="mt-2">
                        @foreach($op->items as $it)
                            <span class="prod-chip">
                                <i class="bi bi-box-seam me-1"></i>{{ $it->nome }}:
                                {{ rtrim(rtrim(number_format((float) $it->quantidade, 3, ',', '.'), '0'), ',') }} {{ $it->unidade_label }}
                                @if($it->unidade === 'saco' && $it->peso_unitario_kg)
                                    de {{ rtrim(rtrim(number_format((float) $it->peso_unitario_kg, 3, ',', '.'), '0'), ',') }} kg
                                @endif
                            </span>
                        @endforeach
                    </div>
                    @endif

                    <div class="op-bar {{ $pct >= 100 ? 'done' : '' }}" role="progressbar"
                         aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"
                         aria-label="Progresso da descarga de {{ $op->navio }}">
                        <div style="width:{{ $pct }}%"></div>
                    </div>
                    <div class="op-nums">
                        <span><b>{{ number_format($recebido, 1, ',', '.') }} t</b> de {{ number_format($esperado, 1, ',', '.') }} t</span>
                        <span>{{ number_format($pct, 1, ',', '.') }}% &nbsp;|&nbsp; {{ $nCamioes }} {{ $nCamioes === 1 ? 'camião' : 'camiões' }}</span>
                    </div>

                    <div class="op-foot">
                        <span class="op-open"><i class="bi bi-arrow-right-circle"></i>Abrir operação</span>

                        @if($podeApagar)
                        <form method="POST" action="{{ route('operations.destroy', $op) }}" class="op-del">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger btn-sm" aria-label="Apagar a operação {{ $op->navio }}"
                                    data-premir-codigo="Código para apagar" data-premir="{{ $nCamioes > 0 ? 'Apagar operação com camiões?' : 'Apagar esta operação?' }}"
                                    data-premir-texto="{{ $nCamioes > 0
                                        ? 'A operação do navio '.$op->navio.' tem '.$nCamioes.' '.($nCamioes === 1 ? 'camião registado' : 'camiões registados').'. Todos os camiões, pesagens e a lista de camiões (DO) serão apagados. Não dá para desfazer.'
                                        : 'A operação do navio '.$op->navio.' será apagada. Não dá para desfazer.' }}">
                                <i class="bi bi-trash3"></i><span class="ms-1">Apagar</span>
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
            @empty
            <div class="col-12">
                <div class="text-center text-muted py-5">
                    <i class="bi bi-water" style="font-size:2.2rem;"></i>
                    <div class="mt-2 fw-semibold" style="font-size:.9rem;">Ainda não há operações.</div>
                    <div class="mb-3" style="font-size:.78rem;">Crie a primeira para começar a registar camiões.</div>
                    <button type="button" class="btn btn-primary btn-op" onclick="abrirOperacaoModal()">
                        <i class="bi bi-plus-lg"></i>Nova Operação
                    </button>
                </div>
            </div>
            @endforelse
        </div>
    </div>

    {{-- Arquivadas: as mais recentes, com o resumo e os relatórios à mão --}}
    @if($arquivadas->isNotEmpty())
    <div class="arq-titulo">
        <h2><i class="bi bi-archive"></i>Operações arquivadas</h2>
        @if($maisArquivadas)
            @can('acesso arquivo')<a href="{{ route('operations.archive') }}">Ver todas no Arquivo <i class="bi bi-arrow-right"></i></a>@endcan
        @endif
    </div>
    <div class="row g-3">
        @foreach($arquivadas as $op)
        @php
            $recebido = round(((float) $op->liquido_kg) / 1000, 1);
            $esperado = (float) $op->quantidade_esperada;
            $pctReal = $esperado > 0 ? round($recebido / $esperado * 100, 1) : 0;
            $nCamioes = (int) $op->discharges_count;
        @endphp
        <div class="col-12 col-md-6 col-xl-4">
            <div class="op-card arq-card">
                <div class="arq-topo">
                    <span><i class="bi bi-archive"></i>Arquivada em {{ $op->archived_at?->timezone('Africa/Maputo')->format('d/m/Y') }}@if($op->archivedBy) · {{ $op->archivedBy->name }}@endif</span>
                    @if($op->conferencia === 'concluida')<span class="arq-conf"><i class="bi bi-patch-check"></i>Conferida</span>@endif
                </div>
                <div class="min-w-0">
                    <a href="{{ route('operations.show', $op) }}" class="op-navio">{{ $op->navio }}</a>
                    <div class="op-empresa">{{ $op->empresa }}@if($op->bl) · BL {{ $op->bl }}@endif</div>
                </div>
                <div class="d-flex justify-content-between align-items-end mt-2">
                    <div>
                        <div class="arq-rot">Recebido</div>
                        <div class="arq-num">{{ number_format($recebido, 1, ',', '.') }} <small>t</small></div>
                    </div>
                    <div class="text-end arq-pct">
                        <b class="{{ $pctReal >= 100 ? 'text-success' : '' }}">{{ number_format($pctReal, 1, ',', '.') }}%</b>
                        <div>de {{ number_format($esperado, 1, ',', '.') }} t · {{ $nCamioes }} {{ $nCamioes === 1 ? 'camião' : 'camiões' }}</div>
                    </div>
                </div>
                <div class="op-bar {{ $pctReal >= 100 ? 'done' : '' }}" aria-hidden="true"><div style="width:{{ min(100, $pctReal) }}%"></div></div>
                @if($op->items->isNotEmpty())
                <div class="mt-1">
                    @foreach($op->items as $it)<span class="prod-chip"><i class="bi bi-box-seam me-1"></i>{{ $it->nome }}</span>@endforeach
                </div>
                @endif
                <div class="arq-acoes">
                    <a href="{{ route('operations.show', $op) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i>Abrir</a>
                    <a href="{{ route('operations.report', $op) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Relatório completo: escolhe as secções ao imprimir ou exportar"><i class="bi bi-file-earmark-text"></i>Relatório</a>
                    <a href="{{ route('operations.report.cargas', $op) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cargas por transportadora e viagens por motorista e por camião"><i class="bi bi-truck"></i>Cargas e viagens</a>
                </div>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>

@include('operations._modal')

<script>
    // ── Alertas de tempo: limites em config/operacoes.php ───────────
    const LIMITE_AMARELO = @js((int) config('operacoes.atraso_laranja_min', 60));
    const LIMITE_VERMELHO = @js((int) config('operacoes.atraso_vermelho_min', 80));

    function atualizarAlertas() {
        document.querySelectorAll('.op-card[data-desde]').forEach(card => {
            const min = Math.floor((Date.now() - Number(card.dataset.desde)) / 60000);
            const chip = card.querySelector('[data-chip]');
            const tempo = card.querySelector('[data-tempo]');

            if (tempo) tempo.textContent = Math.floor(min / 60) + 'h' + String(min % 60).padStart(2, '0');

            card.classList.remove('alert-warn', 'alert-danger');
            if (chip) chip.classList.remove('chip-transit', 'chip-warn', 'chip-danger', 'pulse');

            if (min >= LIMITE_VERMELHO) {
                card.classList.add('alert-danger');
                if (chip) chip.classList.add('chip-danger', 'pulse');
            } else if (min >= LIMITE_AMARELO) {
                card.classList.add('alert-warn');
                if (chip) chip.classList.add('chip-warn');
            } else if (chip) {
                chip.classList.add('chip-transit');
            }
        });
    }
    atualizarAlertas();
    setInterval(atualizarAlertas, 30000);

    // Depois de cada actualização automática, recalcula tempos e cores
    document.addEventListener('auto-refresh:feito', atualizarAlertas);

    // ── Todos os modais ficam centrados e com scroll interno ─────────
    document.addEventListener('show.bs.modal', function (e) {
        const dlg = e.target.querySelector('.modal-dialog');
        if (dlg) dlg.classList.add('modal-dialog-centered');
    });

    // ── Mensagem de sucesso desaparece sozinha ───────────────────────
    document.querySelectorAll('.js-auto-fechar').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity .4s';
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 450);
        }, 6000);
    });
</script>

</x-app-layout>