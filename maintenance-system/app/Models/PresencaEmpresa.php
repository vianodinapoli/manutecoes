<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Empresa do módulo Presenças: tem o código (prefixo dos cartões) e o horário por defeito. */
class PresencaEmpresa extends Model
{
    protected $table = 'presenca_empresas';

    protected $fillable = ['nome', 'codigo', 'hora_entrada', 'hora_saida', 'sabado_saida', 'tolerancia_min', 'activo'];

    protected $casts = ['activo' => 'boolean', 'tolerancia_min' => 'integer'];

    public function pessoas(): HasMany
    {
        return $this->hasMany(PresencaPessoa::class, 'empresa_id');
    }

    /** Próximo código livre de cartão: FEM-0001, FEM-0002, ... */
    public function proximoCodigo(): string
    {
        $n = PresencaPessoa::where('cartao_codigo', 'like', $this->codigo . '-%')
            ->pluck('cartao_codigo')
            ->map(fn ($c) => (int) substr($c, strlen($this->codigo) + 1))
            ->max() ?? 0;

        return sprintf('%s-%04d', $this->codigo, $n + 1);
    }
}
