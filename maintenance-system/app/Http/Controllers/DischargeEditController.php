<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RegistaDescargas;
use App\Models\Discharge;
use App\Models\DischargeEdit;
use App\Models\DischargeOperation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Editar um camião no tablet: tudo o que se registou (data, matrícula, guia, motorista,
 * transportadora, atrelado, observações e quantidades), menos a assinatura do motorista.
 * Cada alteração fica no histórico (de → para).
 */
class DischargeEditController extends Controller
{
    use RegistaDescargas;

    public function update(Request $request, Discharge $discharge): JsonResponse
    {
        // A decisão é SEMPRE do servidor: esconder o botão no ecrã não protege nada.
        $user = $request->user();
        abort_unless(
            $user && $user->getRoleNames()->map(fn ($r) => str_replace([' ', '-', '_'], '', strtolower($r)))->intersect(['gestor', 'superadmin', 'admin'])->isNotEmpty(),
            403,
            'Só gestores, administradores e super admins podem editar registos.'
        );

        $dados = $request->validate([
            'data'           => ['sometimes', 'required', 'date'],
            'matricula'      => ['sometimes', 'required', 'string', 'max:30'],
            'motorista'      => ['sometimes', 'required', 'string', 'max:120'],
            'transportadora' => ['sometimes', 'required', 'string', 'max:120'],
            'numero_guia'    => ['sometimes', 'required', 'string', 'max:60', Rule::unique('descargas', 'numero_guia')->ignore($discharge->id)],
            'tipo_atrelado'  => ['sometimes', 'nullable', 'in:normal,link'],
            'matricula_atrelado_1' => ['sometimes', 'nullable', 'string', 'max:20'],
            'matricula_atrelado_2' => ['sometimes', 'nullable', 'string', 'max:20'],
            'observacoes'    => ['sometimes', 'nullable', 'string', 'max:500'],
            'items'          => ['sometimes', 'array'],
            'items.*'        => ['nullable', 'numeric', 'min:0'],
        ], [
            'numero_guia.unique' => 'Já existe outro camião com esta guia.',
            'data.date'          => 'Data inválida.',
        ]);
        unset($dados['items']);

        // Matrículas dos atrelados: limpas, em maiúsculas; o normal só tem uma
        $tipoFinal = array_key_exists('tipo_atrelado', $dados) ? $dados['tipo_atrelado'] : $discharge->tipo_atrelado;
        foreach (['matricula_atrelado_1', 'matricula_atrelado_2'] as $k) {
            if (array_key_exists($k, $dados)) {
                $v = mb_strtoupper(trim((string) $dados[$k]));
                $dados[$k] = $v !== '' ? $v : null;
            }
        }
        if ($tipoFinal !== 'link' && $discharge->matricula_atrelado_2 !== null) {
            $dados['matricula_atrelado_2'] = null;
        }

        $resultado = DB::transaction(function () use ($request, $discharge, $dados, $user) {
            // Só conta o que realmente mudou (de → para).
            $alteracoes = [];
            foreach ($dados as $campo => $novo) {
                $antigo = $campo === 'data' ? $discharge->data?->format('Y-m-d') : $discharge->{$campo};
                if ($campo === 'data') {
                    $novo = \Carbon\Carbon::parse($novo)->format('Y-m-d');
                    $dados['data'] = $novo;
                }
                if ((string) ($antigo ?? '') !== (string) ($novo ?? '')) {
                    $alteracoes[$campo] = ['de' => $antigo, 'para' => $novo];
                }
            }

            $extra = [];
            $qtys  = null;
            if ($request->has('items')) {
                // Bloqueia a operação antes de ler o saldo: não se ultrapassa o plano
                $operation = DischargeOperation::lockForUpdate()->findOrFail($discharge->operation_id);
                [$items, $qtys] = $this->quantidades($request, $operation, $discharge);

                $antes  = $discharge->items()->pluck('quantidade', 'operation_item_id')->map(fn ($q) => (float) $q)->filter(fn ($q) => $q > 0)->all();
                $depois = array_map('floatval', $qtys);
                ksort($antes);
                ksort($depois);
                if ($antes != $depois) {
                    $texto = fn (array $m) => collect($m)->map(fn ($q, $id) => ($items[$id]->nome ?? "#$id") . ': ' . rtrim(rtrim(number_format($q, 3, ',', '.'), '0'), ','))->implode(' · ') ?: '—';
                    $alteracoes['quantidades'] = ['de' => $texto($antes), 'para' => $texto($depois)];
                    $extra = $this->totais($items, $qtys);
                } else {
                    $qtys = null;
                }
            }

            if (! $alteracoes) {
                return null;
            }

            // O utilizador vem da sessão/token, nunca do corpo do pedido.
            $discharge->forceFill($dados + $extra + [
                'editado_por' => $user->id,
                'editado_em'  => now(),
            ])->save();

            if ($qtys !== null) {
                $this->gravarItens($discharge, $qtys);
            }

            DischargeEdit::create([
                'discharge_id' => $discharge->id,
                'user_id'      => $user->id,
                'user_nome'    => $user->name,
                'alteracoes'   => $alteracoes,
            ]);

            return $alteracoes;
        });

        return response()->json([
            'ok'               => true,
            'alterado'         => (bool) $resultado,
            'editado_por_nome' => $resultado ? $user->name : null,
            'editado_em'       => $resultado ? now()->toIso8601String() : null,
        ]);
    }
}
