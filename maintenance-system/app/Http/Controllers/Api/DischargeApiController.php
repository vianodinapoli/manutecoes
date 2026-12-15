<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\RegistaDescargas;
use App\Http\Controllers\Controller;
use App\Models\Discharge;
use App\Models\DischargeOperation;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DischargeApiController extends Controller
{
    use RegistaDescargas;

    public function operations()
    {
        // Em curso primeiro; as planeadas aparecem no tablet só para consulta.
        return DischargeOperation::open()
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest()->get()
            ->map(fn ($op) => $this->operationPayload($op))
            ->values();
    }

    public function operation(DischargeOperation $operation)
    {
        return $this->operationPayload($operation);
    }

    /** O tablet pergunta, enquanto se escreve, se o número da guia já está registado (a guia é única). */
    public function verificarGuia(Request $request)
    {
        $numero = trim((string) $request->query('numero'));
        if ($numero === '') {
            return response()->json(['existe' => false]);
        }

        $d = Discharge::with('operation:id,navio')->where('numero_guia', $numero)->latest('id')->first();

        return response()->json([
            'existe' => (bool) $d,
            'camiao' => $d ? [
                'matricula' => $d->matricula,
                'navio'     => $d->operation?->navio,
                'data'      => $d->data?->format('d/m/Y'),
            ] : null,
        ]);
    }

    /** Nomes de motoristas parecidos com o que se escreve (motoristas registados e os já usados nas descargas). */
    public function sugestoesMotorista(Request $request)
    {
        $q = trim(preg_replace('/\s+/', ' ', (string) $request->query('q')));
        if (mb_strlen($q) < 2) {
            return response()->json(['nomes' => []]);
        }
        $like = '%' . mb_strtolower($q) . '%';

        $registados = \App\Models\Motorista::whereRaw('LOWER(nome) LIKE ?', [$like])
            ->orderBy('nome')->limit(8)->pluck('nome');
        $usados = Discharge::whereRaw('LOWER(motorista) LIKE ?', [$like])
            ->select('motorista')->groupBy('motorista')
            ->orderByRaw('COUNT(*) DESC')->limit(8)->pluck('motorista');

        $nomes = $registados->merge($usados)
            ->map(fn ($n) => mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) $n))))
            ->filter()->unique()
            // os que começam pelo que se escreveu primeiro
            ->sortBy(fn ($n) => str_starts_with($n, mb_strtoupper($q)) ? 0 : 1)
            ->take(6)->values();

        return response()->json(['nomes' => $nomes]);
    }

    public function store(Request $request)
    {
        // No tablet escreve-se tudo em maiúsculas
        $request->merge(collect(['motorista', 'matricula', 'numero_guia', 'transportadora', 'matricula_atrelado_1', 'matricula_atrelado_2', 'observacoes'])
            ->filter(fn ($k) => is_string($request->input($k)))
            ->mapWithKeys(fn ($k) => [$k => mb_strtoupper(trim($request->input($k)))])
            ->all());

        // Reenvio do tablet (o servidor já guardou mas a resposta perdeu-se):
        // devolve o registo que já existe, sem criar outro e sem validar a guia de novo.
        $uuid = $request->input('client_uuid');
        $uuid = is_string($uuid) ? Str::lower($uuid) : $uuid;
        if (Str::isUuid($uuid) && $existente = Discharge::where('client_uuid', $uuid)->first()) {
            return $this->respostaRegistada($existente, true);
        }

        $request->validate([
            'client_uuid'      => 'nullable|uuid',
            'operation_id'     => 'required|exists:discharge_operations,id',
            'data'             => 'required|date',
            'motorista'        => 'required|string|max:100',
            'matricula'        => 'required|string|max:20',
            'transportadora'   => 'required|string|max:100',
            'numero_guia'      => 'required|string|unique:descargas,numero_guia',
            'tipo_atrelado'    => 'required|in:normal,link',
            'matricula_atrelado_1' => 'nullable|string|max:20',
            'matricula_atrelado_2' => 'nullable|string|max:20',
            'observacoes'      => 'nullable|string|max:500',
            'items'            => 'required|array',
            'items.*'          => 'nullable|numeric|min:0',
            'assinatura'       => ['required', 'string', 'max:700000', function ($attr, $value, $fail) {
                $prefixo = 'data:image/png;base64,';
                $bin = str_starts_with($value, $prefixo) ? base64_decode(substr($value, strlen($prefixo)), true) : false;
                if ($bin === false || ! str_starts_with($bin, "\x89PNG")) {
                    $fail('A assinatura do motorista é inválida. Peça-lhe para assinar de novo.');
                }
            }],
        ], [
            'assinatura.required'    => 'A assinatura do motorista é obrigatória.',
            'tipo_atrelado.required' => 'Escolha o tipo de atrelado (normal ou link).',
            'tipo_atrelado.in'       => 'Escolha o tipo de atrelado (normal ou link).',
        ]);

        $operation = DischargeOperation::findOrFail($request->operation_id);
        abort_unless($operation->isActive(), 403, 'A operação não está em curso.');

        try {
            $discharge = DB::transaction(function () use ($request, $uuid) {
                // Bloqueia a operação ANTES de ler o saldo: dois registos ao mesmo tempo não ultrapassam o plano
                $operation = DischargeOperation::lockForUpdate()->findOrFail($request->operation_id);
                abort_unless($operation->isActive(), 403, 'A operação não está em curso.');

                [$items, $qtys] = $this->quantidades($request, $operation, null);
                $transp = $this->resolverTransportadora($operation, $request->transportadora);

                $discharge = new Discharge([
                    'operation_id'     => $operation->id,
                    'data'             => $request->data,
                    'motorista'        => $request->motorista,
                    'matricula'        => $request->matricula,
                    'transportadora'   => $transp,
                    'tipo_atrelado'    => $request->tipo_atrelado,
                    'observacoes'      => $request->filled('observacoes') ? trim($request->observacoes) : null,
                    'numero_guia'      => $request->numero_guia,
                    'registado_por'    => auth()->id(),
                    'status'           => 'loaded',
                    // Hora do toque no tablet (pode ter sido registado sem rede e enviado mais tarde)
                    'carregado_em'     => $this->horaDoTablet($request->input('carregado_em')),
                    'carregado_por'    => auth()->id(),
                ] + $this->matriculasAtrelados($request, $request->tipo_atrelado) + $this->totais($items, $qtys));
                $discharge->client_uuid = $uuid ?: null;
                $discharge->save();

                $this->gravarItens($discharge, $qtys);

                $discharge->signature()->create([
                    'nome'         => $request->motorista,
                    'imagem'       => $request->assinatura,
                    'assinado_por' => auth()->id(),
                ]);

                return $discharge;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dois envios simultâneos do mesmo registo: o outro ganhou, devolve esse.
            $existente = $uuid ? Discharge::where('client_uuid', $uuid)->first() : null;
            if (! $existente) {
                throw $e;
            }

            return $this->respostaRegistada($existente, true);
        }

        return $this->respostaRegistada($discharge, false);
    }

    private function respostaRegistada(Discharge $discharge, bool $duplicado)
    {
        return response()->json([
            'id'        => $discharge->id,
            'status'    => $discharge->status,
            'message'   => 'Camião carregado e registado. Aguarda a saída do porto.',
            'duplicado' => $duplicado,
        ], $duplicado ? 200 : 201);
    }

    /**
     * 2.º agente conferiu os dados e deslizou a linha para a direita
     * → "Em trânsito" (tempo ②). Hora do servidor, não a do tablet.
     */
    public function saidaPorto(Request $request, Discharge $discharge)
    {
        abort_if($discharge->operation && $discharge->operation->isArchived(), 403, 'Operação arquivada.');

        // Hora real do deslize (o tablet pode ter estado sem rede e enviar mais tarde)
        $em = $this->horaDoTablet($request->input('em'));

        $d = DB::transaction(function () use ($discharge, $em) {
            $d = Discharge::lockForUpdate()->findOrFail($discharge->id);

            if ($d->status !== 'loaded') {
                // Já tinha avançado (outro tablet, ou este mesmo pedido enviado de novo): não é erro.
                if (in_array($d->status, ['in_transit', 'weighing', 'confirmed', 'finished'], true)) {
                    if ($d->saiu_porto_em === null && $d->carregado_em !== null) {
                        $d->marcarEtapa('saiu_porto', auth()->id(), $this->naoAntesDe($em, $d->carregado_em));
                        $d->save();
                    }
                    $d->setAttribute('ja_tinha_saido', true);

                    return $d;
                }
                throw ValidationException::withMessages([
                    'status' => 'Este camião ainda não está carregado.',
                ]);
            }

            $em = $this->naoAntesDe($em, $d->carregado_em);
            $d->marcarEtapa('saiu_porto', auth()->id(), $em);
            $d->hora_saida_porto = $em->copy()->setTimezone('Africa/Maputo')->format('H:i'); // compatibilidade legado
            $d->status = 'in_transit';
            $d->save();

            return $d;
        });

        return response()->json([
            'ok'            => true,
            'id'            => $d->id,
            'status'        => $d->status,
            'ja'            => (bool) $d->getAttribute('ja_tinha_saido'),
            'saiu_porto_em' => $d->saiu_porto_em?->toIso8601String(),
        ]);
    }

    /** Hora enviada pelo tablet: aceite até 3 dias para trás; no futuro ou inválida, conta agora. */
    private function horaDoTablet(mixed $valor): Carbon
    {
        try {
            $t = $valor ? Carbon::parse((string) $valor) : null;
        } catch (\Throwable) {
            $t = null;
        }
        if (! $t || $t->gt(now()->addMinutes(2)) || $t->lt(now()->subDays(3))) {
            return now();
        }

        return $t->min(now())->utc();
    }

    /** Uma etapa nunca fica antes da anterior (relógio do tablet adiantado/atrasado). */
    private function naoAntesDe(Carbon $em, mixed $anterior): Carbon
    {
        return $anterior ? $em->max(Carbon::parse($anterior)) : $em;
    }

    private function operationPayload(DischargeOperation $op): array
    {
        $camioes   = $op->discharges()->count();
        $pendentes = $op->discharges()->whereIn('status', ['loaded', 'pending', 'in_transit'])->count();
        $recebido  = (float) $op->discharges()->sum('peso_liquido');

        $ts = $op->discharges()
            ->whereIn('status', ['pending', 'in_transit'])
            ->get()
            ->map(function ($d) {
                if ($d->saiu_porto_em) {
                    return $d->saiu_porto_em->timestamp;
                }
                if ($d->hora_saida_porto) {
                    return Carbon::parse(
                        $d->data->format('Y-m-d') . ' ' . substr((string) $d->hora_saida_porto, 0, 5),
                        'Africa/Maputo'
                    )->timestamp;
                }
                return null;
            })
            ->filter()
            ->min();

        return [
            'id'              => $op->id,
            'navio'           => $op->navio,
            'empresa'         => $op->empresa,
            'bl'              => $op->bl,
            'factura'         => $op->factura,
            'data_chegada'    => $op->data_chegada ? $op->data_chegada->format('d/m/Y') : null,
            'status'          => $op->status,
            'conferencia'     => $op->conferenciaPayload(),
            'esperado_ton'    => (float) $op->quantidade_esperada,
            // normal até este peso estimado (t); acima é link. Definido na central, por operação.
            'limite_atrelado_t' => $op->limiteAtreladoT(),
            'recebido_ton'    => round($recebido / 1000, 3),
            'camioes_count'   => $camioes,
            'camioes_distintos' => \App\Models\Discharge::camioesDistintos($op->discharges()->get(['id', 'matricula'])),
            'pendentes_count' => $pendentes,
            'pendente_desde'  => $ts ? $ts * 1000 : null,
            // só as registadas pela central (as «extra» foram escritas no tablet sem estar na lista)
            'transportadoras' => collect($op->transportadoras ?? [])->reject(fn ($t) => ! empty($t['extra']))->pluck('nome')->values(),
            'locais'          => $op->locations()->get()
                ->sortByDesc(fn ($l) => (int) $l->pivot->principal)
                ->map(fn ($l) => [
                    'id'        => $l->id,
                    'nome'      => $l->nome,
                    'tipo'      => $l->tipo,
                    'principal' => (bool) $l->pivot->principal,
                ])->values(),
            'items'           => $this->itensComSaldo($op, null)->map(fn ($it) => [
                'id'               => $it->id,
                'nome'             => $it->nome,
                'unidade'          => $it->unidade,
                'unidade_label'    => $it->unidade_label,
                'peso_unitario_kg' => (float) $it->peso_unitario_kg,
                'plano'            => (float) $it->quantidade,
                'registado'        => (float) ($it->registado ?? 0),
                'saldo'            => (float) $it->quantidade - (float) ($it->registado ?? 0),
            ])->values(),
        ];
    }
}
