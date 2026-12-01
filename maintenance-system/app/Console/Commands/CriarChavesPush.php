<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

class CriarChavesPush extends Command
{
    protected $signature = 'push:chaves {--force : Substitui as chaves existentes (todos têm de activar de novo)}';

    protected $description = 'Cria as chaves das notificações e guarda-as no .env';

    public function handle(): int
    {
        if (config('webpush.private_key') && ! $this->option('force')) {
            $this->warn('As chaves já existem. Com --force são substituídas e todos têm de activar as notificações de novo.');

            return self::FAILURE;
        }

        try {
            $chaves = VAPID::createVapidKeys();
        } catch (Throwable $e) {
            $this->error('Não foi possível criar as chaves: ' . $e->getMessage());
            $this->line('No Windows, defina antes a variável OPENSSL_CONF com o caminho do openssl.cnf do PHP (extras\ssl\openssl.cnf).');

            return self::FAILURE;
        }

        $ficheiro = $this->laravel->environmentFilePath();
        $env = file_get_contents($ficheiro);
        foreach (['VAPID_PUBLIC_KEY' => $chaves['publicKey'], 'VAPID_PRIVATE_KEY' => $chaves['privateKey']] as $nome => $valor) {
            $linha = "{$nome}={$valor}";
            $env = preg_match("/^{$nome}=.*$/m", $env)
                ? preg_replace("/^{$nome}=.*$/m", $linha, $env)
                : rtrim($env) . PHP_EOL . $linha . PHP_EOL;
        }
        file_put_contents($ficheiro, $env);

        $this->info('Chaves criadas e guardadas no .env. Corra agora: php artisan config:clear');

        return self::SUCCESS;
    }
}
