<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fuel_logs', fn (Blueprint $t) => $t->string('destino', 100)->nullable());
        // Km ou horímetro antes do primeiro abastecimento registado: dá média logo no primeiro
        Schema::table('fuel_equipamentos', fn (Blueprint $t) => $t->decimal('leitura_inicial', 12, 1)->nullable());
    }

    public function down(): void
    {
        Schema::table('fuel_logs', fn (Blueprint $t) => $t->dropColumn('destino'));
        Schema::table('fuel_equipamentos', fn (Blueprint $t) => $t->dropColumn('leitura_inicial'));
    }
};
