<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um dia de uma pessoa: hora de entrada e de saída, atraso e viatura usada. */
class PresencaRegisto extends Model
{
    protected $table = 'presenca_registos';

    protected $fillable = [
        'pessoa_id', 'data', 'entrada_em', 'saida_em', 'entrada_por', 'saida_por',
        'viatura_id', 'outra_viatura', 'atraso_min', 'meio_dia', 'nota',
    ];

    protected $casts = [
        'data' => 'date', 'entrada_em' => 'datetime', 'saida_em' => 'datetime',
        'outra_viatura' => 'boolean', 'meio_dia' => 'boolean', 'atraso_min' => 'integer',
    ];

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(PresencaPessoa::class, 'pessoa_id');
    }

    public function viatura(): BelongsTo
    {
        return $this->belongsTo(FuelEquipamento::class, 'viatura_id');
    }

    public function entradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entrada_por');
    }

    public function saidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saida_por');
    }
}
