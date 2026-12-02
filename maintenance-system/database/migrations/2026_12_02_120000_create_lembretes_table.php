<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lembretes já enviados (ex.: "pedidos-internos:2026-12-02"): cada um sai uma só vez,
        // mesmo que se limpe a cache ou o servidor reinicie
        if (! Schema::hasTable('lembretes')) {
            Schema::create('lembretes', function (Blueprint $t) {
                $t->string('chave', 80)->primary();
                $t->timestamp('enviado_em')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lembretes');
    }
};
