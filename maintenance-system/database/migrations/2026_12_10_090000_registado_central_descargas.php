<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marcação manual (na edição): camião registado na central, sem os 4 tempos. Só mostra uma nota cinza na lista. */
    public function up(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->boolean('registado_central')->default(false)->after('lancado_central');
        });
    }

    public function down(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropColumn('registado_central');
        });
    }
};
