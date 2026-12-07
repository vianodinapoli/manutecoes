<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Matrículas dos atrelados: o normal tem um, o link tem dois
        Schema::table('descargas', function (Blueprint $t) {
            $t->string('matricula_atrelado_1', 20)->nullable();
            $t->string('matricula_atrelado_2', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropColumn(['matricula_atrelado_1', 'matricula_atrelado_2']);
        });
    }
};
