<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Conta de visita: só pode ver. Qualquer pedido que grave alguma coisa é recusado. */
class SoVer
{
    public const MENSAGEM = 'Conta de visita: só pode ver. Não pode criar, editar nem apagar.';

    /** O que a visita pode fazer: sair, ligar as notificações e fechar avisos. */
    private const PERMITIDO = ['logout', 'api/logout', 'api/push/*', 'compras/pendentes/agora-nao'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? $request->user('sanctum');

        if ($user?->eVisita() && ! $request->isMethodSafe() && ! $request->is(...self::PERMITIDO)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => self::MENSAGEM, 'visita' => true], 403);
            }

            return back()->with('error', self::MENSAGEM);
        }

        return $next($request);
    }
}
