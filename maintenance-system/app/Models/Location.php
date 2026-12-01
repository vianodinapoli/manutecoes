<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    protected $fillable = ['nome', 'tipo', 'capacidade_ton', 'ativo'];

    protected $casts = ['ativo' => 'boolean'];

    /** Nome para comparar: sem espaços a mais nem diferenças de maiúsculas. */
    public static function chave(string $nome): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $nome)));
    }

    public function operations()
    {
        return $this->belongsToMany(
            DischargeOperation::class,
            'discharge_operation_location',
            'location_id',
            'discharge_operation_id'
        )->withPivot('principal');
    }

    public function discharges()
    {
        return $this->hasMany(Discharge::class);
    }
}
