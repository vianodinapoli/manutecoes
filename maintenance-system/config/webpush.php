<?php

return [
    // Criadas com: php artisan push:chaves (ficam só no .env deste servidor)
    'public_key'  => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),

    // Contacto que os serviços de notificações exigem: o endereço https da app do tablet
    'subject'     => env('VAPID_SUBJECT', 'https://services-mu-teal.vercel.app'),

    // Segundos de espera pelos serviços de notificações
    'timeout'     => 5,

    // Só se envia para os serviços oficiais dos navegadores: o endereço vem do telemóvel do utilizador
    'servicos'    => ['fcm.googleapis.com', '*.push.services.mozilla.com', '*.notify.windows.com', '*.push.apple.com'],
];
