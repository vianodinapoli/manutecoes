<?php

namespace App\Models;

use App\Observers\DischargeOperationObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(DischargeOperationObserver::class)]
class DischargeOperation extends Model
{
    // Estados: planned (Planeada) → active (Em curso) → archived (Arquivada)
    protected $fillable = [
        'navio', 'bl', 'factura', 'empresa', 'quantidade_esperada', 'limite_atrelado_t',
        'data_chegada', 'status', 'archived_at', 'archived_by',
        'started_at', 'started_by', 'plan_log',
        'transportadoras',
        'metadata', 'observacoes',
        'conferencia', 'conferencia_inicio_em', 'conferencia_inicio_por', 'conferencia_fim_em', 'conferencia_fim_por',
    ];

    protected $casts = [
        'quantidade_esperada' => 'decimal:3',
        'limite_atrelado_t'   => 'float',
        'data_chegada'        => 'date',
        'archived_at'         => 'datetime',
        'started_at'          => 'datetime',
        'plan_log'            => 'array',
        'transportadoras'     => 'array',
        'metadata'            => 'array',
        'conferencia_inicio_em' => 'datetime',
        'conferencia_fim_em'    => 'datetime',
    ];

    /** Limite por defeito de um atrelado normal, em toneladas (24 sacos de 1200 kg). */
    public const LIMITE_ATRELADO_T_PADRAO = 28.8;

    /** Até quantas toneladas (peso estimado) é atrelado normal; acima é link. */
    public function limiteAtreladoT(): float
    {
        return (float) ($this->limite_atrelado_t ?: self::LIMITE_ATRELADO_T_PADRAO);
    }

    /** Texto do limite para mostrar, ex.: «28,8 t». */
    public function limiteAtreladoTexto(): string
    {
        return rtrim(rtrim(number_format($this->limiteAtreladoT(), 2, ',', '.'), '0'), ',') . ' t';
    }

    /* ── Relações ── */
    public function conferenciaIniciadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conferencia_inicio_por');
    }

    public function conferenciaConcluidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conferencia_fim_por');
    }

    /** Para o tablet: null, ou o estado da conferência e quando (hora de Maputo). */
    public function conferenciaPayload(): ?array
    {
        if (! $this->conferencia) {
            return null;
        }
        $fim = $this->conferencia === 'concluida';
        $em  = $fim ? $this->conferencia_fim_em : $this->conferencia_inicio_em;

        return [
            'estado' => $this->conferencia,
            'em'     => $em?->copy()->setTimezone('Africa/Maputo')->format('d/m H:i'),
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(DischargeOperationItem::class, 'operation_id')->orderBy('id');
    }

    public function discharges(): HasMany
    {
        return $this->hasMany(Discharge::class, 'operation_id');
    }

    /** Listas "carta nova" (uma por DO) carregadas nesta operação. */
    public function cartasNovas(): HasMany
    {
        return $this->hasMany(CartaNova::class, 'operation_id');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(
            Location::class,
            'discharge_operation_location',
            'discharge_operation_id',
            'location_id'
        )->withPivot('principal');
    }

    /* ── Scopes ── */
    public function scopePlanned($q)  { return $q->where('status', 'planned'); }
    public function scopeActive($q)   { return $q->where('status', 'active'); }
    public function scopeOpen($q)     { return $q->whereIn('status', ['planned', 'active']); }
    public function scopeArchived($q) { return $q->where('status', 'archived'); }

    /* ── Estado ── */
    public function isPlanned(): bool  { return $this->status === 'planned'; }
    public function isActive(): bool   { return $this->status === 'active'; }
    public function isArchived(): bool { return $this->status === 'archived'; }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'planned'  => 'Planeada',
            'active'   => 'Em curso',
            'archived' => 'Arquivada',
            default    => $this->status,
        };
    }

    /** Peso esperado total do plano, em toneladas (soma dos itens). */
    public function calcPesoEsperadoTon(): float
    {
        return round($this->items->sum(fn ($i) => $i->peso_esperado_kg) / 1000, 3);
    }

    /* ── Totais ── */
    /** Peso líquido confirmado (toneladas). */
    public function getRecebidoTonAttribute(): float
    {
        $kg = $this->discharges_sum_peso_liquido
            ?? $this->discharges()->sum('peso_liquido');
        return round(((float) $kg) / 1000, 3);
    }

    public function getFaltaTonAttribute(): float
    {
        return round((float) $this->quantidade_esperada - $this->recebido_ton, 3);
    }

    public function getProgressoAttribute(): float
    {
        $esp = (float) $this->quantidade_esperada;
        return $esp > 0 ? min(100, round($this->recebido_ton / $esp * 100, 1)) : 0;
    }

    /** Nomes (minúsculas) das transportadoras fora da lista prevista. */
    public function transportadorasExtra(): array
    {
        return collect($this->transportadoras ?? [])
            ->filter(fn ($t) => ! empty($t['extra']))
            ->map(fn ($t) => mb_strtolower($t['nome']))
            ->values()
            ->all();
    }

    public function isTransportadoraExtra(?string $nome): bool
    {
        return $nome !== null && in_array(mb_strtolower(trim($nome)), $this->transportadorasExtra(), true);
    }

    /** Dados para o modal de criar/editar (JS: abrirOperacaoModal). */
    public function modalPayload(): array
    {
        return [
            'id'           => $this->id,
            'status'       => $this->status,
            'navio'        => $this->navio,
            'empresa'      => $this->empresa,
            'bl'           => $this->bl,
            'factura'      => $this->factura,
            'observacoes'  => $this->observacoes,
            'data_chegada' => $this->data_chegada?->format('Y-m-d'),
            'limite_atrelado_t' => $this->limiteAtreladoT(),
            'metadata'     => $this->metadata ?? [],
            'transportadoras' => $this->transportadoras ?? [],
            'locations'    => $this->locations->map(fn ($l) => [
                'id'        => $l->id,
                'nome'      => $l->nome,
                'tipo'      => $l->tipo,
                'principal' => (bool) $l->pivot->principal,
            ])->values()->all(),
            'items'        => $this->items->map(fn ($i) => [
                'id'               => $i->id,
                'nome'             => $i->nome,
                'unidade'          => $i->unidade,
                'peso_unitario_kg' => $i->unidade === 'tonelada' ? null : $i->peso_unitario_kg,
                'quantidade'       => $i->quantidade,
            ])->values()->all(),
        ];
    }
}
