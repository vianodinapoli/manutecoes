<?php

namespace App\Services;

use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use App\Models\FuelRequest;
use App\Models\Tank;
use App\Models\User;
use App\Support\Paginas;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Regras dos pedidos de combustível, iguais no tablet e na central. */
class PedidosCombustivel
{
    /** Cria o pedido. Devolve [pedido, já existia]. */
    public function criar(Request $request): array
    {
        $uuid = $request->input('client_uuid');
        $uuid = is_string($uuid) ? Str::lower($uuid) : $uuid;
        if (Str::isUuid($uuid) && $existente = $this->doProprio($uuid, $request->user())) {
            return [$existente, true];
        }

        $dados = $request->validate([
            'client_uuid'  => 'nullable|uuid',
            'matricula'    => 'required|string|max:50',
            'leitura_tipo' => 'required|in:km,horimetro',
            'leitura'      => 'required|numeric|min:0|max:99999999',
            'operador'     => 'required|string|max:100',
            'referencia'   => 'nullable|string|max:100',
            'quantidade'   => 'required|numeric|min:1|max:100000',
            'local'        => 'required|string|max:100',
            'local_tipo'   => 'required|in:empresa,localizacao',
        ], [
            'matricula.required'  => 'Indique a matrícula ou o ID.',
            'leitura.required'    => 'Indique o horímetro ou os km.',
            'operador.required'   => 'Indique o operador.',
            'quantidade.required' => 'Indique a quantidade.',
            'quantidade.min'      => 'A quantidade mínima é 1 litro.',
            'local.required'      => 'Indique a localização ou a empresa.',
        ]);
        $dados['matricula']   = Str::upper(trim(preg_replace('/\s+/u', ' ', $dados['matricula'])));
        $dados['client_uuid'] = $uuid ?: null;

        try {
            return [DB::transaction(function () use ($dados, $request) {
                $aberto = FuelRequest::abertos()->where('matricula', $dados['matricula'])->lockForUpdate()->first();
                if ($aberto) {
                    throw ValidationException::withMessages([
                        'matricula' => "Já há um pedido por atender para {$dados['matricula']} (nº {$aberto->id}).",
                    ]);
                }

                $pedido = new FuelRequest($dados + [
                    'pedido_por'      => $request->user()->id,
                    'pedido_por_nome' => $request->user()->name,
                ]);
                $pedido->registarEvento('pedido', $request->user()->name)->save();

                return $pedido;
            }), false];
        } catch (UniqueConstraintViolationException $e) {
            // Dois envios simultâneos do mesmo pedido: o outro ganhou
            $existente = $uuid ? $this->doProprio($uuid, $request->user()) : null;

            return $existente ? [$existente, true] : throw $e;
        }
    }

    /** O gestor aprova: só então a bomba pode abastecer. */
    public function aprovar(Request $request, FuelRequest $pedido): void
    {
        abort_unless(Paginas::podeAprovar($request->user()), 403, 'Só um gestor pode aprovar pedidos de combustível.');

        DB::transaction(function () use ($request, $pedido) {
            $pedido = $this->bloquear($pedido, ['pendente']);
            $pedido->registarEvento('aprovado', $request->user()->name)->update([
                'estado' => 'aprovado', 'aprovado_por' => $request->user()->id, 'aprovado_por_nome' => $request->user()->name, 'aprovado_em' => now(),
            ]);
        });
    }

    /** O operador da bomba preenche o resto: nasce a saída e o stock desce. Devolve [saída, média actualizada]. */
    public function atender(Request $request, FuelRequest $pedido): array
    {
        $dados = $request->validate([
            'tank_id'       => 'required|exists:tanks,id,deleted_at,NULL',
            'start_counter' => 'required|numeric|min:0',
            'end_counter'   => 'required|numeric|gt:start_counter',
            'company'       => 'required|string|max:100',
            'notes'         => 'nullable|string|max:150',
            'motivo'        => 'nullable|string|max:500',
            'destino'       => 'nullable|string|max:100',
            'tipo'          => 'nullable|in:' . implode(',', array_keys(FuelEquipamento::TIPOS)),
        ], [
            'tank_id.required' => 'Escolha o tanque.',
            'company.required' => 'Indique a empresa que leva o combustível.',
            'end_counter.gt'   => 'O contador final tem de ser maior que o inicial.',
        ]);

        $litros = $dados['end_counter'] - $dados['start_counter'];
        $motivo = trim($dados['motivo'] ?? '');

        return DB::transaction(function () use ($dados, $litros, $motivo, $pedido, $request) {
            $pedido = $this->bloquear($pedido, ['aprovado']);

            if ($litros > $pedido->quantidade && mb_strlen($motivo) < 5) {
                throw ValidationException::withMessages([
                    'motivo' => 'Está a dar ' . $this->litros($litros) . ' e foram pedidos ' . $this->litros($pedido->quantidade) . ': diga porquê.',
                ]);
            }

            Tank::movimentar([$dados['tank_id'] => -$litros], 'end_counter');
            $tanque = Tank::findOrFail($dados['tank_id']);

            $notas = array_filter([
                $pedido->referencia ? "Ref: {$pedido->referencia}" : null,
                $pedido->leitura_tipo === 'horimetro' ? 'Horímetro: ' . $pedido->leituraTexto() : null,
                // o que foi pedido não se perde, mesmo que a empresa seja outra
                $dados['company'] !== $pedido->local ? "Local: {$pedido->local}" : null,
                $dados['notes'] ?? null,
            ]);

            $log = FuelLog::create([
                'tank_id'       => $dados['tank_id'],
                'date'          => now('Africa/Maputo')->toDateString(),
                'plate'         => $pedido->matricula,
                'company'       => $dados['company'],
                'start_counter' => $dados['start_counter'],
                'end_counter'   => $dados['end_counter'],
                'quantity'      => $litros,
                'operator'      => $request->user()->name,
                'driver'        => $pedido->operador,
                'km'            => $pedido->leitura_tipo === 'km' ? (int) round($pedido->leitura) : null,
                'destino'       => trim($dados['destino'] ?? '') ?: null,
                'horimetro'     => $pedido->leitura_tipo === 'horimetro' ? $pedido->leitura : null,
                'notes'         => $notas ? mb_substr(implode(' · ', $notas), 0, 255) : null,
            ]);

            $this->fechar($pedido, 'atendido', $request->user(), $motivo ?: null, $log->id, [
                'litros' => $litros, 'tanque' => $tanque->nome, 'empresa' => $dados['company'],
                'contadores' => "{$dados['start_counter']} → {$dados['end_counter']}",
            ]);

            return [$log, app(MediasCombustivel::class)->depoisDe($log, FuelEquipamento::garantir($log, $dados['tipo'] ?? null))];
        });
    }

    public function recusar(Request $request, FuelRequest $pedido): void
    {
        $dados = $request->validate(['motivo' => 'required|string|min:5|max:500'], [
            'motivo.required' => 'Diga porque recusa o pedido.',
            'motivo.min'      => 'Diga porque recusa o pedido (mínimo 5 caracteres).',
        ]);

        // Antes de aprovado, só o gestor recusa; depois de aprovado, a bomba também (ex.: sem combustível)
        $estados = array_merge(
            Paginas::podeAprovar($request->user()) ? ['pendente', 'aprovado'] : [],
            $request->user()->can('acesso combustivel') ? ['aprovado'] : [],
        );
        abort_if(! $estados, 403, 'Sem permissão para recusar pedidos.');

        DB::transaction(fn () => $this->fechar($this->bloquear($pedido, $estados), 'recusado', $request->user(), $dados['motivo']));
    }

    /** Só quem pediu, e só enquanto não foi tratado. */
    public function cancelar(Request $request, FuelRequest $pedido): void
    {
        abort_unless($pedido->pedido_por === $request->user()->id, 403, 'Só quem fez o pedido o pode cancelar.');

        DB::transaction(fn () => $this->fechar($this->bloquear($pedido, ['pendente', 'aprovado']), 'cancelado', $request->user()));
    }

    /** A saída de um pedido foi eliminada: o pedido volta a ficar por atender (a aprovação mantém-se). */
    public function reabrir(FuelLog $log): void
    {
        FuelRequest::where('fuel_log_id', $log->id)->lockForUpdate()->get()->each(
            fn ($p) => $p->registarEvento('reaberto', auth()->user()?->name, ['motivo' => 'A saída deste pedido foi eliminada.'])->fill([
                'estado' => $p->aprovado_em ? 'aprovado' : 'pendente', 'fuel_log_id' => null, 'motivo' => null,
                'tratado_por' => null, 'tratado_por_nome' => null, 'tratado_em' => null,
            ])->save()
        );
    }

    /* ── helpers ── */

    /** Um uuid de outra pessoa não dá acesso ao pedido dela. */
    private function doProprio(string $uuid, User $user): ?FuelRequest
    {
        return FuelRequest::where('client_uuid', $uuid)->where('pedido_por', $user->id)->first();
    }

    /** Dois ao mesmo tempo no mesmo pedido: só o primeiro o trata. */
    private function bloquear(FuelRequest $pedido, array $estados): FuelRequest
    {
        $pedido = FuelRequest::lockForUpdate()->findOrFail($pedido->id);

        if (! in_array($pedido->estado, $estados, true)) {
            $quem = $pedido->estado === 'aprovado' ? $pedido->aprovado_por_nome : $pedido->tratado_por_nome;
            throw ValidationException::withMessages([
                'pedido' => $pedido->estado === 'pendente'
                    ? "O pedido nº {$pedido->id} ainda não foi aprovado por um gestor."
                    : "O pedido nº {$pedido->id} já foi {$pedido->estado}" . ($quem ? " por {$quem}." : '.'),
            ]);
        }

        return $pedido;
    }

    private function fechar(FuelRequest $pedido, string $estado, User $user, ?string $motivo = null, ?int $logId = null, array $detalhes = []): void
    {
        $pedido->registarEvento($estado, $user->name, ['motivo' => $motivo] + $detalhes)->update([
            'estado' => $estado, 'motivo' => $motivo, 'fuel_log_id' => $logId,
            'tratado_por' => $user->id, 'tratado_por_nome' => $user->name, 'tratado_em' => now(),
        ]);
    }

    private function litros(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',') . 'L';
    }
}
