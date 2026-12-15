<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitantes: cartões em branco numa sequência (VIS-0001, VIS-0002…) que o porteiro
 * atribui no tablet a quem chega. Ao sair, o cartão volta a ficar livre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presenca_visitante_cartoes', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('numero')->unique();
            $t->string('codigo', 20)->unique();      // VIS-0001
            $t->string('token', 40)->unique();       // o que vai no QR: FEMV:<token>
            $t->timestamps();
        });

        Schema::create('presenca_visitas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cartao_id')->nullable()->constrained('presenca_visitante_cartoes')->nullOnDelete();
            $t->string('cartao_codigo', 20);         // fica no histórico mesmo que o cartão seja apagado
            $t->string('nome', 150);
            $t->string('motivo', 255);
            $t->foreignId('visitado_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('matricula', 20)->nullable();
            $t->string('foto_viatura_path')->nullable();
            $t->timestamp('entrada_em');
            $t->timestamp('saida_em')->nullable();
            $t->foreignId('entrada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('saida_por')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedSmallInteger('avisos_enviados')->default(0);
            $t->timestamps();
            $t->index(['cartao_id', 'saida_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presenca_visitas');
        Schema::dropIfExists('presenca_visitante_cartoes');
    }
};
