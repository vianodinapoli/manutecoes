<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Camião lançado directamente na Central: entra já concluído, sem os 4 tempos
        Schema::table('descargas', function (Blueprint $t) {
            $t->boolean('lancado_central')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropColumn('lancado_central');
        });
    }
};
