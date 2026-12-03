<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FuelEntry;
use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use App\Models\Tank;
use App\Services\AvisoAbastecimento;
use App\Services\MediasCombustivel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * API de combustível para o tablet (Next.js).
 * Cobre ver tanques, registar saída por camião e atestar.
 * Criação de tanques, devoluções, edição, eliminação e relatórios
 * são feitos só na central (Blade).
 *
 * Rotas:
 *   GET  /fuel          → index()
 *   POST /fuel/saidas   → storeSaida()
 *   POST /fuel/entradas → storeEntrada()
 */
class FuelApiController extends Controller
{
    private const PERMISSAO     = 'acesso combustivel';
    private const SEM_EMPRESA   = 'N/A';
    private const SEM_MOTORISTA = 'Não informado';

    /* ══════════════════════════════════════════════════════════
       ENDPOINTS
       ══════════════════════════════════════════════════════════ */

    /**
     * GET /fuel — tanques + movimentos de um dia, com filtros.
     *   ?data=YYYY-MM-DD (por defeito hoje)  &tipo=todos|saidas|entradas
     *   &tank_id=ID  &company=Nome  &q=texto (matrícula, motorista, empresa, fornecedor)
     */
    public function index(Request $request): JsonResponse
    {
        $this->autorizar($request);

        $filtros = $request->validate([
            'data'    => 'nullable|date_format:Y-m-d',
            'tipo'    => 'nullable|in:todos,saidas,entradas',
            'tank_id' => 'nullable|integer',
            'company' => 'nullable|string|max:100',
            'q'       => 'nullable|string|max:100',
        ]);

        $dia     = $filtros['data'] ?? now()->toDateString();
        $tipo    = $filtros['tipo'] ?? 'todos';
        $tankId  = $filtros['tank_id'] ?? null;
        $empresa = $filtros['company'] ?? null;
        $texto   = trim($filtros['q'] ?? '');

        $saidas = $tipo !== 'entradas'
            ? $this->consultarSaidas($dia, $tankId, $empresa, $texto)
            : collect();

        // Atestos não têm empresa: filtrar por empresa exclui-os.
        $entradas = ($tipo !== 'saidas' && ! $empresa)
            ? $this->consultarEntradas($dia, $tankId, $texto)
            : collect();

        $movimentos = $this->ordenarMovimentos($saidas->concat($entradas));

        return response()->json([
            'tanques'    => $this->tanques(),
            'movimentos' => $movimentos,
            'resumo'     => [
                'saidas'   => (float) $saidas->sum('quantity'),
                'entradas' => (float) $entradas->sum('quantity'),
                'registos' => $movimentos->count(),
            ],
            'empresas'   => $this->listarEmpresas(),
            'equipamentos' => FuelEquipamento::paraFormularios(),
            'destinos'   => FuelLog::destinos(),
        ]);
    }

    /** POST /fuel/saidas — registar abastecimento de um camião. */
    public function storeSaida(Request $request): JsonResponse
    {
        $this->autorizar($request);

        [$dados, $leitura, $tipo] = MediasCombustivel::validarSaida($request, [
            'tank_id'       => 'required|exists:tanks,id,deleted_at,NULL',
            'date'          => 'required|date',
            'plate'         => 'required|string|max:50',
            'start_counter' => 'required|numeric',
            'end_counter'   => 'required|numeric|gt:start_counter',
            'company'       => 'nullable|string|max:100',
            'driver'        => 'nullable|string|max:100',
            'destino'       => 'nullable|string|max:100',
            'notes'         => 'nullable|string|max:255',
        ], [
            'end_counter.gt' => 'O contador final tem de ser maior que o inicial.',
        ]);

        $quantidade = $dados['end_counter'] - $dados['start_counter'];
        $avisar = AvisoAbastecimento::escolhidos($request);

        [$log, $media] = DB::transaction(function () use ($dados, $quantidade, $request, $leitura, $tipo) {
            Tank::movimentar([$dados['tank_id'] => -$quantidade], 'end_counter');

            $log = FuelLog::create([
                'tank_id'       => $dados['tank_id'],
                'date'          => $dados['date'],
                'plate'         => $dados['plate'],
                // Campos opcionais podem nem vir no pedido, por isso o "?? null".
                'company'       => ($dados['company'] ?? null) ?: self::SEM_EMPRESA,
                'start_counter' => $dados['start_counter'],
                'end_counter'   => $dados['end_counter'],
                'quantity'      => $quantidade,
                'operator'      => $request->user()->name ?? 'Sistema',
                'driver'        => ($dados['driver'] ?? null) ?: self::SEM_MOTORISTA,
                'destino'       => trim($dados['destino'] ?? '') ?: null,
                'notes'         => ($dados['notes'] ?? null) ?: null,
            ] + $leitura);

            return [$log, app(MediasCombustivel::class)->depoisDe($log, FuelEquipamento::garantir($log, $tipo))];
        });

        AvisoAbastecimento::enviar($log, $avisar);

        return $this->criado(
            'Abastecimento registado: ' . $this->litros($quantidade) . '. ' . $media,
            ['log' => $log, 'avisados' => count($avisar)]
        );
    }

    /** GET /fuel/pessoas — quem se pode escolher para avisar de um abastecimento. */
    public function pessoas(Request $request): JsonResponse
    {
        $this->autorizar($request);

        return response()->json(['pessoas' => AvisoAbastecimento::pessoas($request->user())]);
    }

    /** POST /fuel/entradas — atesto (entrada de cisterna). */
    public function storeEntrada(Request $request): JsonResponse
    {
        $this->autorizar($request);

        $dados = $request->validate([
            'tank_id'  => 'required|exists:tanks,id,deleted_at,NULL',
            'date'     => 'required|date',
            'quantity' => 'required|numeric|min:1',
            'supplier' => 'nullable|string|max:255',
        ]);

        $entrada = DB::transaction(function () use ($dados) {
            Tank::movimentar([$dados['tank_id'] => (float) $dados['quantity']]);

            $entrada = FuelEntry::create([
                'date'     => $dados['date'],
                'quantity' => $dados['quantity'],
                'supplier' => $dados['supplier'] ?? null,
                'tank_id'  => $dados['tank_id'],
            ]);

            return $entrada;
        });

        return $this->criado(
            'Atesto registado: ' . $this->litros($dados['quantity']) . '.',
            ['entry' => $entrada]
        );
    }

    /* ══════════════════════════════════════════════════════════
       CONSULTAS (usadas pelo index)
       ══════════════════════════════════════════════════════════ */

    private function consultarSaidas(string $dia, ?int $tankId, ?string $empresa, string $texto): Collection
    {
        $q = DB::table('fuel_logs')
            ->leftJoin('tanks', 'fuel_logs.tank_id', '=', 'tanks.id')
            ->whereDate('fuel_logs.date', $dia)
            ->select(
                'fuel_logs.id', DB::raw("'SAÍDA' as tipo"), 'fuel_logs.date',
                'fuel_logs.plate as ident', 'fuel_logs.company', 'fuel_logs.quantity',
                'fuel_logs.driver', 'fuel_logs.operator',
                'fuel_logs.start_counter', 'fuel_logs.end_counter', 'fuel_logs.km', 'fuel_logs.horimetro', 'fuel_logs.destino', 'fuel_logs.notes',
                'tanks.nome as tanque', 'fuel_logs.created_at'
            );

        if ($tankId)  $q->where('fuel_logs.tank_id', $tankId);
        if ($empresa) $q->where('fuel_logs.company', $empresa);

        if ($texto !== '') {
            $q->where(function ($w) use ($texto) {
                $w->where('fuel_logs.plate', 'LIKE', "%{$texto}%")
                  ->orWhere('fuel_logs.driver', 'LIKE', "%{$texto}%")
                  ->orWhere('fuel_logs.company', 'LIKE', "%{$texto}%");
            });
        }

        return $q->get();
    }

    private function consultarEntradas(string $dia, ?int $tankId, string $texto): Collection
    {
        $q = DB::table('fuel_entries')
            ->leftJoin('tanks', 'fuel_entries.tank_id', '=', 'tanks.id')
            ->whereDate('fuel_entries.date', $dia)
            ->select(
                'fuel_entries.id', DB::raw("'ENTRADA' as tipo"), 'fuel_entries.date',
                'fuel_entries.supplier as ident', DB::raw('NULL as company'), 'fuel_entries.quantity',
                DB::raw('NULL as driver'), DB::raw('NULL as operator'),
                DB::raw('NULL as start_counter'), DB::raw('NULL as end_counter'), DB::raw('NULL as km'), DB::raw('NULL as horimetro'), DB::raw('NULL as destino'), DB::raw('NULL as notes'),
                'tanks.nome as tanque', 'fuel_entries.created_at'
            );

        if ($tankId)       $q->where('fuel_entries.tank_id', $tankId);
        if ($texto !== '') $q->where('fuel_entries.supplier', 'LIKE', "%{$texto}%");

        return $q->get();
    }

    /** Mais recentes primeiro (created_at, com o id como desempate). */
    private function ordenarMovimentos(Collection $movimentos): Collection
    {
        return $movimentos
            ->sortByDesc(fn ($m) => ($m->created_at ?? $m->date) . str_pad((string) $m->id, 10, '0', STR_PAD_LEFT))
            ->values();
    }

    private function listarEmpresas(): Collection
    {
        return DB::table('fuel_logs')
            ->whereNotNull('company')
            ->where('company', '!=', '')
            ->where('company', '!=', self::SEM_EMPRESA)
            ->distinct()->orderBy('company')->limit(60)
            ->pluck('company');
    }

    /* ══════════════════════════════════════════════════════════
       HELPERS
       ══════════════════════════════════════════════════════════ */

    private function autorizar(Request $request): void
    {
        abort_unless(
            $request->user() && $request->user()->can(self::PERMISSAO),
            403,
            'Sem permissão para o módulo de combustível.'
        );
    }

    private function tanques(): Collection
    {
        return Tank::all()->map(function ($t) {
            $stock      = (float) $t->stock_atual;
            $capacidade = (float) $t->capacidade;
            $pct        = $t->percentagem ?? ($capacidade > 0 ? ($stock / $capacidade) * 100 : 0);

            return [
                'id'          => $t->id,
                'nome'        => $t->nome,
                'owner'       => $t->owner,
                'stock_atual' => $stock,
                'capacidade'  => $capacidade,
                'percentagem' => round((float) $pct, 1),
            ];
        })->values();
    }

    private function litros(float|int|string $quantidade): string
    {
        return number_format((float) $quantidade, 0, ',', '.') . 'L';
    }

    /** Resposta 201 padrão das escritas: success + message + extras + tanques actualizados. */
    private function criado(string $mensagem, array $extra = []): JsonResponse
    {
        return response()->json(array_merge(
            ['success' => true, 'message' => $mensagem],
            $extra,
            ['tanques' => $this->tanques()]
        ), 201);
    }
}