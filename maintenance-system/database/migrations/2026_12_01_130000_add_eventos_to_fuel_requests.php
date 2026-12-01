<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada passo do pedido (pedido, atendido, recusado, cancelado, reaberto), com quem e quando. Só se acrescenta.
        Schema::table('fuel_requests', fn (Blueprint $t) => $t->json('eventos')->nullable());
    }

    public function down(): void
    {
        Schema::table('fuel_requests', fn (Blueprint $t) => $t->dropColumn('eventos'));
    }
};
