<?php

namespace App\Models;

use App\Observers\DischargeObserver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

#[ObservedBy(DischargeObserver::class)]
class Discharge extends Model
{

    protected $table = 'descargas';

    protected $fillable = [
        'operation_id', 'location_id', 'location_extra',
        'data', 'motorista', 'matricula', 'transportadora',
        'numero_guia', 'hora_saida_porto', 'registado_por',
        'tipo_atrelado', 'matricula_atrelado_1', 'matricula_atrelado_2',
        // colunas legado (preenchidas apenas para produtos "Alta" / "Baixa")
        'sacos_alta', 'peso_saco_alta', 'total_alta',
        'sacos_baixa', 'peso_saco_baixa', 'total_baixa',
        'total_sacos', 'peso_total_estimado',
        'hora_chegada_balanca', 'tempo_transporte',
        'peso_bruto', 'peso_bruto_em', 'tara', 'tara_em', 'peso_liquido',
        'sacos_confirmados', 'observacoes', 'confirmado_por', 'status',
        // 4 tempos do camião (T3)
        'carregado_em', 'carregado_por',
        'saiu_porto_em', 'saiu_porto_por',
        'chegou_balanca_em', 'chegou_balanca_por',
        'saiu_descarga_em', 'saiu_descarga_por',
        // justificação do atraso até à balança (vermelho)
        'atraso_motivo', 'atraso_justificacao',
        'atraso_justificado_por', 'atraso_justificado_em',
        // lançado directamente na Central (sem os 4 tempos)
        'lancado_central',
        'registado_central',
        'conferido_em', 'conferido_por',
        'ticket_balanca',
    ];

    protected $casts = [
        'data'                  => 'date',
        'location_extra'        => 'boolean',
        'peso_bruto_em'         => 'datetime',
        'tara_em'               => 'datetime',
        'carregado_em'          => 'datetime',
        'saiu_porto_em'         => 'datetime',
        'chegou_balanca_em'     => 'datetime',
        'saiu_descarga_em'      => 'datetime',
        'atraso_justificado_em' => 'datetime',
        'lancado_central'       => 'boolean',
        'registado_central'     => 'boolean',
        'conferido_em'          => 'datetime',
    ];

    /**
     * Fluxo: Carregado → Em trânsito → A pesar → Confirmado
     *  loaded     : 1.º agente registou o camião no tablet
     *  in_transit : 2.º agente conferiu e arrastou a linha (saiu do porto)
     *  weighing   : a balança recebeu o 1.º peso
     *  confirmed  : terminou a pesagem do camião vazio
     */
    public static array $statusLabels = [
        'loaded'     => 'Carregado',
        'in_transit' => 'Em trânsito',
        'weighing'   => 'A pesar',
        'confirmed'  => 'Confirmado',
        'pending'    => 'Pendente',
    ];

    /** Ordem obrigatória dos 4 tempos. */
    public const ETAPAS = ['carregado', 'saiu_porto', 'chegou_balanca', 'saiu_descarga'];

    /** Motivos de atraso aceites (vermelho). */
    public const ATRASO_MOTIVOS = [
        'fila_descarga' => 'Fila de descarga',
        'outro'         => 'Motivo',
    ];

    public function getStatusLabelAttribute(): string
    {
        return self::$statusLabels[$this->status] ?? $this->status;
    }

    /**
     * Grava a hora do SERVIDOR e quem marcou. Não deixa saltar etapas
     * e não sobrescreve uma etapa já marcada. Não faz save().
     */
    /** $em: hora real do toque no tablet (lançamentos feitos sem rede); por omissão, agora. */
    public function marcarEtapa(string $etapa, ?int $userId, ?\DateTimeInterface $em = null): void
    {
        $i = array_search($etapa, self::ETAPAS, true);
        if ($i === false) {
            throw new \InvalidArgumentException("Etapa desconhecida: {$etapa}");
        }

        if ($i > 0 && $this->{self::ETAPAS[$i - 1] . '_em'} === null) {
            throw ValidationException::withMessages([
                'etapa' => 'Não pode saltar etapas: falta "' . self::ETAPAS[$i - 1] . '".',
            ]);
        }

        if ($this->{$etapa . '_em'} !== null) {
            return;
        }

        $this->{$etapa . '_em'}  = $em ?? now();
        $this->{$etapa . '_por'} = $userId;
    }

    /* ── Atraso até à balança (laranja / vermelho) ───────────────── */

    /** Momento em que o camião saiu do porto (novo campo, ou data + hora legado). */
    public function inicioTransito(): ?Carbon
    {
        if ($this->saiu_porto_em) {
            return $this->saiu_porto_em;
        }

        if ($this->data && $this->hora_saida_porto) {
            return Carbon::parse($this->data->format('Y-m-d') . ' ' . substr((string) $this->hora_saida_porto, 0, 5), 'Africa/Maputo');
        }

        return null;
    }

    /**
     * Minutos entre a saída do porto e a chegada à balança.
     * Se ainda não chegou, conta até agora.
     */
    public function atrasoMinutos(): ?int
    {
        $inicio = $this->inicioTransito();
        if (! $inicio) {
            return null;
        }

        $fim = $this->chegou_balanca_em ?? now();

        return (int) abs($inicio->diffInMinutes($fim));
    }

    /** '' (normal) | 'warn' (laranja) | 'danger' (vermelho). Limites em config/operacoes.php. */
    public function nivelAtraso(?int $minutos = null): string
    {
        $min = $minutos ?? $this->atrasoMinutos();
        if ($min === null) {
            return '';
        }

        if ($min >= (int) config('operacoes.atraso_vermelho_min', 80)) {
            return 'danger';
        }

        if ($min >= (int) config('operacoes.atraso_laranja_min', 60)) {
            return 'warn';
        }

        return '';
    }

    /** Já tem justificação do atraso gravada. */
    public function atrasoJustificado(): bool
    {
        return ! empty($this->atraso_motivo);
    }

    /** Está no vermelho e ainda ninguém justificou: tem de justificar ao chegar à balança. */
    public function exigeJustificacaoAtraso(?int $minutos = null): bool
    {
        return $this->nivelAtraso($minutos) === 'danger' && ! $this->atrasoJustificado();
    }

    /** Texto do motivo do atraso: "Fila de descarga" ou "Outro: <texto>". null se não há justificação. */
    public function atrasoMotivoTexto(): ?string
    {
        if (! $this->atrasoJustificado()) {
            return null;
        }

        $rotulo = self::ATRASO_MOTIVOS[$this->atraso_motivo] ?? $this->atraso_motivo;
        $texto  = trim((string) $this->atraso_justificacao);

        return $this->atraso_motivo === 'outro' && $texto !== ''
            ? "{$rotulo}: {$texto}"
            : $rotulo;
    }

    /**
     * Chegou à balança no vermelho e ninguém justificou (registos anteriores a esta regra,
     * ou chegada marcada pelo tablet). Só conta depois da chegada, porque aí o atraso já não muda.
     */
    public function atrasoSemJustificacao(): bool
    {
        return $this->chegou_balanca_em !== null
            && $this->nivelAtraso() === 'danger'
            && ! $this->atrasoJustificado();
    }

    public function atrasoJustificadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atraso_justificado_por');
    }

    /**
     * Fase da pesagem na balança.
     * O camião chega cheio (bruto) e volta depois vazio (tara), mas os pesos
     * podem ser registados em qualquer ordem.
     *
     *  por_pesar     → nenhum peso registado
     *  aguarda_tara  → já pesou cheio, falta pesar vazio
     *  aguarda_bruto → já pesou vazio, falta pesar cheio
     *  completa      → os dois pesos registados
     */
    public function getFasePesagemAttribute(): string
    {
        return match (true) {
            $this->peso_bruto !== null && $this->tara !== null => 'completa',
            $this->peso_bruto !== null                         => 'aguarda_tara',
            $this->tara !== null                               => 'aguarda_bruto',
            default                                            => 'por_pesar',
        };
    }

    /** Já tem os dois pesos (cheio e vazio). */
    public function pesagemCompleta(): bool
    {
        return $this->peso_bruto !== null && $this->tara !== null;
    }

    public function calculateTransportTime(): void
    {
        // novo: diferença entre os dois tempos reais do servidor
        if ($this->saiu_porto_em && $this->chegou_balanca_em) {
            $this->tempo_transporte = (int) $this->saiu_porto_em->diffInMinutes($this->chegou_balanca_em);
            return;
        }

        // legado: horas H:i escritas à mão
        if ($this->hora_saida_porto && $this->hora_chegada_balanca) {
            $departure = \Carbon\Carbon::createFromTimeString($this->hora_saida_porto);
            $arrival   = \Carbon\Carbon::createFromTimeString($this->hora_chegada_balanca);
            $this->tempo_transporte = $departure->diffInMinutes($arrival);
        }
    }

    /** Matrícula normalizada para comparar camiões: sem espaços, hífenes nem pontos, em maiúsculas. */
    public static function chaveMatricula(?string $m): string
    {
        return mb_strtoupper(preg_replace('/[\s.\-]+/u', '', (string) $m));
    }

    /** Número de camiões diferentes (matrículas sem repetir) numa lista de descargas. */
    public static function camioesDistintos(iterable $descargas): int
    {
        return collect($descargas)
            ->map(fn ($d) => static::chaveMatricula($d->matricula))
            ->filter()
            ->unique()
            ->count();
    }

    /** Matrículas dos atrelados, juntas (ex.: "ABC 123 / DEF 456"); null se não houver. */
    public function matriculasAtrelados(): ?string
    {
        $m = collect([$this->matricula_atrelado_1, $this->matricula_atrelado_2])
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->implode(' / ');

        return $m !== '' ? $m : null;
    }

    /**
     * O tipo escolhido não bate certo com o peso estimado (sacos × kg do plano), comparado com
     * o limite da operação (aviso, não bloqueia). Normal acima do limite, ou link até ao limite.
     */
    public function atreladoInconsistente(?float $limiteT = null): bool
    {
        $kg = (float) $this->peso_total_estimado;
        if ($kg <= 0 || ! in_array($this->tipo_atrelado, ['normal', 'link'], true)) {
            return false;
        }
        $limiteKg = ($limiteT ?? $this->operation?->limiteAtreladoT() ?? DischargeOperation::LIMITE_ATRELADO_T_PADRAO) * 1000;

        return $this->tipo_atrelado === 'normal' ? $kg > $limiteKg + 0.5 : $kg <= $limiteKg + 0.5;
    }

    /**
     * Divergência: algum produto confirmado na balança difere do registado no porto.
     * Visível já a partir da primeira pesagem ("A pesar"), porque as quantidades
     * são confirmadas nessa altura.
     */
    /** Ciclo completo do camião: carregado (①) → saída da descarga (④), em minutos. */
    public function cicloMinutos(): ?int
    {
        return $this->carregado_em && $this->saiu_descarga_em
            ? (int) $this->carregado_em->diffInMinutes($this->saiu_descarga_em)
            : null;
    }

    /** De onde veio o registo: tablet (com os 4 tempos) ou lançado directamente na Central. */
    public function origemTexto(): string
    {
        return $this->lancado_central ? 'Lançado da central' : 'Tablet (4 tempos)';
    }

    /** Nome do local de descarga, ou "fora dos previstos". */
    public function localTexto(): ?string
    {
        $nome = $this->location?->nome;
        if (! $nome) return null;
        return $this->location_extra ? $nome . ' (fora dos previstos)' : $nome;
    }

    public function hasDivergence(): bool
    {
        if (! in_array($this->status, ['weighing', 'confirmed'], true)) {
            return false;
        }

        if ($this->items->isNotEmpty()) {
            return $this->items->contains(
                fn ($i) => $i->quantidade_confirmada !== null
                    && abs($i->quantidade_confirmada - $i->quantidade) > 0.0005
            );
        }

        // Registos sem itens (legado)
        return $this->sacos_confirmados && (int) $this->total_sacos !== (int) $this->sacos_confirmados;
    }

    /* ── Relações ── */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(DischargeOperation::class, 'operation_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DischargeItem::class, 'discharge_id');
    }

    public function signature(): HasOne
    {
        return $this->hasOne(DischargeSignature::class, 'discharge_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registado_por');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmado_por');
    }


    public function editor() { return $this->belongsTo(User::class, 'editado_por'); }
public function edicoes() { return $this->hasMany(DischargeEdit::class)->latest(); }
}
