<?php

namespace App\Http\Middleware;

use App\Services\AvisosDeAtraso;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Verifica os atrasos no máximo uma vez por minuto, depois de responder a um pedido qualquer.
 * A central e os tablets perguntam por novidades a toda a hora, por isso funciona sem tarefas
 * agendadas no servidor. Havendo agendador (schedule:work), os dois convivem sem repetir avisos.
 */
class VerificarAtrasos
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (Cache::add('avisos-de-atraso', 1, 60)) {
                app(AvisosDeAtraso::class)->verificar();
            }
            // Cópia diária da base de dados (a primeira utilização do dia a faz)
            if (Cache::add('backup-diario', 1, 600)) {
                app(\App\Services\BackupBaseDados::class)->diaria();
            }
            // Lembrete diário dos pedidos internos pendentes: basta olhar de 5 em 5 minutos
            if (Cache::add('lembrete-pedidos-internos', 1, 300)) {
                app(\App\Services\LembretePedidosInternos::class)->enviarSeForHora();
            }
            // Tokens da app sem uso há mais de 30 dias: já não valem, apagam-se uma vez por dia
            if (Cache::add('limpar-tokens-app', 1, 86400)) {
                \Laravel\Sanctum\PersonalAccessToken::query()
                    ->whereRaw('coalesce(last_used_at, created_at) < ?', [now()->subDays(\App\Providers\AppServiceProvider::TOKEN_DIAS_SEM_USO)])
                    ->delete();
            }
        } catch (Throwable) {
            // a resposta já foi enviada: um problema aqui não pode afectar ninguém
        }
    }
}
