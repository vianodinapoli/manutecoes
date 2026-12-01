<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FuelLog extends Model
{
 // Adicione este array aqui:
    protected $fillable = [
        'tank_id',
        'date',
        'plate',
        'company',
        'start_counter',
        'end_counter',
        'quantity',
        'operator',
        'driver',
        'km',
        'horimetro',
        'sem_leitura',
        'destino',
        'notes'
    ];

    protected $casts = ['horimetro' => 'float'];

    /** O que fica escrito quando não se diz o motorista. */
    public const SEM_MOTORISTA = ['', 'Não informado', 'N/A'];

    /** Subconsulta: motorista do abastecimento mais recente de cada equipamento. */
    public static function ultimoMotorista()
    {
        return self::select('driver')->whereColumn('fuel_logs.plate_key', 'fuel_equipamentos.chave')
            ->whereNotNull('driver')->whereNotIn('driver', self::SEM_MOTORISTA)
            ->orderByDesc('date')->orderByDesc('id')->limit(1);
    }

    /** Destinos já usados, para sugerir. Maiúsculas e minúsculas contam como o mesmo. */
    public static function destinos()
    {
        return self::whereNotNull('destino')->selectRaw('MAX(destino) d, COUNT(*) n')->groupByRaw('UPPER(TRIM(destino))')
            ->orderByDesc('n')->limit(60)->pluck('d');
    }

    protected static function booted(): void
    {
        // A chave acompanha sempre a matrícula, mesmo quando é corrigida
        static::saving(fn (self $log) => $log->plate_key = FuelEquipamento::chave($log->plate));
    }
}
