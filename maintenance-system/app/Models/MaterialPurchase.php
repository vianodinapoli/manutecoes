<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MaterialPurchase extends Model
{
    use HasFactory;

    protected $table = 'material_purchases';

    // Removemos item_name e quantity daqui, pois agora eles ficam na tabela de ITENS
    protected $fillable = [
        'user_id',
        'fornecedor',
        'urgencia',
        'description',
        'status',
        'status_updated_by', // sem isto, quem mudou o estado nunca ficava guardado
    ];

    // Relacionamento com o Usuário que criou a requisição
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relacionamento com os Itens (Artigos) da Compra
     * Permite fazer: $purchase->items
     */
    public function items()
    {
        return $this->hasMany(MaterialPurchaseItem::class);
    }

    /**
     * Relacionamento com os Anexos (Fotos/PDFs)
     * Permite fazer: $purchase->attachments
     */
    public function attachments()
    {
        return $this->hasMany(MaterialPurchaseAttachment::class);
    }

    /** Quem recebe os avisos, além de quem pediu e dos super-admins. */
    public function seguidores()
    {
        return $this->belongsToMany(User::class, 'material_purchase_seguidores');
    }

    /** Linha do tempo: cada passo e a conversa. */
    public function eventos()
    {
        return $this->hasMany(MaterialPurchaseEvento::class);
    }
}