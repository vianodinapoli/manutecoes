<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FuelEntry extends Model
{
  protected $fillable = [
        'date',
        'quantity',
        'supplier',
        'invoice_no',
        'tank_id',
    ];

    /** Inclui tanques apagados: o movimento continua a pertencer-lhes. */
    public function tank()
    {
        return $this->belongsTo(Tank::class)->withTrashed();
    }
}
