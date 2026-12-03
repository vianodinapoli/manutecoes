<?php

namespace App\Http\Controllers;

use App\Models\FuelLog;
use App\Models\FuelRequest;
use App\Models\FuelEntry;
use App\Models\FuelEquipamento;
use App\Models\FuelSettlement;
use App\Models\Tank;
use App\Services\DividasCombustivel;
use App\Services\AvisoAbastecimento;
use App\Services\MediasCombustivel;
use App\Services\PedidosCombustivel;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FuelController extends Controller
{
    private const MENSAGENS = [
        'end_counter.gt' => 'O contador final tem de ser maior que o inicial.',
    ];

    private const POR_PAGINA = 25;

    public function index(Request $request, DividasCombustivel $dividas)
    {
        $tanques = Tank::withCount(['logs', 'entries'])->get();
        $saldos  = $dividas->saldos();
        $filtros = $this->filtros($request);

        $movimentos = $this->ordenar($this->movimentos($filtros), $filtros)
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        // Totais de TODOS os movimentos filtrados, não só da página
        $totais = $this->movimentos($filtros)
            ->selectRaw('tipo, COUNT(*) as n, SUM(quantity) as litros')
            ->groupBy('tipo')->get()->keyBy('tipo');

        [$labelsCompostas, $datasets] = $this->grafico($filtros);

        return view('fuel.index', [
            'tanques'              => $tanques,
            'movimentos'           => $movimentos,
            'filtros'              => $filtros,
            'labelsCompostas'      => $labelsCompostas,
            'datasets'             => $datasets,
            'totalConsumidoFiltro' => (float) ($totais['SAÍDA']->litros ?? 0),
            'totalEntradaFiltro'   => (float) ($totais['ENTRADA']->litros ?? 0),
            'contagemRegistos'     => (int) $totais->sum('n'),
            'saldosEmpresas'       => $saldos,
            'equipamentos'         => FuelEquipamento::paraFormularios(),
            'destinos'             => FuelLog::destinos(),
            'pedidosPendentes'     => FuelRequest::aprovados()->count(),
            'tanquesFiltro'        => Tank::withTrashed()->orderBy('nome')->get(['id', 'nome', 'deleted_at']),
            'apagarTanque'         => $this->dadosParaApagar($tanques, $dividas),
            'pessoasAvisar'        => AvisoAbastecimento::pessoas(auth()->user()),
        ]);
    }

    /** Todos os movimentos filtrados (para o PDF). */
    public function exportarJson(Request $request)
    {
        $filtros = $this->filtros($request);

        return response()->json($this->ordenar($this->movimentos($filtros), $filtros)->get());
    }

    /** Todos os movimentos filtrados, em Excel. */
    public function exportarExcel(Request $request)
    {
        $filtros = $this->filtros($request);

        return \App\Exports\RelatorioCombustivelXlsx::gerar(
            $this->ordenar($this->movimentos($filtros), $filtros)->get(),
            $filtros
        );
    }

    /* ── consultas ── */

    private function filtros(Request $request): array
    {
        // Um filtro inválido no endereço é ignorado, em vez de dar erro
        $v = validator($request->query(), [
            'from_date'      => 'nullable|date_format:Y-m-d',
            'to_date'        => 'nullable|date_format:Y-m-d',
            'filter_tank_id' => 'nullable|integer',
            'company'        => 'nullable|string|max:100',
            'q'              => 'nullable|string|max:100',
            'ordem'          => 'nullable|in:date,quantity',
            'dir'            => 'nullable|in:asc,desc',
        ])->valid();

        return [
            'from_date'      => $v['from_date'] ?? null,
            'to_date'        => $v['to_date'] ?? null,
            'filter_tank_id' => $v['filter_tank_id'] ?? null,
            'company'        => $v['company'] ?? null,
            'q'              => trim($v['q'] ?? ''),
            'ordem'          => $v['ordem'] ?? 'date',
            'dir'            => $v['dir'] ?? 'desc',
        ];
    }

    /** Entradas + saídas numa só consulta, já filtradas. */
    private function movimentos(array $f): Builder
    {
        $entradas = DB::table('fuel_entries')
            ->leftJoin('tanks', 'fuel_entries.tank_id', '=', 'tanks.id')
            ->select(
                'fuel_entries.id', 'fuel_entries.date',
                'fuel_entries.supplier as ident',
                DB::raw("'' as company"), 'fuel_entries.quantity',
                DB::raw("'' as operator"), DB::raw("'' as driver"),
                DB::raw('NULL as start_counter'), DB::raw('NULL as end_counter'),
                DB::raw('NULL as km'), DB::raw('NULL as horimetro'), DB::raw('NULL as destino'), DB::raw('NULL as notes'),
                'tanks.nome as tanque_nome', DB::raw("'ENTRADA' as tipo"), 'fuel_entries.created_at'
            );

        $saidas = DB::table('fuel_logs')
            ->leftJoin('tanks', 'fuel_logs.tank_id', '=', 'tanks.id')
            ->select(
                'fuel_logs.id', 'fuel_logs.date', 'fuel_logs.plate as ident',
                'fuel_logs.company', 'fuel_logs.quantity', 'fuel_logs.operator', 'fuel_logs.driver',
                'fuel_logs.start_counter', 'fuel_logs.end_counter',
                'fuel_logs.km', 'fuel_logs.horimetro', 'fuel_logs.destino', 'fuel_logs.notes',
                'tanks.nome as tanque_nome', DB::raw("'SAÍDA' as tipo"), 'fuel_logs.created_at'
            );

        foreach (['fuel_entries' => $entradas, 'fuel_logs' => $saidas] as $tabela => $q) {
            if ($f['from_date'])      { $q->where("$tabela.date", '>=', $f['from_date']); }
            if ($f['to_date'])        { $q->where("$tabela.date", '<=', $f['to_date']); }
            if ($f['filter_tank_id']) { $q->where("$tabela.tank_id", $f['filter_tank_id']); }
        }

        // Entradas não têm empresa: filtrar por empresa exclui-as
        if ($f['company']) {
            $saidas->where('fuel_logs.company', 'LIKE', "%{$f['company']}%");
        }

        $q = DB::query()->fromSub($f['company'] ? $saidas : $entradas->unionAll($saidas), 'm');

        if ($f['q'] !== '') {
            $q->where(function ($w) use ($f) {
                foreach (['ident', 'company', 'driver', 'operator', 'tanque_nome', 'destino', 'notes'] as $coluna) {
                    $w->orWhere($coluna, 'LIKE', "%{$f['q']}%");
                }
            });
        }

        return $q;
    }

    private function ordenar(Builder $q, array $f): Builder
    {
        return $q->orderBy($f['ordem'], $f['dir'])->orderByDesc('created_at')->orderByDesc('tipo')->orderByDesc('id');
    }

    /** Últimos 10 dias com movimento, por tanque e por empresa. */
    private function grafico(array $filtros): array
    {
        $datas = $this->movimentos($filtros)->distinct()->orderByDesc('date')->limit(10)->pluck('date');

        $linhas = $this->movimentos($filtros)->whereIn('date', $datas)
            ->selectRaw('date, tipo, tanque_nome, company, SUM(quantity) as quantity')
            ->groupBy('date', 'tipo', 'tanque_nome', 'company')
            ->orderByDesc('date')->get();

        $barras = [];
        $somar = function ($reg, string $label) use (&$barras) {
            $chave = $reg->date . '|' . $label;
            $barras[$chave] ??= ['label' => [date('d/m', strtotime($reg->date)), $label], 'SAÍDA' => 0, 'ENTRADA' => 0];
            $barras[$chave][$reg->tipo] += $reg->quantity;
        };

        foreach ($linhas as $reg) {
            $tanque  = trim((string) $reg->tanque_nome);
            $empresa = trim((string) $reg->company);

            $somar($reg, $tanque);
            if ($reg->tipo === 'SAÍDA' && $empresa !== '' && $empresa !== 'N/A' && DividasCombustivel::chave($empresa) !== DividasCombustivel::chave($tanque)) {
                $somar($reg, $empresa);
            }
        }
        $barras = collect($barras)->values();

        return [$barras->pluck('label')->all(), [
            ['label' => 'Saídas (Consumo)',  'data' => $barras->pluck('SAÍDA')->all(),   'backgroundColor' => '#db5246', 'stack' => 'combustivel', 'borderRadius' => 4],
            ['label' => 'Entradas (Atesto)', 'data' => $barras->pluck('ENTRADA')->all(), 'backgroundColor' => '#62c48e', 'stack' => 'combustivel', 'borderRadius' => 4],
        ]];
    }

    // ── Registar Saída ──
    public function store(Request $request)
    {
        [$dados, $leitura, $tipo] = MediasCombustivel::validarSaida($request, [
            'tank_id'       => ['required', $this->tanqueActivo()],
            'date'          => 'required|date',
            'plate'         => 'required|string|max:50',
            'start_counter' => 'required|numeric|min:0',
            'end_counter'   => 'required|numeric|gt:start_counter',
            'company'       => 'nullable|string|max:100',
            'operator'      => 'nullable|string|max:100',
            'driver'        => 'nullable|string|max:100',
            'destino'       => 'nullable|string|max:100',
            'notes'         => 'nullable|string|max:255',
        ], self::MENSAGENS);

        $quantidade = $dados['end_counter'] - $dados['start_counter'];
        $avisar = AvisoAbastecimento::escolhidos($request);

        [$log, $media] = DB::transaction(function () use ($dados, $quantidade, $leitura, $tipo) {
            Tank::movimentar([$dados['tank_id'] => -$quantidade], 'end_counter');

            $log = FuelLog::create([
                'tank_id'       => $dados['tank_id'],
                'date'          => $dados['date'],
                'plate'         => $dados['plate'],
                'company'       => ($dados['company'] ?? null) ?: 'N/A',
                'start_counter' => $dados['start_counter'],
                'end_counter'   => $dados['end_counter'],
                'quantity'      => $quantidade,
                'operator'      => ($dados['operator'] ?? null) ?: (auth()->user()->name ?? 'Sistema'),
                'driver'        => ($dados['driver'] ?? null) ?: 'Não informado',
                'destino'       => trim($dados['destino'] ?? '') ?: null,
                'notes'         => ($dados['notes'] ?? null) ?: null,
            ] + $leitura);

            return [$log, app(MediasCombustivel::class)->depoisDe($log, FuelEquipamento::garantir($log, $tipo))];
        });
        AvisoAbastecimento::enviar($log, $avisar);

        $avisados = count($avisar) ? ' ' . (count($avisar) === 1 ? '1 pessoa avisada.' : count($avisar) . ' pessoas avisadas.') : '';

        return redirect()->back()->with('success', "Abastecimento registado! $media$avisados");
    }

    // ── Registar Entrada ──
    public function storeEntry(Request $request)
    {
        $dados = $request->validate([
            'tank_id'  => ['required', $this->tanqueActivo()],
            'quantity' => 'required|numeric|min:1',
            'date'     => 'required|date',
            'supplier' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($dados) {
            Tank::movimentar([$dados['tank_id'] => (float) $dados['quantity']]);
            FuelEntry::create($dados);
        });

        return redirect()->back()->with('success', 'Stock reforçado!');
    }

    // ── Registar Acerto (devolução física ao tanque) ──
    public function storeSettlement(Request $request, DividasCombustivel $dividas)
    {
        $request->validate([
            'company'  => 'required|string',
            'tank_id'  => ['required', $this->tanqueActivo()],
            'date'     => 'required|date',
            'quantity' => 'required|numeric|min:1',
            'notes'    => 'nullable|string|max:255',
        ]);

        [$divida, $dono] = DB::transaction(function () use ($request, $dividas) {
            // Bloqueia o tanque antes de ler a dívida: duas devoluções ao mesmo tempo não a ultrapassam.
            // O dono do tanque que recebe é quem recebe a devolução.
            $tanque = Tank::lockForUpdate()->findOrFail($request->tank_id);
            $divida = $dividas->daEmpresaAoDono($request->company, $tanque->owner);

            if ($request->quantity > $divida) {
                throw ValidationException::withMessages([
                    'quantity' => 'Não pode devolver ' . number_format($request->quantity, 0, ',', '.') . 'L. A dívida actual a '
                        . ($tanque->owner ?: 'este tanque (sem proprietário)') . ' é de ' . number_format($divida, 0, ',', '.') . 'L.',
                ]);
            }

            Tank::movimentar([$request->tank_id => (float) $request->quantity]);

            FuelSettlement::create([
                'company'    => $request->company,
                'tank_id'    => $request->tank_id,
                'date'       => $request->date,
                'quantity'   => $request->quantity,
                'notes'      => $request->notes,
                'created_by' => auth()->id(),
            ]);

            return [$divida, $tanque->owner];
        });

        $novasDivida = max(0, $divida - $request->quantity);

        return response()->json([
            'success'     => true,
            'nova_divida' => $novasDivida,
            'message'     => $novasDivida == 0
                ? $request->company . ' está quite com ' . $dono . '!'
                : 'Devolvidos ' . number_format($request->quantity, 0, ',', '.') . 'L. Dívida restante a ' . $dono . ': ' . number_format($novasDivida, 0, ',', '.') . 'L.',
        ]);
    }

    // ── Atualizar Entrada ──
    public function updateEntry(Request $request, $id)
    {
        $dados = $request->validate([
            'tank_id'  => ['required', $this->tanqueActivo(FuelEntry::findOrFail($id)->tank_id)],
            'date'     => 'required|date',
            'quantity' => 'required|numeric|min:1',
            'supplier' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($dados, $id) {
            $entry = FuelEntry::lockForUpdate()->findOrFail($id);

            Tank::movimentar($this->somar(
                [$entry->tank_id, -$entry->quantity],
                [$dados['tank_id'], (float) $dados['quantity']],
            ), 'quantity', true);

            $entry->update($dados);
        });

        return redirect()->route('fuel.index')->with('success', 'Entrada atualizada.');
    }

    // ── Eliminar Saída — devolve litros ao tanque ──
    public function destroyLog($id)
    {
        DB::transaction(function () use ($id) {
            $log = FuelLog::lockForUpdate()->findOrFail($id);
            Tank::movimentar($this->somar([$log->tank_id, $log->quantity]), 'quantity', true);
            app(PedidosCombustivel::class)->reabrir($log);
            $log->delete();
        });

        return response()->json(['success' => true]);
    }

    // ── Eliminar Entrada — remove litros do tanque ──
    public function destroyEntry($id)
    {
        DB::transaction(function () use ($id) {
            $entry = FuelEntry::lockForUpdate()->findOrFail($id);
            Tank::movimentar($this->somar([$entry->tank_id, -$entry->quantity]), 'quantity', true);
            $entry->delete();
        });

        return response()->json(['success' => true]);
    }

    public function getLogJson($id)   { return response()->json(FuelLog::findOrFail($id)); }
    public function getEntryJson($id) { return response()->json(FuelEntry::with('tank:id,nome,deleted_at')->findOrFail($id)); }

    // ── Atualizar Saída ──
    public function updateLog(Request $request, $id)
    {
        $dados = $request->validate([
            'tank_id'       => ['sometimes', 'required', $this->tanqueActivo(FuelLog::findOrFail($id)->tank_id)],
            'date'          => 'sometimes|required|date',
            'plate'         => 'required|string|max:50',
            'start_counter' => 'required|numeric|min:0',
            'end_counter'   => 'required|numeric|gt:start_counter',
            'company'       => 'nullable|string|max:100',
            'km'            => 'nullable|integer|min:0|max:99999999',
            'horimetro'     => 'nullable|numeric|min:0|max:99999999',
            'destino'       => 'nullable|string|max:100',
            'notes'         => 'nullable|string|max:255',
        ], self::MENSAGENS);

        $quantidade = $dados['end_counter'] - $dados['start_counter'];

        if (array_key_exists('company', $dados)) {
            $dados['company'] = $dados['company'] ?: 'N/A';
        }

        $media = DB::transaction(function () use ($dados, $quantidade, $id) {
            $log = FuelLog::lockForUpdate()->findOrFail($id);

            Tank::movimentar($this->somar(
                [$log->tank_id, $log->quantity],
                [$dados['tank_id'] ?? $log->tank_id, -$quantidade],
            ), 'end_counter', true);

            $log->update($dados + ['quantity' => $quantidade]);

            return app(MediasCombustivel::class)->depoisDe($log, FuelEquipamento::garantir($log));
        });

        return response()->json(['success' => true, 'message' => "Atualizado com sucesso! $media"]);
    }

    /* ── helpers ── */

    /** Tanque em uso. $actual: ao editar um movimento antigo, o tanque dele continua a valer mesmo apagado. */
    private function tanqueActivo(?int $actual = null)
    {
        return Rule::exists('tanks', 'id')->where(
            fn ($q) => $q->where(fn ($w) => $w->whereNull('deleted_at')->when($actual, fn ($x) => $x->orWhere('id', $actual)))
        );
    }

    /** O que o ecrã de apagar precisa de saber sobre cada tanque. */
    private function dadosParaApagar($tanques, DividasCombustivel $dividas): array
    {
        return $tanques->mapWithKeys(fn ($t) => [$t->id => [
            'url'        => route('fuel.tanks.destroy', $t),
            'nome'       => $t->nome,
            'owner'      => $t->owner,
            'stock'      => $t->stock_atual,
            'movimentos' => $t->logs_count + $t->entries_count,
            'divida'     => $t->unicoDoDono() ? $dividas->totalAoDono($t->owner) : 0,
        ]])->all();
    }

    /** Soma movimentos [tank_id, litros] por tanque (o mesmo tanque só conta pelo saldo). */
    private function somar(array ...$movimentos): array
    {
        $totais = [];
        foreach ($movimentos as [$tankId, $litros]) {
            $totais[(int) $tankId] = ($totais[(int) $tankId] ?? 0) + $litros;
        }

        return $totais;
    }
}
