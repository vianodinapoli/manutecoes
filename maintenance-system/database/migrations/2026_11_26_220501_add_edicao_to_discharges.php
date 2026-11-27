<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            if (!Schema::hasColumn('descargas', 'observacoes')) {
                $t->text('observacoes')->nullable();
            }
            $t->foreignId('editado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('editado_em')->nullable();
        });

        // Histórico: uma linha por edição, com quem fez, quando e o que mudou.
        Schema::create('discharge_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('discharge_id')->constrained('descargas')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('user_nome')->nullable(); // guarda o nome mesmo que o utilizador seja apagado
            $t->json('alteracoes');
            $t->timestamps();
            $t->index(['discharge_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discharge_edits');
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('editado_por');
            $t->dropColumn('editado_em');
        });
    }
};
