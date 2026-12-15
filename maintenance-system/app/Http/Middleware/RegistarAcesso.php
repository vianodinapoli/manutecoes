<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Guarda a hora do último pedido de cada utilizador, para a lista de utilizadores mostrar quem está
 * a usar a plataforma e por onde: «central» (site femoperacoes.com) ou «app» (API do tablet/telefone,
 * app.femoperacoes.com). Só grava no máximo uma vez por minuto por pessoa e origem.
 */
class RegistarAcesso
{
    public const ONLINE_MINUTOS = 10;

    public function handle(Request $request, Closure $next, string $origem = 'central'): Response
    {
        $response = $next($request);

        try {
            // Na API só conta quem usa o token da app (não pedidos da própria central com sessão)
            $user = $origem === 'app'
                ? ($request->bearerToken() ? $request->user('sanctum') : null)
                : $request->user();

            if ($user instanceof User) {
                $coluna = $origem === 'app' ? 'ultimo_acesso_app' : 'ultimo_acesso_central';
                $ha1min = now()->subMinute();
                $dados  = [];
                if (! $user->ultimo_acesso || $user->ultimo_acesso->lt($ha1min)) $dados['ultimo_acesso'] = now();
                if (! $user->{$coluna} || $user->{$coluna}->lt($ha1min)) $dados[$coluna] = now();
                // Sem eventos nem updated_at: é só um registo de presença
                if ($dados) User::whereKey($user->id)->update($dados);
            }
        } catch (Throwable) {
            // Nunca deixa um pedido falhar por causa disto
        }

        return $response;
    }
}
