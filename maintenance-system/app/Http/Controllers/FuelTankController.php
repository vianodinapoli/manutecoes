<?php

namespace App\Http\Controllers;

use App\Models\FuelEntry;
use App\Models\FuelLog;
use App\Models\Tank;
use App\Models\TankHistory;
use App\Services\DividasCombustivel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Criar, editar, apagar e reactivar tanques. Tudo fica no histórico. */
class FuelTankController extends Controller
{
    private const MIN_JUSTIFICACAO = 10;

    public function store(Request $request)
    {
        $data = $request->validate([
            'nome'        => ['required', 'string', 'max:100', $this->nomeUnico()],
            'owner'       => 'required|string|max:100',
            'capacidade'  => 'required|numeric|min:1',
            'stock_atual' => 'nullable|numeric|min:0|lte:capacidade',
        ], [
            'nome.unique'     => 'Já existe um tanque com esse nome.',
            'stock_atual.lte' => 'O stock actual não pode ser maior que a capacidade.',
        ]);

        DB::transaction(function () use ($data) {
            $tank = Tank::create(['stock_atual' => $data['stock_atual'] ?? 0] + $data);
            $tank->registar('criado', null, ['owner' => $tank->owner, 'capacidade' => $tank->capacidade]);
        });

        return redirect()->route('fuel.index')->with('success', 'Tanque "' . $data['nome'] . '" criado com sucesso.');
    }

    /** Nome, proprietário e capacidade. O stock só muda por movimentos. */
    public function update(Request $request, Tank $tank)
    {
        $data = $request->validate([
            'nome'         => ['required', 'string', 'max:100', $this->nomeUnico($tank, $request->input('nome'))],
            'owner'        => 'required|string|max:100',
            'capacidade'   => 'required|numeric|min:1',
            'justificacao' => 'nullable|string|max:500',
        ], [
            'nome.unique' => 'Já existe um tanque com esse nome.',
        ]);

        $alterou = DB::transaction(function () use ($data, $tank) {
            $tank = Tank::lockForUpdate()->findOrFail($tank->id);

            if ($data['capacidade'] < $tank->stock_atual) {
                throw ValidationException::withMessages(['capacidade' => 'A capacidade não pode ser menor que o stock actual.']);
            }

            $justificacao = trim($data['justificacao'] ?? '');
            $mudaDono = $tank->owner && DividasCombustivel::chave($tank->owner) !== DividasCombustivel::chave($data['owner']);

            // Mudar de dono refaz as dívidas já registadas neste tanque
            if ($mudaDono && mb_strlen($justificacao) < self::MIN_JUSTIFICACAO) {
                throw ValidationException::withMessages([
                    'justificacao' => 'Mudar o proprietário refaz as dívidas deste tanque: justifique (mínimo ' . self::MIN_JUSTIFICACAO . ' caracteres).',
                ]);
            }

            $tank->fill(['nome' => $data['nome'], 'owner' => $data['owner'], 'capacidade' => $data['capacidade']]);
            $mudancas = [];
            foreach (array_keys($tank->getDirty()) as $campo) {
                $mudancas[$campo] = ['de' => $tank->getOriginal($campo), 'para' => $tank->$campo];
            }
            if (! $mudancas) {
                return false;
            }

            $tank->save();
            $tank->registar('editado', $justificacao ?: null, ['alteracoes' => $mudancas]);

            return true;
        });

        return $this->resposta($request, $alterou ? 'Tanque "' . $data['nome'] . '" atualizado.' : 'Nada foi alterado.');
    }

    /**
     * Apaga (tira de uso) um tanque. Os movimentos e as dívidas mantêm-se.
     *  - com stock (ou stock negativo), ou se for o único tanque de um dono a quem devem → justificação obrigatória
     *  - com combustível → diz-se também para onde vai: transferido para outro tanque, ou dado como baixa
     */
    public function destroy(Request $request, Tank $tank, DividasCombustivel $dividas)
    {
        $this->autorizar($request);

        $data = $request->validate([
            'stock_visto'  => 'required|numeric',
            'justificacao' => 'nullable|string|max:500',
            'destino'      => 'nullable|in:transferir,baixa',
            'destino_id'   => ['nullable', 'integer', 'required_if:destino,transferir', Rule::notIn([$tank->id]),
                               Rule::exists('tanks', 'id')->whereNull('deleted_at')],
        ], [
            'destino_id.required_if' => 'Escolha o tanque que recebe o combustível.',
            'destino_id.exists'      => 'Escolha um tanque em uso para receber o combustível.',
            'destino_id.not_in'      => 'Escolha outro tanque para receber o combustível.',
        ]);

        $mensagem = DB::transaction(function () use ($data, $tank, $dividas) {
            $tank  = Tank::lockForUpdate()->findOrFail($tank->id);
            $stock = $tank->stock_atual;
            $fmt   = fn ($n) => number_format($n, 0, ',', '.') . 'L';

            // Alguém abasteceu enquanto o ecrã estava aberto: a decisão tem de ser sobre o stock real
            if (abs($stock - $data['stock_visto']) > 0.0001) {
                throw ValidationException::withMessages([
                    'stock_visto' => "O stock mudou entretanto para {$fmt($stock)}. Actualize a página e confirme de novo.",
                ]);
            }

            $divida       = $tank->unicoDoDono() ? $dividas->totalAoDono($tank->owner) : 0.0;
            $justificacao = trim($data['justificacao'] ?? '');

            if (($stock != 0 || $divida > 0) && mb_strlen($justificacao) < self::MIN_JUSTIFICACAO) {
                throw ValidationException::withMessages(['justificacao' => match (true) {
                    $stock > 0 => "O tanque ainda tem {$fmt($stock)}: justifique porque o apaga (mínimo " . self::MIN_JUSTIFICACAO . ' caracteres).',
                    $stock < 0 => "O tanque está negativo ({$fmt($stock)}): justifique porque o apaga (mínimo " . self::MIN_JUSTIFICACAO . ' caracteres).',
                    default    => "Ainda devem {$fmt($divida)} a {$tank->owner} e este é o único tanque dele: justifique (mínimo " . self::MIN_JUSTIFICACAO . ' caracteres).',
                }]);
            }

            $destino = $data['destino'] ?? null;
            if ($stock > 0 && ! $destino) {
                throw ValidationException::withMessages(['destino' => "Indique o que acontece aos {$fmt($stock)} que estão no tanque."]);
            }

            $detalhes = array_filter(['divida_ao_dono' => $divida ?: null]);
            $extra    = '';

            if ($stock > 0 && $destino === 'transferir') {
                $para = $this->transferir($tank, (int) $data['destino_id'], $stock);
                $detalhes += ['destino' => 'transferir', 'litros' => $stock, 'destino_id' => $para->id, 'destino_nome' => $para->nome];
                $extra = " {$fmt($stock)} passaram para {$para->nome}.";
            } elseif ($stock > 0) {
                $detalhes += ['destino' => 'baixa', 'litros' => $stock];
                $extra = " {$fmt($stock)} dados como baixa.";
            }

            // O registo guarda o stock que havia ANTES de apagar
            $tank->stock_atual = $stock;
            $tank->registar('apagado', $justificacao ?: null, $detalhes);
            $tank->refresh()->delete();

            return "Tanque \"{$tank->nome}\" apagado e registado no histórico.{$extra}";
        });

        return $this->resposta($request, $mensagem);
    }

    /** Volta a pôr em uso um tanque apagado. */
    public function restore(Request $request, int $id)
    {
        $this->autorizar($request);

        $nome = DB::transaction(function () use ($id) {
            $tank = Tank::onlyTrashed()->lockForUpdate()->findOrFail($id);

            if (Tank::where('nome', $tank->nome)->exists()) {
                throw ValidationException::withMessages(['nome' => "Já há um tanque em uso chamado \"{$tank->nome}\". Mude-lhe o nome primeiro."]);
            }

            $tank->restore();
            $tank->registar('reactivado');

            return $tank->nome;
        });

        return $this->resposta($request, "Tanque \"{$nome}\" reactivado.");
    }

    public function historico()
    {
        return view('fuel._historico_tanques', [
            'registos' => TankHistory::with('tank')->latest('id')->limit(200)->get(),
            'apagados' => Tank::onlyTrashed()->orderByDesc('deleted_at')->get(),
        ]);
    }

    /* ── helpers ── */

    /** Passa o combustível para outro tanque, com os dois movimentos registados. */
    private function transferir(Tank $de, int $paraId, float $litros): Tank
    {
        $para = Tank::lockForUpdate()->findOrFail($paraId);
        Tank::movimentar([$de->id => -$litros, $para->id => $litros], 'destino_id');

        FuelLog::create([
            'tank_id' => $de->id, 'date' => now('Africa/Maputo')->toDateString(), 'plate' => 'TRANSFERÊNCIA',
            // dono diferente: fica em dívida, como em qualquer outra saída
            'company' => $para->owner ?: 'N/A',
            'start_counter' => 0, 'end_counter' => $litros, 'quantity' => $litros,
            'operator' => auth()->user()->name, 'driver' => 'Não informado',
            'notes' => mb_substr("Transferido para {$para->nome} ao apagar o tanque", 0, 255),
        ]);
        FuelEntry::create([
            'tank_id' => $para->id, 'date' => now('Africa/Maputo')->toDateString(), 'quantity' => $litros,
            'supplier' => mb_substr("Transferência de {$de->nome}", 0, 255),
        ]);

        return $para;
    }

    /** Nome único entre os tanques em uso. Dois antigos repetidos: só se valida quando o nome muda. */
    private function nomeUnico(?Tank $tank = null, ?string $novo = null)
    {
        $regra = Rule::unique('tanks', 'nome')->whereNull('deleted_at');

        return $tank ? $regra->ignore($tank->id)->where(
            fn ($q) => $novo === $tank->nome ? $q->whereRaw('1 = 0') : $q
        ) : $regra;
    }

    private function autorizar(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['super-admin', 'admin', 'gestor']), 403, 'Só gestores e super admins podem apagar ou reactivar tanques.');
    }

    private function resposta(Request $request, string $mensagem)
    {
        if (! $request->expectsJson()) {
            return redirect()->route('fuel.index')->with('success', $mensagem);
        }

        session()->flash('success', $mensagem);

        return response()->json(['success' => true, 'message' => $mensagem]);
    }
}
