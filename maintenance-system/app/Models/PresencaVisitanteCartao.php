<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Cartão de visitante em branco (VIS-0001). Livre quando não tem uma visita sem saída. */
class PresencaVisitanteCartao extends Model
{
    protected $table = 'presenca_visitante_cartoes';

    protected $fillable = ['numero', 'codigo', 'token'];

    public const PREFIXO_QR = 'FEMV:';

    public static function novoToken(): string
    {
        do {
            $t = Str::random(32);
        } while (self::where('token', $t)->exists());

        return $t;
    }

    public static function codigoPara(int $numero): string
    {
        return 'VIS-' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }

    public function visitas(): HasMany
    {
        return $this->hasMany(PresencaVisita::class, 'cartao_id');
    }

    /** A visita que está a decorrer com este cartão (null = cartão livre). */
    public function visitaActual(): HasOne
    {
        return $this->hasOne(PresencaVisita::class, 'cartao_id')->whereNull('saida_em')->latestOfMany('entrada_em');
    }
}
