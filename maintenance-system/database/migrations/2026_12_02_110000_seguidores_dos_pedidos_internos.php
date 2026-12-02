<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quem recebe os avisos de um pedido interno, além de quem o fez e dos super-admins
        if (! Schema::hasTable('material_purchase_seguidores')) {
            Schema::create('material_purchase_seguidores', function (Blueprint $t) {
                $t->foreignId('material_purchase_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->primary(['material_purchase_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('material_purchase_seguidores');
    }
};
