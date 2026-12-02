<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialPurchaseEvento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'material_purchase_eventos';

    protected $fillable = ['material_purchase_id', 'tipo', 'user_id', 'quem', 'do_pedinte', 'texto', 'dados'];

    protected $casts = ['dados' => 'array', 'do_pedinte' => 'boolean'];
}
