<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class FuelRequest extends Model
{
    public const LEITURAS = ['km' => 'km', 'horimetro' => 'h'];

    protected $fillable = [
        'client_uuid', 'matricula', 'leitura_tipo', 'leitura', 'operador', 'referencia', 'quantidade', 'local', 'local_tipo',
        'estado', 'pedido_por', 'pedido_por_nome', 'tratado_por', 'tratado_por_nome', 'tratado_em', 'motivo', 'fuel_log_id', 'eventos',
        'aprovado_por', 'aprovado_por_nome', 'aprovado_em',
    ];

    protected $casts = ['leitura' => 'float', 'quantidade' => 'float', 'tratado_em' => 'datetime', 'aprovado_em' => 'datetime', 'eventos' => 'array'];

    // Valor por omissão também no objecto acabado de criar (não só na base de dados)
    protected $attributes = ['estado' => 'pendente'];

    /** Acrescenta um passo ao histórico do pedido. Não faz save(). */
    public function registarEvento(string $acao, ?string $quem, array $detalhes = []): static
    {
        $this->eventos = [...($this->eventos ?? []), [
            'acao' => $acao, 'quem' => $quem, 'em' => now()->toIso8601String(),
        ] + array_filter($detalhes, fn ($v) => $v !== null && $v !== '')];

        return $this;
    }

    /** Passos por ordem. Pedidos anteriores a este registo mostram o que se sabe deles. */
    public function passos(): array
    {
        if ($this->eventos) {
            return $this->eventos;
        }

        $passos = [['acao' => 'pedido', 'quem' => $this->pedido_por_nome, 'em' => $this->created_at?->toIso8601String()]];
        if ($this->tratado_em) {
            $passos[] = array_filter([
                'acao' => $this->estado, 'quem' => $this->tratado_por_nome, 'em' => $this->tratado_em->toIso8601String(),
                'motivo' => $this->motivo, 'litros' => $this->fuelLog ? (float) $this->fuelLog->quantity : null,
            ], fn ($v) => $v !== null);
        }

        return $passos;
    }

    /** À espera de aprovação. */
    public function scopePendentes($q)
    {
        return $q->where('estado', 'pendente');
    }

    /** Aprovados: a bomba pode abastecer. */
    public function scopeAprovados($q)
    {
        return $q->where('estado', 'aprovado');
    }

    /** Ainda por tratar, aprovados ou não. */
    public function scopeAbertos($q)
    {
        return $q->whereIn('estado', ['pendente', 'aprovado']);
    }

    /** Filtros da lista de pedidos, iguais na central e no tablet. Um valor inválido é ignorado. */
    public static function filtros(array $dados): array
    {
        return validator($dados, [
            'estado' => 'nullable|in:pendente,aprovado,atendido,recusado,cancelado',
            'q'      => 'nullable|string|max:100',
            'de'     => 'nullable|date_format:Y-m-d',
            'ate'    => 'nullable|date_format:Y-m-d',
        ])->valid();
    }

    /** Procura e datas. O estado fica de fora para se poder contar cada um. */
    public function scopeFiltrar($q, array $f)
    {
        // O dia escolhido é o de Maputo; as datas estão guardadas no fuso da aplicação
        $dia = fn ($d, $fim) => Carbon::parse($d . ($fim ? ' 23:59:59' : ' 00:00:00'), 'Africa/Maputo')->setTimezone(config('app.timezone'));

        return $q
            ->when($f['de'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $dia($d, false)))
            ->when($f['ate'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $dia($d, true)))
            ->when(trim($f['q'] ?? ''), fn ($q, $t) => $q->where(function ($w) use ($t) {
                foreach (['matricula', 'operador', 'referencia', 'local', 'pedido_por_nome', 'aprovado_por_nome', 'tratado_por_nome'] as $c) {
                    $w->orWhere($c, 'LIKE', "%{$t}%");
                }
            }));
    }

    public function fuelLog()
    {
        return $this->belongsTo(FuelLog::class);
    }

    public function leituraTexto(): string
    {
        $n = rtrim(rtrim(number_format($this->leitura, 1, ',', '.'), '0'), ',');

        return $n . ' ' . (self::LEITURAS[$this->leitura_tipo] ?? '');
    }

    /** Último km registado para esta matrícula (para o operador da bomba ver se bate certo). */
    public function ultimoKm(): ?int
    {
        return $this->leitura_tipo === 'km'
            ? FuelLog::whereRaw('UPPER(plate) = ?', [mb_strtoupper($this->matricula)])->whereNotNull('km')->latest('id')->value('km')
            : null;
    }

    /** O que o tablet e a central mostram. */
    public function payload(): array
    {
        return [
            'id'           => $this->id,
            'matricula'    => $this->matricula,
            'leitura_tipo' => $this->leitura_tipo,
            'leitura'      => $this->leitura,
            'leitura_texto'=> $this->leituraTexto(),
            'operador'     => $this->operador,
            'referencia'   => $this->referencia,
            'quantidade'   => $this->quantidade,
            'local'        => $this->local,
            'local_tipo'   => $this->local_tipo,
            'estado'       => $this->estado,
            'pedido_por'   => $this->pedido_por_nome,
            'criado_em'    => $this->created_at?->toIso8601String(),
            'aprovado_por' => $this->aprovado_por_nome,
            'aprovado_em'  => $this->aprovado_em?->toIso8601String(),
            'tratado_por'  => $this->tratado_por_nome,
            'tratado_em'   => $this->tratado_em?->toIso8601String(),
            'motivo'       => $this->motivo,
            'litros_dados' => $this->fuelLog ? (float) $this->fuelLog->quantity : null,
        ];
    }
}
