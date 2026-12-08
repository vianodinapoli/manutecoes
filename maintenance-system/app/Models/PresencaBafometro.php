<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Teste de bafómetro. Positivo: avisa todos e gera o auto para assinar (pessoa + testemunhas). */
class PresencaBafometro extends Model
{
    protected $table = 'presenca_bafometro';

    /** A partir deste valor (g/L) o teste conta como positivo. */
    public const LIMITE = 0.2;

    protected $fillable = [
        'pessoa_id', 'registo_id', 'valor', 'positivo', 'testemunhas', 'observacoes',
        'documento_path', 'documento_mime', 'feito_por', 'em',
    ];

    protected $casts = ['valor' => 'float', 'positivo' => 'boolean', 'testemunhas' => 'array', 'em' => 'datetime'];

    public function pessoa(): BelongsTo
    {
        return $this->belongsTo(PresencaPessoa::class, 'pessoa_id');
    }

    public function feitoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'feito_por');
    }
}
