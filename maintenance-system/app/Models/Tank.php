<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Tank extends Model
{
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
     */
    public static function movimentar(array $litrosPorTanque, string $campo = 'quantity'): void
    {
        DB::transaction(function () use ($litrosPorTanque, $campo) {
            ksort($litrosPorTanque); // sempre pela mesma ordem, para evitar deadlocks

            foreach ($litrosPorTanque as $id => $litros) {
                // Movimento antigo cujo tanque já não existe (ou nunca teve): não há stock a mexer
                $tanque = self::lockForUpdate()->find($id);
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