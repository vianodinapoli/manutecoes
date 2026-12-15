<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Paginas;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
class AppServiceProvider extends ServiceProvider
{
    /** Dias sem uso ao fim dos quais um token da app deixa de valer (e é apagado). */
    public const TOKEN_DIAS_SEM_USO = 30;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // O super-admin pode tudo, incluindo páginas criadas depois de lhe darem as permissões
        Gate::before(fn (User $u) => $u->hasRole('super-admin') ? true : null);

        // O gestor vê todas as páginas (não a gestão de utilizadores nem as cópias de segurança)
        Gate::before(fn (User $u, string $ability) => $u->eGestor() && array_key_exists($ability, Paginas::todas()) ? true : null);

        // Aprovar pedidos de combustível: gestor com a página atribuída, ou super-admin
        Gate::define('aprovar-combustivel', fn (User $u) => Paginas::podeAprovar($u));

        // Tokens da app: deixam de valer ao fim de TOKEN_DIAS_SEM_USO dias sem serem usados
        // (um tablet perdido não fica com acesso para sempre; quem usa todos os dias nunca é desligado)
        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $valido) => $valido
                && ($token->last_used_at ?? $token->created_at)->gt(now()->subDays(self::TOKEN_DIAS_SEM_USO))
        );

        if (env('ASSET_URL')) {
        URL::forceRootUrl(env('ASSET_URL'));
    }
    }
}
