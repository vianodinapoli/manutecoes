<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DischargeEdit extends Model
{
    protected $fillable = ['discharge_id', 'user_id', 'user_nome', 'alteracoes'];

    protected $casts = ['alteracoes' => 'array'];

    public function discharge(): BelongsTo
    {
        return $this->belongsTo(Discharge::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
