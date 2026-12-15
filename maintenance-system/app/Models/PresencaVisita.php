<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma visita: quem veio, a que vem, com quem fala, com que cartão, entrada e saída. */
class PresencaVisita extends Model
{
    protected $table = 'presenca_visitas';

    protected $fillable = [
        'cartao_id', 'cartao_codigo', 'nome', 'motivo', 'visitado_id', 'matricula', 'foto_viatura_path',
        'entrada_em', 'saida_em', 'entrada_por', 'saida_por', 'avisos_enviados',
    ];

    protected $casts = ['entrada_em' => 'datetime', 'saida_em' => 'datetime'];

    public function cartao(): BelongsTo
    {
        return $this->belongsTo(PresencaVisitanteCartao::class, 'cartao_id');
    }

    public function visitado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'visitado_id');
    }

    public function entradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entrada_por');
    }

    public function saidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saida_por');
    }

    /** "1 h 05" ou "25 min" (até agora, se ainda não saiu). */
    public function duracao(): string
    {
        $min = (int) $this->entrada_em->diffInMinutes($this->saida_em ?? now());

        return $min >= 60 ? intdiv($min, 60) . ' h ' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) : "{$min} min";
    }
}
