<?php

namespace App\Http\Controllers;

use App\Models\Discharge;
use App\Models\DischargeEdit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DischargeEditController extends Controller
{
    public function update(Request $request, Discharge $discharge): JsonResponse
    {
        // A decisão é SEMPRE do servidor: esconder o botão no ecrã não protege nada.
        $user = $request->user();
        abort_unless(
            $user && $user->getRoleNames()->map(fn ($r) => str_replace([' ', '-', '_'], '', strtolower($r)))->intersect(['gestor', 'superadmin'])->isNotEmpty(),
            403,
            'Só gestores e super admins podem editar registos.'
        );

        $dados = $request->validate([
            'matricula'      => ['sometimes', 'required', 'string', 'max:30'],
            'motorista'      => ['sometimes', 'required', 'string', 'max:120'],
            'transportadora' => ['sometimes', 'required', 'string', 'max:120'],
            'numero_guia'    => ['sometimes', 'required', 'string', 'max:60'],
            'tipo_atrelado'  => ['sometimes', 'nullable', 'in:normal,link'],
            'observacoes'    => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        // Só conta o que realmente mudou (de → para).
        $alteracoes = [];
        foreach ($dados as $campo => $novo) {
            $antigo = $discharge->{$campo};
            if ((string) ($antigo ?? '') !== (string) ($novo ?? '')) {
                $alteracoes[$campo] = ['de' => $antigo, 'para' => $novo];
            }
        }

        if ($alteracoes) {
            DB::transaction(function () use ($discharge, $dados, $alteracoes, $user) {
                // O utilizador vem da sessão/token, nunca do corpo do pedido.
                $discharge->forceFill($dados + [
                    'editado_por' => $user->id,
                    'editado_em'  => now(),
                ])->save();

                DischargeEdit::create([
                    'discharge_id' => $discharge->id,
                    'user_id'      => $user->id,
                    'user_nome'    => $user->name,
                    'alteracoes'   => $alteracoes,
                ]);
            });
        }

        return response()->json([
            'ok'               => true,
            'alterado'         => (bool) $alteracoes,
            'editado_por_nome' => $alteracoes ? $user->name : null,
            'editado_em'       => $alteracoes ? now()->toIso8601String() : null,
        ]);
    }
}
