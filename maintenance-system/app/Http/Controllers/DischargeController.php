<?php

namespace App\Http\Controllers;

use App\Models\Discharge;
use App\Models\DischargeOperation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DischargeController extends Controller
{
    /** A listagem vive agora dentro de cada operação. */
    public function index()
    {
        return redirect()->route('operations.index');
    }

    public function create(Request $request)
    {
        if (! $request->ajax() && ! $request->has('modal')) {
            return redirect()->route('operations.index');
        }

        $operation = DischargeOperation::findOrFail($request->query('operation_id'));
        abort_unless($operation->isActive(), 403, 'Inicie a operação antes de lançar camiões.');

        $items = $this->itensComSaldo($operation, null);

        return view('discharges.create', compact('operation', 'items'));
    }

    /**
     * Lançar um camião directamente na Central: entra já concluído, sem os 4 tempos
     * (esses ficam para o tablet). A assinatura e os pesos são opcionais.
     */
    public function store(Request $request)
    {
        $request->validate([
            'operation_id'     => 'required|exists:discharge_operations,id',
            'data'             => 'required|date',
            'motorista'        => 'required|string|max:100',
            'matricula'        => 'required|string|max:20',
            'transportadora'   => 'required|string|max:100',
            'numero_guia'      => 'required|string|unique:descargas,numero_guia',
            'tipo_atrelado'    => 'required|in:normal,link',
            'matricula_atrelado_1' => 'nullable|string|max:20',
            'matricula_atrelado_2' => 'nullable|string|max:20',
            'items'            => 'required|array',
            'items.*'          => 'nullable|numeric|min:0',
            'peso_bruto'       => 'nullable|numeric|min:0',
            'tara'             => 'nullable|numeric|min:0',
            'observacoes'      => 'nullable|string|max:500',
            'ticket_balanca'   => 'nullable|string|max:50',
            'assinatura'       => ['nullable', 'string', 'max:700000', function ($attr, $value, $fail) {
                $prefixo = 'data:image/png;base64,';
                $bin = str_starts_with($value, $prefixo) ? base64_decode(substr($value, strlen($prefixo)), true) : false;
                if ($bin === false || ! str_starts_with($bin, "\x89PNG")) {
                    $fail('A assinatura do motorista é inválida. Peça-lhe para assinar de novo.');
                }
            }],
        ]);

        $bruto = $request->filled('peso_bruto') ? (float) $request->peso_bruto : null;
        $tara  = $request->filled('tara') ? (float) $request->tara : null;
        if ($bruto !== null && $tara !== null && $bruto <= $tara) {
            throw ValidationException::withMessages(['peso_bruto' => 'O peso cheio tem de ser maior que o peso vazio.']);
        }

        $operation = DischargeOperation::findOrFail($request->operation_id);
        abort_unless($operation->isActive(), 403, 'A operação não está em curso.');

        $discharge = DB::transaction(function () use ($request, $bruto, $tara) {
            // Bloqueia a operação ANTES de ler o saldo: dois registos ao mesmo tempo não ultrapassam o plano
            $operation = DischargeOperation::lockForUpdate()->findOrFail($request->operation_id);
            abort_unless($operation->isActive(), 403, 'A operação não está em curso.');

            [$items, $qtys] = $this->quantidades($request, $operation, null);
            $transp = $this->resolverTransportadora($operation, $request->transportadora);
            $totais = $this->totais($items, $qtys);

            // As quantidades lançadas contam logo como confirmadas. Os tempos que acontecem na Central
            // ficam nos campos de sempre (hora do servidor), para o tablet continuar a ver tudo:
            //   ① registo = agora · ③ chegada à balança = 1.º peso · ④ fim = os dois pesos
            //   só um peso → "A pesar" (falta o outro); sem pesos ou com os dois → concluído
            $agora    = now();
            $algumPeso = $bruto !== null || $tara !== null;
            $completo  = $bruto !== null && $tara !== null;
            $aPesar    = $algumPeso && ! $completo;

            $discharge = Discharge::create([
                'operation_id'      => $operation->id,
                'data'              => $request->data,
                'motorista'         => $request->motorista,
                'matricula'         => $request->matricula,
                'transportadora'    => $transp,
                'tipo_atrelado'     => $request->tipo_atrelado,
                'matricula_atrelado_1' => $this->matriculasAtrelados($request, $request->tipo_atrelado)['matricula_atrelado_1'],
                'matricula_atrelado_2' => $this->matriculasAtrelados($request, $request->tipo_atrelado)['matricula_atrelado_2'],
                'numero_guia'       => $request->numero_guia,
                'registado_por'     => auth()->id(),
                'status'            => $aPesar ? 'weighing' : 'confirmed',
                'lancado_central'   => true,
                'confirmado_por'    => $aPesar ? null : auth()->id(),
                'carregado_em'      => $agora,
                'carregado_por'     => auth()->id(),
                'chegou_balanca_em'  => $algumPeso ? $agora : null,
                'chegou_balanca_por' => $algumPeso ? auth()->id() : null,
                'hora_chegada_balanca' => $algumPeso ? $agora->copy()->setTimezone('Africa/Maputo')->format('H:i:s') : null,
                'saiu_descarga_em'  => $completo ? $agora : null,
                'saiu_descarga_por' => $completo ? auth()->id() : null,
                'peso_bruto'        => $bruto,
                'peso_bruto_em'     => $bruto !== null ? $agora : null,
                'tara'              => $tara,
                'tara_em'           => $tara !== null ? $agora : null,
                'peso_liquido'      => $completo ? $bruto - $tara : null,
                'sacos_confirmados' => $totais['total_sacos'],
                'observacoes'       => $request->observacoes,
                'ticket_balanca'    => $request->filled('ticket_balanca') ? trim($request->ticket_balanca) : null,
            ] + $totais);

            $this->gravarItens($discharge, $qtys);
            $discharge->items()->update(['quantidade_confirmada' => DB::raw('quantidade')]);

            if ($request->filled('assinatura')) {
                $discharge->signature()->create([
                    'nome'         => $request->motorista,
                    'imagem'       => $request->assinatura,
                    'assinado_por' => auth()->id(),
                ]);
            }

            return $discharge;
        });

        $mensagem = match (true) {
            $discharge->status === 'weighing' && $discharge->peso_bruto !== null
                => '⏳ Camião lançado da Central e a pesar: peso cheio registado. Falta pesar o camião vazio.',
            $discharge->status === 'weighing'
                => '⏳ Camião lançado da Central e a pesar: peso vazio registado. Falta pesar o camião cheio.',
            default
                => '✅ Camião lançado e concluído (lançado directamente da Central).',
        };

        return redirect()->route('operations.show', $operation)->with('success', $mensagem);
    }

    /**
     * 2.º agente: conferiu os dados e arrastou a linha → "Em trânsito" (tempo ②).
     * Aceita pedido normal (Central) e JSON (tablet).
     */
    public function sairDoPorto(Request $request, Discharge $discharge)
    {
        abort_if($discharge->operation && $discharge->operation->isArchived(), 403, 'Operação arquivada.');

        DB::transaction(function () use ($discharge) {
            $d = Discharge::lockForUpdate()->findOrFail($discharge->id);

            if ($d->status !== 'loaded') {
                throw ValidationException::withMessages([
                    'status' => 'Este camião já saiu do porto.',
                ]);
            }

            $d->marcarEtapa('saiu_porto', auth()->id());
            $d->hora_saida_porto = now()->setTimezone('Africa/Maputo')->format('H:i'); // compatibilidade legado
            $d->status = 'in_transit';
            $d->save();
        });

        return $request->wantsJson()
            ? response()->json(['ok' => true, 'status' => 'in_transit'])
            : back()->with('success', '🚚 Camião em trânsito.');
    }

    public function show(Request $request, Discharge $discharge)
    {
        if (! $request->ajax() && ! $request->has('modal')) {
            return redirect()->route('operations.show', $discharge->operation_id);
        }

        $discharge->load(['items.operationItem', 'operation', 'registeredBy', 'confirmedBy', 'signature']);

        return view('discharges.show', compact('discharge'));
    }

    public function edit(Request $request, Discharge $discharge)
    {
        if (! $request->ajax() && ! $request->has('modal')) {
            return redirect()->route('operations.show', $discharge->operation_id);
        }

        $operation = $discharge->operation;
        abort_unless($operation && ! $operation->isArchived(), 403, 'Operação arquivada.');

        $items   = $this->itensComSaldo($operation, $discharge);
        $actuais = $discharge->items()->pluck('quantidade', 'operation_item_id');

        return view('discharges.edit', compact('discharge', 'operation', 'items', 'actuais'));
    }

    public function update(Request $request, Discharge $discharge)
    {
        $operation = $discharge->operation;
        abort_unless($operation && ! $operation->isArchived(), 403, 'Operação arquivada.');

        $request->validate([
            'data'             => 'required|date',
            'motorista'        => 'required|string|max:100',
            'matricula'        => 'required|string|max:20',
            'transportadora'   => 'required|string|max:100',
            'numero_guia'      => 'required|string|unique:descargas,numero_guia,' . $discharge->id,
            'tipo_atrelado'    => 'required|in:normal,link',
            'matricula_atrelado_1' => 'nullable|string|max:20',
            'matricula_atrelado_2' => 'nullable|string|max:20',
            'items'            => 'required|array',
            'items.*'          => 'nullable|numeric|min:0',
            // dados da balança (só vêm quando o camião já foi pesado)
            'observacoes'      => 'nullable|string|max:500',
            'peso_bruto'       => 'nullable|numeric|min:0',
            'tara'             => 'nullable|numeric|min:0',
            'ticket_balanca'   => 'nullable|string|max:50',
            'confirmados'      => 'nullable|array',
            'confirmados.*'    => 'nullable|numeric|min:0',
        ]);

        $editaBalanca = $request->has('peso_bruto') || $request->has('tara');
        if ($editaBalanca) {
            $bruto = $request->filled('peso_bruto') ? (float) $request->peso_bruto : null;
            $tara  = $request->filled('tara') ? (float) $request->tara : null;

            if ($bruto === null && $tara === null) {
                throw ValidationException::withMessages([
                    'peso_bruto' => 'Um camião já pesado precisa de pelo menos um peso (cheio ou vazio).',
                ]);
            }
            if ($bruto !== null && $tara !== null && $bruto <= $tara) {
                throw ValidationException::withMessages([
                    'peso_bruto' => 'O peso cheio tem de ser maior que o peso vazio.',
                ]);
            }
        }

        DB::transaction(function () use ($request, $discharge, $editaBalanca) {
            // Bloqueia a operação ANTES de ler o saldo: dois registos ao mesmo tempo não ultrapassam o plano
            $operation = DischargeOperation::lockForUpdate()->findOrFail($discharge->operation_id);
            abort_if($operation->isArchived(), 403, 'Operação arquivada.');

            [$items, $qtys] = $this->quantidades($request, $operation, $discharge);
            $transp = $this->resolverTransportadora($operation, $request->transportadora);

            $discharge->update([
                'data'           => $request->data,
                'motorista'      => $request->motorista,
                'matricula'      => $request->matricula,
                'transportadora' => $transp,
                'tipo_atrelado'  => $request->tipo_atrelado,
                'numero_guia'    => $request->numero_guia,
            ] + $this->matriculasAtrelados($request, $request->tipo_atrelado) + $this->totais($items, $qtys));

            $this->gravarItens($discharge, $qtys);

            // Lançado na Central: o que se lança é o confirmado
            if ($discharge->lancado_central) {
                $discharge->items()->update(['quantidade_confirmada' => DB::raw('quantidade')]);
                $discharge->update(['sacos_confirmados' => $discharge->total_sacos]);
            }

            if ($request->has('observacoes')) {
                $discharge->observacoes = $request->observacoes;
            }

            if ($editaBalanca) {
                $this->editarBalanca($request, $discharge);
            }

            $discharge->save();
        });

        return redirect()->route('operations.show', $operation)
            ->with('success', '✅ Descarga atualizada com sucesso!');
    }

    /**
     * Editar os dados da balança de um camião já pesado (pesos, ticket e quantidades confirmadas).
     * Recalcula o líquido e o estado (um peso → «A pesar», os dois → «Confirmado») e
     * guarda no histórico de edições o que mudou (de → para).
     */
    private function editarBalanca(Request $request, Discharge $discharge): void
    {
        $discharge->load('items.operationItem');
        $user = auth()->user();
        $num  = fn ($v) => $v === null ? null : rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');

        $bruto = $request->filled('peso_bruto') ? (float) $request->peso_bruto : null;
        $tara  = $request->filled('tara') ? (float) $request->tara : null;
        $ticket = $request->filled('ticket_balanca') ? trim($request->ticket_balanca) : null;

        $antes = [
            'peso_bruto'     => $discharge->peso_bruto !== null ? (float) $discharge->peso_bruto : null,
            'tara'           => $discharge->tara !== null ? (float) $discharge->tara : null,
            'ticket_balanca' => $discharge->ticket_balanca,
        ];
        $depois = ['peso_bruto' => $bruto, 'tara' => $tara, 'ticket_balanca' => $ticket];

        $alteracoes = [];
        foreach ($depois as $campo => $novo) {
            if ($antes[$campo] !== $novo) {
                $alteracoes[$campo] = [
                    'de'   => $campo === 'ticket_balanca' ? $antes[$campo] : $num($antes[$campo]),
                    'para' => $campo === 'ticket_balanca' ? $novo : $num($novo),
                ];
            }
        }

        if ($antes['peso_bruto'] !== $bruto) {
            $discharge->peso_bruto_em = $bruto !== null ? now() : null;
        }
        if ($antes['tara'] !== $tara) {
            $discharge->tara_em = $tara !== null ? now() : null;
        }

        // Quantidades confirmadas por produto
        if (is_array($request->input('confirmados'))) {
            $de = [];
            $para = [];
            $sacos = 0;
            foreach ($discharge->items as $item) {
                $v = $request->input("confirmados.{$item->operation_item_id}");
                $novo = ($v === null || $v === '') ? null : (float) $v;
                $velho = $item->quantidade_confirmada !== null ? (float) $item->quantidade_confirmada : null;
                if ($novo !== $velho) {
                    $nome = $item->operationItem->nome ?? "#{$item->operation_item_id}";
                    $de[]   = $nome . ': ' . ($num($velho) ?? '—');
                    $para[] = $nome . ': ' . ($num($novo) ?? '—');
                    $item->update(['quantidade_confirmada' => $novo]);
                }
                if ($novo !== null && $item->operationItem?->unidade === 'saco') {
                    $sacos += (int) $novo;
                }
            }
            if ($de) {
                $alteracoes['quantidades_confirmadas'] = ['de' => implode(' · ', $de), 'para' => implode(' · ', $para)];
                $discharge->sacos_confirmados = $sacos;
            }
        }

        $completo = $bruto !== null && $tara !== null;
        $discharge->peso_bruto     = $bruto;
        $discharge->tara           = $tara;
        $discharge->peso_liquido   = $completo ? $bruto - $tara : null;
        $discharge->ticket_balanca = $ticket;

        // Estado: só entre «A pesar» e «Confirmado» (não mexe em camiões já fechados)
        if (in_array($discharge->status, ['weighing', 'confirmed'], true)) {
            $discharge->status = $completo ? 'confirmed' : 'weighing';
            if ($completo) {
                $discharge->confirmado_por ??= $user?->id;
                if ($discharge->saiu_descarga_em === null) {
                    $discharge->marcarEtapa('saiu_descarga', $user?->id);
                }
            } else {
                $discharge->confirmado_por = null;
            }
        }

        if ($alteracoes) {
            $discharge->editado_por = $user?->id;
            $discharge->editado_em  = now();

            \App\Models\DischargeEdit::create([
                'discharge_id' => $discharge->id,
                'user_id'      => $user?->id,
                'user_nome'    => $user?->name,
                'alteracoes'   => $alteracoes,
            ]);
        }
    }

    /**
     * Pesagem na balança, em duas fases:
     *   1. o camião chega cheio  → regista-se o peso cheio (bruto) e as quantidades
     *   2. o camião volta vazio  → regista-se o peso vazio (tara)
     * Os pesos podem ser registados em qualquer ordem e em submissões separadas.
     *
     *  - 1.º peso recebido  → "A pesar" e tempo ③ (chegada à balança, hora do servidor)
     *  - os dois pesos      → "Confirmado" e tempo ④ (saída da descarga)
     * Um camião ainda "Carregado" (sem saída do porto) não pode ser pesado.
     *
     * Sinal vermelho (atraso porto → balança ≥ limite de config/operacoes.php):
     * a justificação do atraso é obrigatória e é validada AQUI, com a hora do servidor,
     * seja qual for o estado do ecrã.
     */
    public function confirm(Request $request, Discharge $discharge)
    {
        $discharge->load('items.operationItem', 'operation');
        abort_if($discharge->operation && $discharge->operation->isArchived(), 403, 'Operação arquivada.');

        if ($discharge->status === 'loaded') {
            throw ValidationException::withMessages([
                'status' => 'Falta confirmar a saída do porto (2.º agente) antes de pesar.',
            ]);
        }

        // as quantidades por produto só são obrigatórias na primeira passagem
        $jaTemQtd = $discharge->items->isNotEmpty()
            && $discharge->items->every(fn ($i) => $i->quantidade_confirmada !== null);

        $request->validate([
            'peso_bruto'          => 'nullable|numeric|min:0',
            'tara'                => 'nullable|numeric|min:0',
            'confirmados'         => [$jaTemQtd ? 'nullable' : 'required', 'array'],
            'confirmados.*'       => 'required|numeric|min:0',
            'observacoes'         => 'nullable|string|max:500',
            'atraso_motivo'       => 'nullable|in:' . implode(',', array_keys(Discharge::ATRASO_MOTIVOS)),
            'atraso_justificacao' => 'nullable|string|max:500',
        ]);

        // pesos finais = o que veio agora, ou o que já estava gravado
        $brutoActual = $discharge->peso_bruto !== null ? (float) $discharge->peso_bruto : null;
        $taraActual  = $discharge->tara !== null ? (float) $discharge->tara : null;

        $bruto = $request->filled('peso_bruto') ? (float) $request->peso_bruto : $brutoActual;
        $tara  = $request->filled('tara')       ? (float) $request->tara       : $taraActual;

        if ($bruto === null && $tara === null) {
            throw ValidationException::withMessages([
                'peso_bruto' => 'Registe pelo menos um peso (cheio ou vazio).',
            ]);
        }

        if ($bruto !== null && $tara !== null && $bruto <= $tara) {
            throw ValidationException::withMessages([
                'peso_bruto' => 'O peso cheio tem de ser maior que o peso vazio.',
            ]);
        }

        // Sinal vermelho e ainda sem justificação: tem de vir motivo.
        // Com azul/laranja (ou já justificado) o campo é ignorado.
        $exigeJustificacao = $discharge->exigeJustificacaoAtraso();
        $motivo = (string) $request->input('atraso_motivo', '');
        $texto  = trim((string) $request->input('atraso_justificacao', ''));

        if ($exigeJustificacao) {
            if ($motivo === '') {
                throw ValidationException::withMessages([
                    'atraso_motivo' => 'Justificação do atraso obrigatória: o camião chegou com sinal vermelho.',
                ]);
            }

            if ($motivo === 'outro' && mb_strlen($texto) < 5) {
                throw ValidationException::withMessages([
                    'atraso_justificacao' => 'Descreva o motivo do atraso (mínimo 5 caracteres).',
                ]);
            }
        }

        DB::transaction(function () use ($request, $discharge, $bruto, $tara, $brutoActual, $taraActual, $exigeJustificacao, $motivo, $texto) {
            // Quantidades confirmadas por produto (primeira passagem, ou correcção)
            if ($request->filled('confirmados')) {
                $sacosConfirmados = 0;

                foreach ($discharge->items as $item) {
                    $q = (float) $request->input("confirmados.{$item->operation_item_id}", 0);

                    $item->update(['quantidade_confirmada' => $q]);

                    if ($item->operationItem->unidade === 'saco') {
                        $sacosConfirmados += (int) $q;
                    }
                }

                $discharge->sacos_confirmados = $sacosConfirmados;
            }

            // ③ chegada à balança = hora do servidor no 1.º peso
            if ($discharge->chegou_balanca_em === null) {
                if ($discharge->lancado_central) {
                    // lançado na Central: não houve saída do porto marcada, fica só a chegada à balança
                    $discharge->chegou_balanca_em  = now();
                    $discharge->chegou_balanca_por = auth()->id();
                } else {
                    // registos antigos que nunca registaram a saída do porto
                    if ($discharge->saiu_porto_em === null) {
                        $discharge->marcarEtapa('saiu_porto', auth()->id());
                    }
                    $discharge->marcarEtapa('chegou_balanca', auth()->id());
                }
                $discharge->hora_chegada_balanca = now()->setTimezone('Africa/Maputo')->format('H:i:s');
            }

            // Justificação do atraso (só quando o camião chegou com sinal vermelho)
            if ($exigeJustificacao) {
                $discharge->atraso_motivo          = $motivo;
                $discharge->atraso_justificacao    = $motivo === 'outro' ? $texto : null;
                $discharge->atraso_justificado_por = auth()->id();
                $discharge->atraso_justificado_em  = now();
            }

            // só carimba a hora da pesagem quando o peso é novo ou foi alterado
            if ($request->filled('peso_bruto') && $bruto !== $brutoActual) {
                $discharge->peso_bruto_em = now();
            }
            if ($request->filled('tara') && $tara !== $taraActual) {
                $discharge->tara_em = now();
            }

            $completo = $bruto !== null && $tara !== null;

            // ④ saída da descarga = fim da pesagem do camião vazio
            if ($completo) {
                $discharge->marcarEtapa('saiu_descarga', auth()->id());
            }

            $discharge->peso_bruto     = $bruto;
            $discharge->tara           = $tara;
            $discharge->peso_liquido   = $completo ? $bruto - $tara : null;
            $discharge->observacoes    = $request->observacoes;
            $discharge->status         = $completo ? 'confirmed' : 'weighing';
            $discharge->confirmado_por = $completo ? auth()->id() : null;

            $discharge->calculateTransportTime();
            $discharge->save();
        });

        // recarrega para avaliar a divergência com o que ficou gravado
        $discharge->refresh()->load('items');
        $divergencia = $discharge->hasDivergence();

        $message = match (true) {
            $discharge->status === 'weighing' && $discharge->peso_bruto !== null
                => '⏳ Peso cheio registado. Falta pesar o camião vazio.' . ($divergencia ? ' ⚠️ Há divergência nas quantidades.' : ''),
            $discharge->status === 'weighing'
                => '⏳ Peso vazio registado. Falta pesar o camião cheio.' . ($divergencia ? ' ⚠️ Há divergência nas quantidades.' : ''),
            $divergencia
                => '⚠️ Confirmado com divergência entre o registado no porto e a balança!',
            default
                => '✅ Descarga confirmada com sucesso!',
        };

        return redirect()->route('operations.show', $discharge->operation_id)
            ->with('success', $message)
            ->with('ticket_url', route('discharges.ticket', $discharge));
    }

    /** Ticket de confirmação (imprimível), com a assinatura do motorista. */
    public function ticket(Discharge $discharge)
    {
        $discharge->load(['operation', 'items.operationItem', 'signature', 'registeredBy', 'confirmedBy']);

        return view('discharges.ticket', compact('discharge'));
    }

    public function destroy(Discharge $discharge)
    {
        $operation = $discharge->operation;
        abort_if($operation && $operation->isArchived(), 403, 'Operação arquivada.');

        $discharge->delete(); // discharge_items apagam em cascata

        return redirect()->route('operations.show', $discharge->operation_id)
            ->with('success', '🗑️ Registo eliminado.');
    }

    /* ───────────────────────── helpers ───────────────────────── */

    /**
     * Produtos do plano com o saldo por lançar.
     * $ignorar = camião a ignorar no cálculo (ao editar, para não contar duas vezes).
     */
    private function itensComSaldo(DischargeOperation $operation, ?Discharge $ignorar)
    {
        return $operation->items()
            ->withSum(['dischargeItems as registado' => function ($q) use ($ignorar) {
                if ($ignorar) {
                    $q->where('discharge_id', '!=', $ignorar->id);
                }
            }], 'quantidade')
            ->get();
    }

    /**
     * Lê items[<id do produto>] = quantidade, valida contra o plano e devolve
     * [produtos indexados por id, quantidades > 0 por id].
     */
    private function quantidades(Request $request, DischargeOperation $operation, ?Discharge $ignorar): array
    {
        $items = $this->itensComSaldo($operation, $ignorar)->keyBy('id');
        $input = $request->input('items', []);

        $qtys  = [];
        $erros = [];

        foreach ($items as $id => $it) {
            $q = (float) ($input[$id] ?? 0);
            if ($q <= 0) {
                continue;
            }

            if ($it->unidade === 'saco' && floor($q) != $q) {
                $erros["items.$id"] = "{$it->nome}: indique um número inteiro de sacos.";
                continue;
            }

            $saldo = (float) $it->quantidade - (float) ($it->registado ?? 0);
            if ($q > $saldo + 0.0005) {
                $erros["items.$id"] = sprintf(
                    '%s: ultrapassa o plano da operação. Saldo disponível: %s %s.',
                    $it->nome,
                    rtrim(rtrim(number_format($saldo, 3, ',', '.'), '0'), ','),
                    $it->unidade_label
                );
                continue;
            }

            $qtys[$id] = $q;
        }

        if (! $erros && ! $qtys) {
            $erros['items'] = 'Indique a quantidade de pelo menos um produto.';
        }

        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return [$items, $qtys];
    }

    /**
     * Se a operação tem lista de transportadoras e esta não consta, acrescenta-a
     * marcada como "extra" (aparece a laranja). Devolve o nome canónico.
     * Sem lista definida, o campo é livre e nada é marcado.
     */
    /** Matrículas dos atrelados, limpas e em maiúsculas; o atrelado normal só tem uma. */
    private function matriculasAtrelados(Request $request, ?string $tipo): array
    {
        $limpa = fn ($v) => ($v = mb_strtoupper(trim((string) $v))) !== '' ? $v : null;

        return [
            'matricula_atrelado_1' => $limpa($request->input('matricula_atrelado_1')),
            'matricula_atrelado_2' => $tipo === 'link' ? $limpa($request->input('matricula_atrelado_2')) : null,
        ];
    }

    private function resolverTransportadora(DischargeOperation $operation, string $nome): string
    {
        $nome  = trim(preg_replace('/\s+/', ' ', $nome));
        $lista = $operation->transportadoras ?? [];

        if (! $lista) {
            return $nome;
        }

        foreach ($lista as $t) {
            if (mb_strtolower($t['nome']) === mb_strtolower($nome)) {
                return $t['nome'];
            }
        }

        $lista[] = ['nome' => $nome, 'extra' => true];
        $operation->update(['transportadoras' => $lista]);

        return $nome;
    }

    /** Grava/actualiza as linhas do camião e remove as que ficaram a zero. */
    private function gravarItens(Discharge $discharge, array $qtys): void
    {
        $existentes = $discharge->items()->get()->keyBy('operation_item_id');

        foreach ($qtys as $id => $q) {
            if ($row = $existentes->get($id)) {
                $row->update(['quantidade' => $q]);
            } else {
                $discharge->items()->create(['operation_item_id' => $id, 'quantidade' => $q]);
            }
        }

        $discharge->items()->whereNotIn('operation_item_id', array_keys($qtys))->delete();
    }

    /**
     * Totais do camião. Mantém também as colunas antigas (sacos_alta, etc.)
     * para produtos chamados "Alta" / "Baixa", para não partir dashboards/API existentes.
     */
    private function totais($items, array $qtys): array
    {
        $t = [
            'total_sacos'         => 0,
            'peso_total_estimado' => 0,
            'sacos_alta'          => 0, 'peso_saco_alta'  => 0, 'total_alta'  => 0,
            'sacos_baixa'         => 0, 'peso_saco_baixa' => 0, 'total_baixa' => 0,
        ];

        foreach ($qtys as $id => $q) {
            $it = $items[$id];
            $kgPorUnidade = $it->unidade === 'tonelada' ? 1000 : (float) $it->peso_unitario_kg;
            $peso = $q * $kgPorUnidade;

            $t['peso_total_estimado'] += $peso;
            if ($it->unidade === 'saco') {
                $t['total_sacos'] += (int) $q;
            }

            $nome = mb_strtolower(trim($it->nome));
            if ($nome === 'alta') {
                $t['sacos_alta'] = (int) $q; $t['peso_saco_alta'] = $kgPorUnidade; $t['total_alta'] = $peso;
            } elseif ($nome === 'baixa') {
                $t['sacos_baixa'] = (int) $q; $t['peso_saco_baixa'] = $kgPorUnidade; $t['total_baixa'] = $peso;
            }
        }

        return $t;
    }
}