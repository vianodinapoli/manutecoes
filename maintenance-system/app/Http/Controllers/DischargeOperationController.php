<?php

namespace App\Http\Controllers;

use App\Models\DischargeOperation;
use App\Models\Location;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class DischargeOperationController extends Controller
{
    /** Operações abertas (planeadas + em curso) */
    public function index()
    {
        $operations = DischargeOperation::open()
            ->with([
                'items',
                'cartasNovas:id,operation_id,do_numero,total_camioes',
                // camiões que ainda não chegaram à balança (base do alerta amarelo/vermelho)
                'discharges' => fn ($q) => $q->whereIn('status', ['pending', 'in_transit'])
                                             ->where(fn ($w) => $w->whereNotNull('saiu_porto_em')->orWhereNotNull('hora_saida_porto')),
            ])
            ->withCount([
                'discharges',
                'discharges as pendentes_count'   => fn ($q) => $q->where('status', '!=', 'confirmed'),
                'discharges as confirmadas_count' => fn ($q) => $q->where('status', 'confirmed'),
            ])
            ->withSum('discharges', 'peso_liquido')
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
            ->latest()
            ->get();

        // Saída do porto mais antiga entre os camiões por chegar à balança
        $operations->each(function ($op) {
            $ts = $op->discharges
                ->map(fn ($d) => $d->inicioTransito()?->timestamp)
                ->filter()
                ->min();

            $op->pendente_desde = $ts ? Carbon::createFromTimestamp($ts) : null;
        });

        // Arquivadas: as mais recentes em cards por baixo das em curso (todas estão no Arquivo)
        $arquivadas = DischargeOperation::archived()
            ->with(['items', 'archivedBy'])
            ->withCount('discharges')
            ->withSum(['discharges as liquido_kg' => fn ($q) => $q->where('status', 'confirmed')], 'peso_liquido')
            ->orderByDesc('archived_at')->orderByDesc('id')
            ->limit(self::ARQUIVADAS_NA_LISTA + 1)
            ->get();
        $maisArquivadas = $arquivadas->count() > self::ARQUIVADAS_NA_LISTA;
        $arquivadas = $arquivadas->take(self::ARQUIVADAS_NA_LISTA);

        return view('operations.index', compact('operations', 'arquivadas', 'maisArquivadas'));
    }

    private const ARQUIVADAS_NA_LISTA = 6;

    /** Arquivo */
    public function archive()
    {
        $operations = DischargeOperation::archived()
            ->withCount('discharges')
            ->withSum('discharges', 'peso_liquido')
            ->with('archivedBy')
            ->orderByDesc('archived_at')
            ->get();

        return view('operations.archive', compact('operations'));
    }

    public function store(Request $request)
    {
        // Se faltar alguma coisa, volta sempre às Operações (com a mensagem), nunca a outra página
        try {
            $data   = $this->validated($request, editPlan: true, needMotivo: false);
            $locais = $this->validatedLocais($request, true);
        } catch (ValidationException $e) {
            throw $e->redirectTo(route('operations.index'));
        }
        // O plano pode ficar para depois: só é obrigatório para iniciar a descarga
        $items = $data['items'] ?? [];
        unset($data['items']);

        $op = DB::transaction(function () use ($data, $items, $locais) {
            $op = DischargeOperation::create($data + ['status' => 'planned', 'quantidade_esperada' => 0]);
            $this->syncItems($op, $items);
            $this->syncLocais($op, $locais);
            return $op;
        });

        return redirect()->route('operations.show', $op)
            ->with('success', "Operação do navio {$op->navio} planeada. Reveja o plano e clique em “Iniciar descarga”.");
    }

    /**
     * Planeada  → ecrã do plano (ainda sem camiões)
     * Em curso / Arquivada → lista de camiões da operação
     */
    public function show(DischargeOperation $operation)
    {
        $operation->load(['items', 'cartasNovas:id,operation_id,do_numero,total_camioes']);

        if ($operation->isPlanned()) {
            return view('operations.plan', compact('operation'));
        }

        $operation->loadSum('discharges', 'peso_liquido');

        $discharges = $operation->discharges()
            ->with(['items.operationItem', 'registeredBy', 'confirmedBy'])
            ->withExists('signature as assinado')
            // ordem do trabalho: a pesar, em trânsito, carregados e por fim confirmados
            ->orderByRaw("CASE status WHEN 'weighing' THEN 0 WHEN 'in_transit' THEN 1 WHEN 'pending' THEN 1 WHEN 'loaded' THEN 2 WHEN 'confirmed' THEN 3 ELSE 4 END")
            ->orderByDesc('id')
            ->get();

        // Plano vs realizado, por produto
        $planItems = $operation->items()
            ->withSum('dischargeItems as registado', 'quantidade')
            ->withSum('dischargeItems as confirmado', 'quantidade_confirmada')
            ->get();

        return view('discharges.index', compact('operation', 'discharges', 'planItems'));
    }

    /** Relatório completo da operação (página própria, pronta a imprimir / guardar em PDF). */
    public function report(DischargeOperation $operation)
    {
        if ($operation->isPlanned()) {
            return redirect()->route('operations.show', $operation)
                ->withErrors(['archive' => 'A operação ainda não foi iniciada: não há dados para o relatório.']);
        }

        // Números do relatório (os mesmos que o tablet mostra nas operações arquivadas)
        extract(\App\Services\ResumoOperacao::calcular($operation));

        // ── 4. Histórico da operação ──
        $historico = collect([['quando' => $operation->created_at, 'texto' => 'Operação criada (planeada).']]);

        if ($operation->started_at) {
            $historico->push([
                'quando' => $operation->started_at,
                'texto'  => 'Descarga iniciada' . ($operation->startedBy ? ' por ' . $operation->startedBy->name : '') . '. Plano bloqueado.',
            ]);
        }
        foreach (($operation->plan_log ?? []) as $log) {
            $historico->push([
                'quando' => Carbon::parse($log['em']),
                'texto'  => 'Plano alterado por ' . ($log['user'] ?? '—') . '. Motivo: ' . ($log['motivo'] ?? '—'),
            ]);
        }
        foreach ($discharges as $d) {
            foreach ($d->edicoes as $e) {
                $mud = collect($e->alteracoes ?? [])->map(fn ($v, $k) => str_replace('_', ' ', $k) . ': '
                    . (is_array($v) ? (($v['de'] ?? '—') ?: '—') . ' → ' . (($v['para'] ?? '—') ?: '—') : (string) json_encode($v, JSON_UNESCAPED_UNICODE)))
                    ->implode('; ');
                $historico->push([
                    'quando' => $e->created_at,
                    'texto'  => 'Camião #' . $d->id . ' (guia ' . $d->numero_guia . ') editado por ' . ($e->user_nome ?: '—') . ($mud ? '. ' . $mud : '.'),
                ]);
            }
        }
        if ($operation->archived_at) {
            $historico->push([
                'quando' => $operation->archived_at,
                'texto'  => 'Operação arquivada' . ($operation->archivedBy ? ' por ' . $operation->archivedBy->name : '') . '.',
            ]);
        }
        $historico = $historico->sortBy('quando')->values();

        $secoes = self::secoesEscolhidas();

        if (request('formato') === 'xlsx') {
            return \App\Exports\RelatorioOperacaoXlsx::gerar(
                compact('operation', 'discharges', 'resumo', 'porProduto', 'porTransp', 'semCamioes', 'historico', 'nomesEtapas')
                + ['utilizador' => auth()->user()->name, 'secoes' => $secoes, 'comTempos' => $secoes['tempos'], 'comLegenda' => $secoes['legenda']]
            );
        }

        return view('operations.report', compact(
            'operation', 'discharges', 'resumo', 'porProduto', 'porTransp', 'semCamioes', 'historico', 'nomesEtapas'
        ) + ['secoes' => $secoes, 'comTempos' => $secoes['tempos'], 'comLegenda' => $secoes['legenda']]);
    }

    /**
     * Secções do relatório que o utilizador quer ver (?divergencias=0 esconde, ?tempos=1 mostra).
     * A identificação da operação aparece sempre.
     */
    public const SECOES_RELATORIO = [
        'resumo'          => ['Resumo executivo', 'Totais, progresso, tempos médios e camiões por estado.', true],
        'produtos'        => ['Plano vs. realizado, por produto', 'Planeado, lançado no porto, pesado e o que falta de cada produto.', true],
        'transportadoras' => ['Transportadoras', 'Camiões, pesos e tempos de cada transportadora.', true],
        'camioes'         => ['Detalhe dos camiões', 'Uma linha por camião: guia, motorista, carga, pesos e estado.', true],
        'tempos'          => ['Os 4 tempos de cada camião', 'Hora de cada tempo, quem marcou e os minutos entre eles.', false],
        'divergencias'    => ['Divergências, atrasos e observações', 'Diferenças porto → balança, atrasos e notas dos camiões.', true],
        'historico'       => ['Histórico da operação', 'Início, alterações ao plano, edições de camiões e arquivo.', true],
        'legenda'         => ['Legenda', 'O que quer dizer cada termo e cor do relatório.', false],
    ];

    private static function secoesEscolhidas(): array
    {
        return collect(self::SECOES_RELATORIO)
            ->map(fn ($s, $k) => request()->boolean($k, $s[2]))
            ->all();
    }

    /**
     * Relatório de cargas por transportadora e tipo de atrelado (normal / link).
     * Respeita os filtros enviados pela página de descargas (de, ate, tr, st, tc, dv, at).
     */
    public function reportCargas(Request $request, DischargeOperation $operation)
    {
        if ($operation->isPlanned()) {
            return redirect()->route('operations.show', $operation)
                ->withErrors(['archive' => 'A operação ainda não foi iniciada: não há dados para o relatório.']);
        }

        $f = $request->only(['de', 'ate', 'tr', 'st', 'tc', 'dv', 'at']);

        $q = $operation->discharges()->with(['items.operationItem', 'registeredBy']);

        if (! empty($f['de']))  { $q->whereDate('data', '>=', $f['de']); }
        if (! empty($f['ate'])) { $q->whereDate('data', '<=', $f['ate']); }
        if (! empty($f['tr']))  { $q->whereRaw('LOWER(transportadora) LIKE ?', ['%' . mb_strtolower($f['tr']) . '%']); }
        if (! empty($f['st']))  { $q->where('status', $f['st']); }

        if (($f['at'] ?? '') === 'nd') {
            $q->whereNull('tipo_atrelado');
        } elseif (in_array($f['at'] ?? '', ['normal', 'link'], true)) {
            $q->where('tipo_atrelado', $f['at']);
        }

        $rows = $q->orderBy('data')->orderBy('id')->get();

        // Filtros que dependem dos itens do camião
        if (! empty($f['tc'])) {
            $carga = $f['tc'];
            $rows = $rows->filter(function ($d) use ($carga) {
                $prods = $d->items->map(fn ($i) => mb_strtolower($i->operationItem->nome))->unique()->values();
                return $carga === 'misto'
                    ? $prods->count() > 1
                    : ($prods->count() === 1 && $prods[0] === $carga);
            })->values();
        }
        if (($f['dv'] ?? '') === 'sim') { $rows = $rows->filter(fn ($d) => $d->hasDivergence())->values(); }
        if (($f['dv'] ?? '') === 'nao') { $rows = $rows->reject(fn ($d) => $d->hasDivergence())->values(); }

        $extras = $operation->transportadorasExtra();

        // ── Por transportadora ──
        $porTransp = $rows
            ->groupBy(fn ($d) => trim($d->transportadora))
            ->map(function ($g, $nome) use ($extras) {
                $cargas = $g->count();
                $link   = $g->where('tipo_atrelado', 'link')->count();
                return [
                    'nome'           => $nome,
                    'extra'          => in_array(mb_strtolower($nome), $extras, true),
                    'cargas'         => $cargas,
                    'normal'         => $g->where('tipo_atrelado', 'normal')->count(),
                    'link'           => $link,
                    'nd'             => $g->whereNull('tipo_atrelado')->count(),
                    'pct_link'       => $cargas ? round($link / $cargas * 100) : 0,
                    'sacos'          => (int) $g->sum('total_sacos'),
                    'media_sacos'    => $cargas ? round($g->avg('total_sacos'), 1) : 0,
                    'estimado_kg'    => (float) $g->sum('peso_total_estimado'),
                    'liquido_kg'     => (float) $g->where('status', 'confirmed')->sum('peso_liquido'),
                    'inconsistentes' => $g->filter(fn ($d) => $d->atreladoInconsistente())->count(),
                ];
            })
            ->sortByDesc('cargas')
            ->values();

        // ── Viagens por motorista e por camião (mesmo nome/matrícula escritos de formas diferentes contam juntos) ──
        $maisFrequente = fn ($g, $campo) => $g->countBy(fn ($d) => trim((string) $d->{$campo}))->sortDesc()->keys()->first();
        $viagens = function ($g) use ($maisFrequente) {
            return [
                'viagens'     => $g->count(),
                'normal'      => $g->where('tipo_atrelado', 'normal')->count(),
                'link'        => $g->where('tipo_atrelado', 'link')->count(),
                'sacos'       => (int) $g->sum('total_sacos'),
                'liquido_kg'  => (float) $g->where('status', 'confirmed')->sum('peso_liquido'),
                'transp'      => $g->map(fn ($d) => trim((string) $d->transportadora))->filter()->unique(fn ($t) => mb_strtolower($t))->values()->all(),
                'primeira'    => $g->min('data'),
                'ultima'      => $g->max('data'),
            ];
        };
        $porMotorista = $rows
            ->groupBy(fn ($d) => mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $d->motorista))) ?: '—')
            ->map(fn ($g) => ['nome' => $maisFrequente($g, 'motorista') ?: '—']
                + $viagens($g)
                + ['camioes' => $g->map(fn ($d) => trim((string) $d->matricula))->filter()->unique(fn ($m) => \App\Models\Discharge::chaveMatricula($m))->values()->all()])
            ->sortBy([['viagens', 'desc'], ['nome', 'asc']])
            ->values();
        $porCamiao = $rows
            ->groupBy(fn ($d) => \App\Models\Discharge::chaveMatricula((string) $d->matricula) ?: '—')
            ->map(fn ($g) => ['matricula' => $maisFrequente($g, 'matricula') ?: '—']
                + $viagens($g)
                + ['motoristas' => $g->map(fn ($d) => trim((string) $d->motorista))->filter()->unique(fn ($m) => mb_strtoupper(preg_replace('/\s+/', ' ', $m)))->values()->all()])
            ->sortBy([['viagens', 'desc'], ['matricula', 'asc']])
            ->values();

        $resumo = [
            'cargas'         => $rows->count(),
            'normal'         => $rows->where('tipo_atrelado', 'normal')->count(),
            'link'           => $rows->where('tipo_atrelado', 'link')->count(),
            'nd'             => $rows->whereNull('tipo_atrelado')->count(),
            'transportadoras'=> $porTransp->count(),
            'inconsistentes' => $rows->filter(fn ($d) => $d->atreladoInconsistente($operation->limiteAtreladoT()))->count(),
            'sacos'          => (int) $rows->sum('total_sacos'),
            'estimado_kg'    => (float) $rows->sum('peso_total_estimado'),
            'liquido_kg'     => (float) $rows->where('status', 'confirmed')->sum('peso_liquido'),
        ];

        // ── Critérios aplicados (para constar no relatório) ──
        $estados = \App\Models\Discharge::$statusLabels;
        $criterios = [];
        if (! empty($f['de']))  { $criterios[] = 'De: ' . Carbon::parse($f['de'])->format('d/m/Y'); }
        if (! empty($f['ate'])) { $criterios[] = 'Até: ' . Carbon::parse($f['ate'])->format('d/m/Y'); }
        if (! empty($f['tr']))  { $criterios[] = 'Transportadora: ' . $f['tr']; }
        if (! empty($f['st']))  { $criterios[] = 'Estado: ' . ($estados[$f['st']] ?? $f['st']); }
        if (! empty($f['tc']))  { $criterios[] = 'Carga: ' . ($f['tc'] === 'misto' ? 'mista' : 'só ' . $f['tc']); }
        if (! empty($f['dv']))  { $criterios[] = 'Divergência: ' . ($f['dv'] === 'sim' ? 'com' : 'sem'); }
        if (! empty($f['at']))  { $criterios[] = 'Atrelado: ' . (['normal' => 'normal', 'link' => 'link', 'nd' => 'não definido'][$f['at']] ?? $f['at']); }

        $limite = $operation->limiteAtreladoTexto();

        // Plano por produto: as mesmas contas da página da operação (toda a operação, sem filtros)
        $planItems = $operation->items()
            ->withSum('dischargeItems as registado', 'quantidade')
            ->withSum('dischargeItems as confirmado', 'quantidade_confirmada')
            ->get();

        return view('operations.report-cargas', [
            'planItems'  => $planItems,
            'operation'  => $operation,
            'discharges' => $rows,
            'porTransp'  => $porTransp,
            'porMotorista' => $porMotorista,
            'porCamiao'  => $porCamiao,
            'resumo'     => $resumo,
            'criterios'  => $criterios,
            'limite'     => $limite,
        ]);
    }

    public function update(Request $request, DischargeOperation $operation)
    {
        abort_if($operation->isArchived(), 403, 'Operação arquivada.');

        $isSuper  = auth()->user()->temPoderesTotais();
        // Plano editável: livremente se Planeada; só super-admin (com motivo) se Em curso
        $editPlan = $operation->isPlanned() || ($operation->isActive() && $isSuper);
        $motivo   = $operation->isActive();

        $data   = $this->validated($request, editPlan: $editPlan, needMotivo: $motivo);
        // Planeada: tirar todas as linhas do plano deixa-o vazio
        $items  = $data['items'] ?? ($operation->isPlanned() ? [] : null);
        $razao  = $data['motivo_alteracao'] ?? null;
        unset($data['items'], $data['motivo_alteracao']);

        $locais = $this->validatedLocais($request, false);

        DB::transaction(function () use ($operation, $data, $items, $editPlan, $motivo, $razao, $locais) {
            $operation->update($data);
            $this->syncLocais($operation, $locais);

            if ($editPlan && $items !== null) {
                if ($motivo) {
                    $log   = $operation->plan_log ?? [];
                    $log[] = [
                        'user'   => auth()->user()->name,
                        'em'     => now()->format('Y-m-d H:i'),
                        'motivo' => $razao,
                    ];
                    $operation->update(['plan_log' => $log]);
                }
                $this->syncItems($operation, $items);
            }
        });

        return redirect()->route('operations.show', $operation)
            ->with('success', 'Operação actualizada.');
    }

    /** Planeada → Em curso (bloqueia o plano) */
    public function start(DischargeOperation $operation)
    {
        abort_unless($operation->isPlanned(), 403, 'Só operações planeadas podem ser iniciadas.');

        if (! $operation->items()->where('quantidade', '>', 0)->exists()) {
            return back()->withErrors(['archive' => 'Defina pelo menos um produto com quantidade antes de iniciar.']);
        }

        $operation->update([
            'status'     => 'active',
            'started_at' => now(),
            'started_by' => auth()->id(),
        ]);

        return redirect()->route('operations.show', $operation)
            ->with('success', 'Descarga iniciada. O plano ficou bloqueado.');
    }

    public function archiveOperation(DischargeOperation $operation)
    {
        if (! $operation->isActive()) {
            return back()->withErrors(['archive' => 'Só operações em curso podem ser arquivadas.']);
        }

        // Qualquer camião que ainda não tem os dois pesos bloqueia o arquivo
        // (incluindo os que só têm um peso, «A pesar»).
        $porEstado = $operation->discharges()
            ->whereIn('status', ['loaded', 'pending', 'in_transit', 'weighing'])
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        if ($porEstado->sum() > 0) {
            $grupos = [];
            foreach ($porEstado as $estado => $n) {
                $nome = match ($estado) { 'loaded' => 'no porto', 'weighing' => 'a pesar', default => 'em trânsito' };
                $grupos[$nome] = ($grupos[$nome] ?? 0) + $n;
            }
            $detalhe = collect($grupos)->map(fn ($n, $nome) => "{$n} {$nome}")->implode(', ');

            return back()->withErrors([
                'archive' => "Existem {$porEstado->sum()} camião(ões) por confirmar na balança ({$detalhe}). Confirme-os antes de arquivar.",
            ]);
        }

        $operation->update([
            'status'      => 'archived',
            'archived_at' => now(),
            'archived_by' => auth()->id(),
        ]);

        return redirect()->route('operations.index')
            ->with('success', "Operação {$operation->navio} enviada para o arquivo.");
    }

    /**
     * Conferência no fim da descarga: «iniciar» (faixa azul, «Em conferência»), «concluir» (verde,
     * «Conferida») ou «cancelar» (volta ao normal). Avisa todos os aparelhos ao iniciar e ao concluir.
     */
    public function conferencia(DischargeOperation $operation, string $acao)
    {
        abort_unless(in_array($acao, ['iniciar', 'concluir', 'cancelar'], true), 404);
        if ($operation->isArchived()) {
            return back()->withErrors(['conferencia' => 'A operação está arquivada.']);
        }

        $agora = now();

        if ($acao === 'iniciar') {
            $operation->update([
                'conferencia' => 'em_curso',
                'conferencia_inicio_em' => $agora, 'conferencia_inicio_por' => auth()->id(),
                'conferencia_fim_em' => null, 'conferencia_fim_por' => null,
            ]);
            $titulo = "Em conferência: {$operation->navio}";
            $corpo  = ['A descarga terminou e os números estão a ser conferidos na central'];
            $msg    = 'Conferência iniciada. Todos foram avisados.';
        } elseif ($acao === 'concluir') {
            if ($operation->conferencia !== 'em_curso') {
                return back()->withErrors(['conferencia' => 'Inicie primeiro a conferência.']);
            }
            $operation->update(['conferencia' => 'concluida', 'conferencia_fim_em' => $agora, 'conferencia_fim_por' => auth()->id()]);
            $titulo = "Conferida: {$operation->navio}";
            $corpo  = ['Conferida na central', number_format($operation->recebido_ton, 1, ',', '.') . ' t recebidas', 'Números finais'];
            $msg    = 'Descarga conferida. Todos foram avisados.';
        } else {
            $operation->update([
                'conferencia' => null,
                'conferencia_inicio_em' => null, 'conferencia_inicio_por' => null,
                'conferencia_fim_em' => null, 'conferencia_fim_por' => null,
            ]);
            return back()->with('success', 'Conferência cancelada.');
        }

        dispatch(function () use ($operation, $titulo, $corpo) {
            app(\App\Services\NotificacoesPush::class)->operacao($operation->fresh() ?? $operation, $titulo, $corpo);
        })->afterResponse();

        return back()->with('success', $msg);
    }

    /** Visto de um camião durante a conferência (marca/desmarca). Devolve quantos já estão conferidos. */
    public function conferido(\App\Models\Discharge $discharge)
    {
        $op = $discharge->operation;
        if (! $op || $op->conferencia !== 'em_curso') {
            return response()->json(['erro' => 'Inicie primeiro a conferência da operação.'], 422);
        }

        $marcar = $discharge->conferido_em === null;
        $discharge->forceFill([
            'conferido_em'  => $marcar ? now() : null,
            'conferido_por' => $marcar ? auth()->id() : null,
        ])->saveQuietly();

        return response()->json([
            'conferido'  => $marcar,
            'conferidos' => $op->discharges()->whereNotNull('conferido_em')->count(),
            'total'      => $op->discharges()->count(),
        ]);
    }

    public function restore(DischargeOperation $operation)
    {
        $operation->update([
            'status'      => 'active',
            'archived_at' => null,
            'archived_by' => null,
        ]);

        return redirect()->route('operations.show', $operation)
            ->with('success', 'Operação reactivada.');
    }

    public function destroy(Request $request, DischargeOperation $operation)
{
    abort_unless(auth()->user()->temPoderesTotais(), 403);

    // Em curso não se apaga: primeiro termina-se (arquiva-se) a descarga
    if ($operation->isActive()) {
        return back()->with('error', 'A operação está em curso. Termine (arquive) a descarga antes de a apagar.');
    }

    // Apagar uma operação pede o código. 5 tentativas erradas por minuto, no máximo.
    $hash  = config('operacoes.codigo_apagar_hash');
    $chave = 'apagar-operacao:' . auth()->id();
    if (! $hash) {
        return back()->with('error', 'O código para apagar operações ainda não está configurado no servidor.');
    }
    if (RateLimiter::tooManyAttempts($chave, 5)) {
        return back()->with('error', 'Demasiadas tentativas com o código errado. Tente de novo dentro de ' . RateLimiter::availableIn($chave) . ' s.');
    }
    if (! Hash::check((string) $request->input('codigo', ''), $hash)) {
        RateLimiter::hit($chave, 60);
        return back()->with('error', $request->filled('codigo') ? 'Código errado. A operação não foi apagada.' : 'Escreva o código para apagar a operação.');
    }
    RateLimiter::clear($chave);

    $navio     = $operation->navio;
    $arquivada = $operation->isArchived();

    DB::transaction(function () use ($operation) {
        $operation->discharges()->get()->each->delete();
        $operation->cartasNovas()->get()->each->delete();
        $operation->items()->get()->each->delete();
        $operation->delete();
    });

    return redirect()->route($arquivada ? 'operations.archive' : 'operations.index')
        ->with('success', "Operação do navio {$navio} eliminada.");
}

    /* ───────────────────────── helpers ───────────────────────── */

    private function validated(Request $request, bool $editPlan, bool $needMotivo): array
    {
        $rules = [
            'navio'             => 'required|string|max:150',
            'bl'                => 'nullable|string|max:100',
            'factura'           => 'nullable|string|max:100',
            'empresa'           => 'required|string|max:150',
            'data_chegada'      => 'nullable|date',
            'limite_atrelado_t' => 'nullable|numeric|min:1|max:100',
            'observacoes'       => 'nullable|string|max:2000',
            'metadata_keys'     => 'nullable|array',
            'metadata_keys.*'   => 'nullable|string|max:60',
            'metadata_values'   => 'nullable|array',
            'metadata_values.*' => 'nullable|string|max:255',
            'transportadoras'         => 'nullable|array|max:50',
            'transportadoras.*'       => 'nullable|string|max:100',
            'transportadoras_extra'   => 'nullable|array',
            'transportadoras_extra.*' => 'nullable|string|max:100',
        ];

        // Planeada: as linhas do plano sem quantidade (ex.: "Alta" e "Baixa" que vêm por defeito) ficam de fora
        if ($editPlan && ! $needMotivo && is_array($request->input('items'))) {
            $request->merge(['items' => array_values(array_filter($request->input('items'),
                fn ($r) => is_array($r) && trim((string) ($r['quantidade'] ?? '')) !== ''))]);
        }

        if ($editPlan) {
            $rules += [
                // Planeada: o plano pode ficar vazio (preenche-se antes de iniciar). Em curso: tem de ter produtos.
                'items'                      => ($needMotivo ? 'required|array|min:1' : 'nullable|array'),
                'items.*.id'                 => 'nullable|integer',
                'items.*.nome'               => 'required|string|max:100|distinct:ignore_case',
                'items.*.unidade'            => 'required|in:saco,tonelada',
                'items.*.peso_unitario_kg'   => 'required_if:items.*.unidade,saco|nullable|numeric|gt:0',
                'items.*.quantidade'         => 'required|numeric|gt:0',
            ];
            if ($needMotivo) {
                $rules['motivo_alteracao'] = 'required|string|max:255';
            }
        }

        $data = $request->validate($rules, [
            'items.required'                     => 'O plano tem de ter pelo menos um produto.',
            'items.min'                          => 'O plano tem de ter pelo menos um produto.',
            'items.*.nome.required'              => 'Indique o nome de cada produto do plano.',
            'items.*.nome.distinct'              => 'Há produtos repetidos no plano.',
            'items.*.quantidade.required'        => 'Indique a quantidade de cada produto do plano (ou remova a linha).',
            'items.*.quantidade.gt'              => 'A quantidade de cada produto tem de ser maior que zero.',
            'items.*.peso_unitario_kg.required_if' => 'Indique o peso por saco (kg) de cada produto em sacos.',
            'navio.required'                     => 'Indique o nome do navio.',
            'empresa.required'                   => 'Indique a empresa.',
            'limite_atrelado_t.min'              => 'O limite do atrelado normal tem de ser de pelo menos 1 t.',
            'limite_atrelado_t.max'              => 'O limite do atrelado normal não pode passar de 100 t.',
            'motivo_alteracao.required'          => 'Indique o motivo da alteração ao plano.',
        ]);

        $data['limite_atrelado_t'] = isset($data['limite_atrelado_t']) && $data['limite_atrelado_t'] !== ''
            ? round((float) $data['limite_atrelado_t'], 2)
            : \App\Models\DischargeOperation::LIMITE_ATRELADO_T_PADRAO;

        // metadata (pares chave/valor)
        $meta = [];
        foreach (($data['metadata_keys'] ?? []) as $i => $k) {
            $k = trim((string) $k);
            $v = trim((string) ($data['metadata_values'][$i] ?? ''));
            if ($k !== '' && $v !== '') {
                $meta[$k] = $v;
            }
        }
        unset($data['metadata_keys'], $data['metadata_values']);
        $data['metadata'] = $meta ?: null;

        // transportadoras (stickers): sem duplicados, com a marca "extra" preservada
        $extras = collect($data['transportadoras_extra'] ?? [])
            ->map(fn ($n) => mb_strtolower(trim((string) $n)))
            ->all();

        $lista  = [];
        $vistos = [];
        foreach (($data['transportadoras'] ?? []) as $n) {
            $n = trim(preg_replace('/\s+/', ' ', (string) $n));
            $k = mb_strtolower($n);
            if ($n === '' || in_array($k, $vistos, true)) {
                continue;
            }
            $vistos[] = $k;
            $lista[]  = ['nome' => $n, 'extra' => in_array($k, $extras, true)];
        }

        unset($data['transportadoras'], $data['transportadoras_extra']);
        $data['transportadoras'] = $lista ?: null;

        return $data;
    }

    /**
     * Valida os locais de descarga (linhas livres: nome + tipo).
     * Devolve [['id' => ?int, 'nome' => string, 'tipo' => string, 'principal' => bool], ...].
     */
    private function validatedLocais(Request $request, bool $required): array
    {
        $v = $request->validate([
            'locais'          => ($required ? 'required' : 'sometimes') . '|array|min:1|max:30',
            'locais.*.id'     => 'nullable|integer',
            'locais.*.nome'   => 'required|string|max:100',
            'locais.*.tipo'   => 'required|in:armazem,yard',
            'local_principal' => 'nullable|integer',
        ], [
            'locais.required'        => 'Indique pelo menos um local de descarga (armazém / yard).',
            'locais.min'             => 'Indique pelo menos um local de descarga (armazém / yard).',
            'locais.*.nome.required' => 'Indique o nome de cada local de descarga.',
        ]);

        $principal = $v['local_principal'] ?? null;
        $linhas    = [];
        foreach ($v['locais'] ?? [] as $i => $l) {
            $nome  = trim(preg_replace('/\s+/u', ' ', $l['nome']));
            $chave = Location::chave($nome);
            if (isset($linhas[$chave])) {
                throw ValidationException::withMessages(['locais' => "O local “{$nome}” está repetido."]);
            }
            $linhas[$chave] = [
                'id'        => isset($l['id']) ? (int) $l['id'] : null,
                'nome'      => $nome,
                'tipo'      => $l['tipo'],
                'principal' => $principal !== null && (int) $principal === (int) $i,
            ];
        }
        $linhas = array_values($linhas);

        if ($linhas && ! in_array(true, array_column($linhas, 'principal'), true)) {
            $linhas[0]['principal'] = true;
        }

        return $linhas;
    }

    /**
     * Grava os locais previstos (se nenhum foi enviado, mantém os existentes).
     *  - nome que já existe  → usa esse local
     *  - nome mudado         → muda o nome do local; mas se outra operação também o usa,
     *                          cria um novo só para esta, para não alterar as outras
     *  - nome novo           → cria o local
     */
    private function syncLocais(DischargeOperation $op, array $linhas): void
    {
        if ($linhas === []) {
            return;
        }

        $desta = $op->locations()->get()->keyBy('id');
        $sync  = [];
        $camioes = [];

        foreach ($linhas as $l) {
            $local  = Location::all()->first(fn ($x) => Location::chave($x->nome) === Location::chave($l['nome']));
            $antigo = $l['id'] ? $desta->get($l['id']) : null;

            if ($local) {
                $local->update(['nome' => $l['nome'], 'tipo' => $l['tipo'], 'ativo' => true]);
            } elseif ($antigo && ! $antigo->operations()->whereKeyNot($op->id)->exists()) {
                $antigo->update(['nome' => $l['nome'], 'tipo' => $l['tipo']]);
                $local = $antigo;
            } else {
                $local = Location::create(['nome' => $l['nome'], 'tipo' => $l['tipo'], 'ativo' => true]);
            }

            // Os camiões desta operação acompanham o local que mudou de nome
            if ($antigo && $antigo->id !== $local->id) {
                $camioes[$local->id] = $op->discharges()->where('location_id', $antigo->id)->pluck('id');
            }

            $sync[$local->id] = ['principal' => $l['principal']];
        }

        // Só no fim, para uma troca de nomes entre dois locais não misturar os camiões
        foreach ($camioes as $localId => $ids) {
            $op->discharges()->whereIn('id', $ids)->update(['location_id' => $localId]);
        }

        $op->locations()->sync($sync);
        $op->touch(); // os outros ecrãs e o tablet ficam a saber que mudou
    }

    /** Cria/actualiza/remove itens do plano e recalcula o peso esperado (t). */
    private function syncItems(DischargeOperation $op, array $rows): void
    {
        $keep = [];

        foreach ($rows as $row) {
            $unidade = $row['unidade'];
            $attrs = [
                'nome'             => trim($row['nome']),
                'unidade'          => $unidade,
                'peso_unitario_kg' => $unidade === 'tonelada' ? 1000 : $row['peso_unitario_kg'],
                'quantidade'       => $row['quantidade'],
            ];

            // Linha apagada e recriada com o mesmo nome (sem id): é o mesmo produto
            $item = ! empty($row['id'])
                ? $op->items()->find($row['id'])
                : $op->items()->where('nome', $attrs['nome'])->whereNotIn('id', $keep)->first();

            if ($item) {
                $item->update($attrs);
                $keep[] = $item->id;
            } else {
                $keep[] = $op->items()->create($attrs)->id;
            }
        }

        foreach ($op->items()->whereNotIn('id', $keep)->get() as $item) {
            if ($item->dischargeItems()->exists()) {
                throw ValidationException::withMessages([
                    'items' => "O produto “{$item->nome}” já tem camiões lançados e não pode ser removido.",
                ]);
            }
            $item->delete();
        }

        $op->load('items');
        $op->update(['quantidade_esperada' => $op->calcPesoEsperadoTon()]);
    }
}