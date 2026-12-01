<?php

namespace App\Http\Controllers;

use App\Models\FuelLog;
use App\Models\FuelEntry;
use App\Models\FuelSettlement;
use App\Models\Tank;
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

    public function index(Request $request)
    {
        $tanques = Tank::all();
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
            'saldosEmpresas'       => $this->saldosEmpresas(),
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
                DB::raw('NULL as km'), DB::raw('NULL as notes'),
                'tanks.nome as tanque_nome', DB::raw("'ENTRADA' as tipo"), 'fuel_entries.created_at'
            );

        $saidas = DB::table('fuel_logs')
            ->leftJoin('tanks', 'fuel_logs.tank_id', '=', 'tanks.id')
            ->select(
                'fuel_logs.id', 'fuel_logs.date', 'fuel_logs.plate as ident',
                'fuel_logs.company', 'fuel_logs.quantity', 'fuel_logs.operator', 'fuel_logs.driver',
                'fuel_logs.start_counter', 'fuel_logs.end_counter',
                'fuel_logs.km', 'fuel_logs.notes',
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
                foreach (['ident', 'company', 'driver', 'operator', 'tanque_nome', 'notes'] as $coluna) {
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
            if ($reg->tipo === 'SAÍDA' && $empresa !== '' && $empresa !== 'N/A' && $this->chave($empresa) !== $this->chave($tanque)) {
                $somar($reg, $empresa);
            }
        }
        $barras = collect($barras)->values();

        return [$barras->pluck('label')->all(), [
            ['label' => 'Saídas (Consumo)',  'data' => $barras->pluck('SAÍDA')->all(),   'backgroundColor' => '#db5246', 'stack' => 'combustivel', 'borderRadius' => 4],
            ['label' => 'Entradas (Atesto)', 'data' => $barras->pluck('ENTRADA')->all(), 'backgroundColor' => '#62c48e', 'stack' => 'combustivel', 'borderRadius' => 4],
        ]];
    }

    // ── Criar Novo Tanque ──
    public function storeTank(Request $request)
    {
        $data = $request->validate([
            'nome'        => 'required|string|max:100|unique:tanks,nome',
            'owner'       => 'required|string|max:100',
            'capacidade'  => 'required|numeric|min:1',
            'stock_atual' => 'nullable|numeric|min:0|lte:capacidade',
        ], [
            'nome.unique'      => 'Já existe um tanque com esse nome.',
            'stock_atual.lte'  => 'O stock actual não pode ser maior que a capacidade.',
        ]);

        Tank::create([
            'nome'        => trim($data['nome']),
            'owner'       => trim($data['owner']),
            'capacidade'  => $data['capacidade'],
            'stock_atual' => $data['stock_atual'] ?? 0,
        ]);

        return redirect()->route('fuel.index')->with('success', 'Tanque "' . trim($data['nome']) . '" criado com sucesso.');
    }

    // ── Editar Tanque (nome, proprietário e capacidade; o stock só muda por movimentos) ──
    public function updateTank(Request $request, Tank $tank)
    {
        $data = $request->validate([
            'nome'       => ['required', 'string', 'max:100', Rule::unique('tanks', 'nome')->ignore($tank->id)->where(
                // dois tanques antigos com o mesmo nome: só se valida quando o nome muda
                fn ($q) => $request->input('nome') === $tank->nome ? $q->whereRaw('1 = 0') : $q
            )],
            'owner'      => 'required|string|max:100',
            'capacidade' => 'required|numeric|min:' . max(1, $tank->stock_atual),
        ], [
            'nome.unique'    => 'Já existe um tanque com esse nome.',
            'capacidade.min' => 'A capacidade não pode ser menor que o stock actual.',
        ]);

        $tank->update(array_map('trim', $data));

        return redirect()->route('fuel.index')->with('success', 'Tanque "' . $tank->nome . '" atualizado.');
    }

    // ── Registar Saída ──
    public function store(Request $request)
    {
        $dados = $request->validate([
            'tank_id'       => 'required|exists:tanks,id',
            'date'          => 'required|date',
            'plate'         => 'required|string|max:50',
            'start_counter' => 'required|numeric|min:0',
            'end_counter'   => 'required|numeric|gt:start_counter',
            'company'       => 'nullable|string|max:100',
            'operator'      => 'nullable|string|max:100',
            'driver'        => 'nullable|string|max:100',
            'km'            => 'nullable|integer|min:0',
            'notes'         => 'nullable|string|max:255',
        ], self::MENSAGENS);

        $quantidade = $dados['end_counter'] - $dados['start_counter'];

        DB::transaction(function () use ($dados, $quantidade) {
            Tank::movimentar([$dados['tank_id'] => -$quantidade], 'end_counter');

            FuelLog::create([
                'tank_id'       => $dados['tank_id'],
                'date'          => $dados['date'],
                'plate'         => $dados['plate'],
                'company'       => ($dados['company'] ?? null) ?: 'N/A',
                'start_counter' => $dados['start_counter'],
                'end_counter'   => $dados['end_counter'],
                'quantity'      => $quantidade,
                'operator'      => ($dados['operator'] ?? null) ?: (auth()->user()->name ?? 'Sistema'),
                'driver'        => ($dados['driver'] ?? null) ?: 'Não informado',
                'km'            => $dados['km'] ?? null,
                'notes'         => ($dados['notes'] ?? null) ?: null,
            ]);
        });

        return redirect()->back()->with('success', 'Abastecimento registado!');
    }

    // ── Registar Entrada ──
    public function storeEntry(Request $request)
    {
        $dados = $request->validate([
            'tank_id'  => 'required|exists:tanks,id',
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
    public function storeSettlement(Request $request)
    {
        $request->validate([
            'company'  => 'required|string',
            'tank_id'  => 'required|exists:tanks,id',
            'date'     => 'required|date',
            'quantity' => 'required|numeric|min:1',
            'notes'    => 'nullable|string|max:255',
        ]);

        [$divida, $dono] = DB::transaction(function () use ($request) {
            // Bloqueia o tanque antes de ler a dívida: duas devoluções ao mesmo tempo não a ultrapassam.
            // O dono do tanque que recebe é quem recebe a devolução.
            $tanque = Tank::lockForUpdate()->findOrFail($request->tank_id);
            $divida = $this->dividaAoDono($request->company, $tanque->owner);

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
            'tank_id'  => 'required|exists:tanks,id',
            'date'     => 'required|date',
            'quantity' => 'required|numeric|min:1',
            'supplier' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($dados, $id) {
            $entry = FuelEntry::lockForUpdate()->findOrFail($id);

            Tank::movimentar($this->somar(
                [$entry->tank_id, -$entry->quantity],
                [$dados['tank_id'], (float) $dados['quantity']],
            ));

            $entry->update($dados);
        });

        return redirect()->route('fuel.index')->with('success', 'Entrada atualizada.');
    }

    // ── Eliminar Saída — devolve litros ao tanque ──
    public function destroyLog($id)
    {
        DB::transaction(function () use ($id) {
            $log = FuelLog::lockForUpdate()->findOrFail($id);
            Tank::movimentar($this->somar([$log->tank_id, $log->quantity]));
            $log->delete();
        });

        return response()->json(['success' => true]);
    }

    // ── Eliminar Entrada — remove litros do tanque ──
    public function destroyEntry($id)
    {
        DB::transaction(function () use ($id) {
            $entry = FuelEntry::lockForUpdate()->findOrFail($id);
            Tank::movimentar($this->somar([$entry->tank_id, -$entry->quantity]));
            $entry->delete();
        });

        return response()->json(['success' => true]);
    }

    public function getLogJson($id)   { return response()->json(FuelLog::findOrFail($id)); }
    public function getEntryJson($id) { return response()->json(FuelEntry::findOrFail($id)); }

    // ── Atualizar Saída ──
    public function updateLog(Request $request, $id)
    {
        $dados = $request->validate([
            'tank_id'       => 'sometimes|required|exists:tanks,id',
            'date'          => 'sometimes|required|date',
            'plate'         => 'required|string|max:50',
            'start_counter' => 'required|numeric|min:0',
            'end_counter'   => 'required|numeric|gt:start_counter',
            'company'       => 'nullable|string|max:100',
            'km'            => 'nullable|integer|min:0',
            'notes'         => 'nullable|string|max:255',
        ], self::MENSAGENS);

        $quantidade = $dados['end_counter'] - $dados['start_counter'];

        if (array_key_exists('company', $dados)) {
            $dados['company'] = $dados['company'] ?: 'N/A';
        }

        DB::transaction(function () use ($dados, $quantidade, $id) {
            $log = FuelLog::lockForUpdate()->findOrFail($id);

            Tank::movimentar($this->somar(
                [$log->tank_id, $log->quantity],
                [$dados['tank_id'] ?? $log->tank_id, -$quantidade],
            ), 'end_counter');

            $log->update($dados + ['quantity' => $quantidade]);
        });

        return response()->json(['success' => true, 'message' => 'Atualizado com sucesso!']);
    }

    /* ── helpers ── */

    /** Soma movimentos [tank_id, litros] por tanque (o mesmo tanque só conta pelo saldo). */
    private function somar(array ...$movimentos): array
    {
        $totais = [];
        foreach ($movimentos as [$tankId, $litros]) {
            $totais[(int) $tankId] = ($totais[(int) $tankId] ?? 0) + $litros;
        }

        return $totais;
    }

    /** Nome da empresa para comparar: sem espaços a mais nem diferenças de maiúsculas. */
    private function chave(?string $nome): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $nome)));
    }

    /**
     * Dívida por empresa E por dono do tanque: o que a empresa tira de tanques de outro proprietário,
     * menos o que devolveu aos tanques desse mesmo proprietário. Ex.: a Portocargas abastece num tanque
     * da Bymoze → deve à Bymoze; devolver num tanque da FEM não abate essa dívida.
     * Tanques sem proprietário e saídas sem empresa não geram dívida.
     */
    private function saldosEmpresas(): array
    {
        $saidas = DB::table('fuel_logs')
            ->join('tanks', 'fuel_logs.tank_id', '=', 'tanks.id')
            ->selectRaw('fuel_logs.company, tanks.owner, SUM(fuel_logs.quantity) as litros, COUNT(*) as movimentos')
            ->groupBy('fuel_logs.company', 'tanks.owner')
            ->get();

        $devolucoes = DB::table('fuel_settlements')
            ->join('tanks', 'fuel_settlements.tank_id', '=', 'tanks.id')
            ->selectRaw('fuel_settlements.company, tanks.owner, SUM(fuel_settlements.quantity) as litros')
            ->groupBy('fuel_settlements.company', 'tanks.owner')
            ->get();

        $acertos = [];
        foreach ($devolucoes as $d) {
            $empresa = $this->chave($d->company);
            $dono    = $this->chave($d->owner);
            $acertos[$empresa][$dono] = ($acertos[$empresa][$dono] ?? 0) + (float) $d->litros;
        }

        $saldos = [];
        foreach ($saidas as $r) {
            $empresa = $this->chave($r->company);
            $dono    = $this->chave($r->owner);
            if (in_array($empresa, ['', 'n/a'], true) || $dono === '' || $empresa === $dono) {
                continue;
            }

            $saldos[$empresa] ??= ['empresa' => trim($r->company), 'movimentos' => 0, 'credores' => []];
            $saldos[$empresa]['movimentos'] += (int) $r->movimentos;
            $saldos[$empresa]['credores'][$dono] ??= ['nome' => trim($r->owner), 'saidas' => 0.0];
            $saldos[$empresa]['credores'][$dono]['saidas'] += (float) $r->litros;
        }

        foreach ($saldos as $empresa => &$s) {
            foreach ($s['credores'] as $dono => &$c) {
                // Só conta até ao que deve a este dono: o excesso não paga a dívida a outro
                $c['acertado'] = min($c['saidas'], $acertos[$empresa][$dono] ?? 0.0);
                $c['divida']   = $c['saidas'] - $c['acertado'];
            }
            unset($c);

            uasort($s['credores'], fn ($a, $b) => $b['divida'] <=> $a['divida']);
            foreach (['saidas', 'acertado', 'divida'] as $campo) {
                $s[$campo] = (float) array_sum(array_column($s['credores'], $campo));
            }
        }
        unset($s);

        uasort($saldos, fn ($a, $b) => $b['divida'] <=> $a['divida']);

        return $saldos;
    }

    /** Dívida de uma empresa ao dono de um tanque (mesma regra dos cartões). */
    private function dividaAoDono(string $empresa, ?string $dono): float
    {
        return $this->saldosEmpresas()[$this->chave($empresa)]['credores'][$this->chave($dono)]['divida'] ?? 0.0;
    }
}
