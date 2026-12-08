<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Férias, baixa ou falta justificada (intervalo de dias): esses dias não contam como falta. */
class PresencaAusencia extends Model
{
    protected $table = 'presenca_ausencias';

    public const TIPOS = ['ferias' => 'Férias', 'baixa' => 'Baixa médica', 'justificada' => 'Falta justificada', 'outro' => 'Outro'];

    public const LETRA = ['ferias' => 'F', 'baixa' => 'B', 'justificada' => 'J', 'outro' => 'O'];

    protected $fillable = ['pessoa_id', 'de', 'ate', 'tipo', 'nota', 'criado_por'];

    protected $casts = ['de' => 'date', 'ate' => 'date'];

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(PresencaPessoa::class, 'pessoa_id');
    }

    public function criadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por');
    }
}
