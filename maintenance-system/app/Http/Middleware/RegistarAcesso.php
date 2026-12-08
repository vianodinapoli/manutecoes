<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Guarda a hora do último pedido de cada utilizador (site e API do tablet),
 * para a lista de utilizadores mostrar quem está a usar a plataforma.
 * Só grava no máximo uma vez por minuto por pessoa.
 */
class RegistarAcesso
{
    public const ONLINE_MINUTOS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $user = $request->user() ?? $request->user('sanctum');
            if ($user instanceof User && (! $user->ultimo_acesso || $user->ultimo_acesso->lt(now()->subMinute()))) {
                // Sem eventos nem updated_at: é só um registo de presença
                User::whereKey($user->id)->update(['ultimo_acesso' => now()]);
            }
        } catch (Throwable) {
            // Nunca deixa um pedido falhar por causa disto
        }

        return $response;
    }
}
