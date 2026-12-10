<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Conferência dos números no fim da descarga: null → em_curso (azul) → concluida (verde)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discharge_operations', function (Blueprint $t) {
            $t->string('conferencia', 20)->nullable()->after('status');
            $t->timestamp('conferencia_inicio_em')->nullable()->after('conferencia');
            $t->foreignId('conferencia_inicio_por')->nullable()->after('conferencia_inicio_em')->constrained('users')->nullOnDelete();
            $t->timestamp('conferencia_fim_em')->nullable()->after('conferencia_inicio_por');
            $t->foreignId('conferencia_fim_por')->nullable()->after('conferencia_fim_em')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('discharge_operations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('conferencia_inicio_por');
            $t->dropConstrainedForeignId('conferencia_fim_por');
            $t->dropColumn(['conferencia', 'conferencia_inicio_em', 'conferencia_fim_em']);
        });
    }
};
