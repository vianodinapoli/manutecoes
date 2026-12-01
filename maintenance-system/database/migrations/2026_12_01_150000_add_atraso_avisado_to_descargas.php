<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Último nível de atraso já avisado nos telemóveis (warn | danger): cada nível avisa uma só vez
        Schema::table('descargas', fn (Blueprint $t) => $t->string('atraso_avisado', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('descargas', fn (Blueprint $t) => $t->dropColumn('atraso_avisado'));
    }
};
