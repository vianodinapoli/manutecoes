<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Paginas;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
class AppServiceProvider extends ServiceProvider
{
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
        // Aprovar pedidos de combustível: gestor com a página atribuída, ou super-admin
        Gate::define('aprovar-combustivel', fn (User $u) => Paginas::podeAprovar($u));

        if (env('ASSET_URL')) {
        URL::forceRootUrl(env('ASSET_URL'));
    }
    }
}
