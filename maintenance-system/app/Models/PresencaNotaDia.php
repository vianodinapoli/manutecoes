<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nota do administrador num dia de uma pessoa (falta, hora diferente, ...). */
class PresencaNotaDia extends Model
{
    protected $table = 'presenca_notas_dia';

    protected $fillable = ['pessoa_id', 'data', 'nota', 'criado_por'];

    protected $casts = ['data' => 'date'];
}
