<?php

namespace App\Models;

use App\Services\DividasCombustivel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Tank extends Model
{
    use SoftDeletes; // apagar só o tira de uso: movimentos, dívidas e histórico ficam

    protected $fillable = ['nome', 'owner', 'capacidade', 'stock_atual'];

    // Garante que os números venham sempre como decimais para o PHP
    protected $casts = [
        'capacidade' => 'double',
        'stock_atual' => 'double',
    ];

    /**
     * Accessor para a percentagem de ocupação.
     * Uso na View: {{ $tanque->percentagem }}
     */
    public function getPercentagemAttribute() 
    {
        return $this->capacidade > 0 ? ($this->stock_atual / $this->capacidade) * 100 : 0;
    }

    /**
     * Altera o stock de um ou mais tanques: [tank_id => litros], positivo entra e negativo sai.
     * Bloqueia as linhas e recusa o movimento se o tanque ficar negativo ou acima da capacidade.
     * Tem de correr dentro de uma transação, junto com a gravação do movimento.
     * $incluirApagados: só ao corrigir movimentos antigos, que podem ser de um tanque já apagado.
     */
    public static function movimentar(array $litrosPorTanque, string $campo = 'quantity', bool $incluirApagados = false): void
    {
        DB::transaction(function () use ($litrosPorTanque, $campo, $incluirApagados) {
            ksort($litrosPorTanque); // sempre pela mesma ordem, para evitar deadlocks

            foreach ($litrosPorTanque as $id => $litros) {
                $tanque = self::query()->when($incluirApagados, fn ($q) => $q->withTrashed())->lockForUpdate()->find($id);

                if (! $tanque && ! $incluirApagados) {
                    throw ValidationException::withMessages(['tank_id' => 'Este tanque já não está disponível. Actualize a página.']);
                }
                // Movimento antigo que nunca teve tanque: não há stock a mexer
                if (! $tanque || ! $litros) {
                    continue;
                }

                $novo = $tanque->stock_atual + $litros;
                $fmt  = fn ($n) => number_format($n, 0, ',', '.') . 'L';

                if ($litros < 0 && $novo < 0) {
                    throw ValidationException::withMessages([
                        $campo => "Stock insuficiente em {$tanque->nome}: há {$fmt($tanque->stock_atual)} e o movimento retira {$fmt(-$litros)}.",
                    ]);
                }

                if ($litros > 0 && $novo > $tanque->capacidade) {
                    throw ValidationException::withMessages([
                        $campo => "{$tanque->nome} fica acima da capacidade ({$fmt($tanque->capacidade)}): há {$fmt($tanque->stock_atual)} e o movimento acrescenta {$fmt($litros)}.",
                    ]);
                }

                $tanque->update(['stock_atual' => $novo]);
            }
        });
    }

    public function historico(): HasMany
    {
        return $this->hasMany(TankHistory::class)->latest('id');
    }

    /** É o único tanque em uso deste dono (apagá-lo deixa as dívidas sem onde devolver). */
    public function unicoDoDono(): bool
    {
        $chave = DividasCombustivel::chave($this->owner);

        return $chave !== '' && ! self::whereKeyNot($this->id)->pluck('owner')
            ->contains(fn ($o) => DividasCombustivel::chave($o) === $chave);
    }

    /** Regista no histórico quem fez o quê a este tanque. */
    public function registar(string $acao, ?string $justificacao = null, array $detalhes = []): void
    {
        $this->historico()->create([
            'tank_nome'    => $this->nome,
            'acao'         => $acao,
            'user_id'      => auth()->id(),
            'user_nome'    => auth()->user()?->name,
            'stock'        => $this->stock_atual,
            'justificacao' => $justificacao,
            'detalhes'     => $detalhes ?: null,
        ]);
    }

    /**
     * Relação com as saídas (abastecimentos de viaturas)
     */
    public function logs(): HasMany
    {
        return $this->hasMany(FuelLog::class);
    }

    /**
     * Relação com as entradas (cisternas)
     */
    public function entries(): HasMany
    {
        return $this->hasMany(FuelEntry::class);
    }
}