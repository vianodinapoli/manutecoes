<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
   ->withMiddleware(function (Middleware $middleware) {
    $middleware->append(\App\Http\Middleware\ComprimirResposta::class);
    $middleware->append(\App\Http\Middleware\VerificarAtrasos::class);
    // Conta de visita: só leitura, no site e na API do tablet
    $middleware->appendToGroup('web', \App\Http\Middleware\SoVer::class);
    $middleware->appendToGroup('api', \App\Http\Middleware\SoVer::class);
    // Último acesso de cada pessoa (ponto verde na lista de utilizadores)
    $middleware->appendToGroup('web', \App\Http\Middleware\RegistarAcesso::class.':central');
    $middleware->appendToGroup('api', \App\Http\Middleware\RegistarAcesso::class.':app');

    $middleware->alias([
        'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
        'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
        'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
    ]);
})
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

    