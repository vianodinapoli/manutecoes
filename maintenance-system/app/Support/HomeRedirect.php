<?php

namespace App\Support;

class HomeRedirect
{
    /** A primeira página que a pessoa pode mesmo abrir. */
    public static function para($user): string
    {
        if ($user->hasRole('super-admin')) {
            return route('dashboard');
        }

        foreach (Paginas::todas() as $permissao => $p) {
            if ($p['rota'] && Paginas::podeAbrir($user, $permissao)) {
                return $p['rota'] === 'fuel.medias' ? route('fuel.medias', 'camioes') : route($p['rota']);
            }
        }

        return route('profile.edit');
    }
}
