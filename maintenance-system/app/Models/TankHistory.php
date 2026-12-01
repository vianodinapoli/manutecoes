<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico dos tanques. Só se acrescenta: não se altera nem se apaga. */
class TankHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['tank_id', 'tank_nome', 'acao', 'user_id', 'user_nome', 'stock', 'justificacao', 'detalhes'];

    protected $casts = ['detalhes' => 'array', 'stock' => 'float'];

    public function tank()
    {
        return $this->belongsTo(Tank::class)->withTrashed();
    }
}
