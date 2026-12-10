<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Visto da conferência por camião (marcado na central durante a conferência da operação)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->timestamp('conferido_em')->nullable()->after('registado_central');
            $t->foreignId('conferido_por')->nullable()->after('conferido_em')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('conferido_por');
            $t->dropColumn('conferido_em');
        });
    }
};
