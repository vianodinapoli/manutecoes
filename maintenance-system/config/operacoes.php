<?php

return [
    // Minutos entre a saída do porto e a chegada à balança.
    'atraso_laranja_min'  => 60,   // laranja a partir daqui
    'atraso_vermelho_min' => 80,   // vermelho: exige justificação ao chegar à balança

    // Código pedido para apagar uma operação. Só o hash (bcrypt) fica no .env do servidor, nunca o código.
    // Gerar: php artisan tinker --execute "echo Hash::make('O-CODIGO');"  → OPERACAO_CODIGO_APAGAR_HASH='…'
    'codigo_apagar_hash'  => env('OPERACAO_CODIGO_APAGAR_HASH'),
];
