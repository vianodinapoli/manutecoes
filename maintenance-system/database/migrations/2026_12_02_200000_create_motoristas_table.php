<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Motoristas registados: os seus dados e o passaporte, ligados às médias pelo nome escrito nos abastecimentos. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('motoristas', function (Blueprint $t) {
            $t->id();
            $t->string('nome');
            $t->string('chave')->unique();               // nome normalizado: liga aos abastecimentos
            $t->json('outros_nomes')->nullable();         // outras formas como o nome aparece nos abastecimentos
            $t->string('empresa')->nullable();
            $t->string('telefone', 40)->nullable();
            $t->string('nacionalidade', 60)->nullable();
            $t->string('passaporte_numero', 40)->nullable();
            $t->date('passaporte_validade')->nullable();
            $t->string('carta_conducao', 40)->nullable();
            $t->date('carta_validade')->nullable();
            $t->string('passaporte_path')->nullable();    // disco privado: só se vê com sessão e permissão
            $t->string('passaporte_mime', 60)->nullable();
            $t->string('foto_path')->nullable();          // foto do motorista, também no disco privado
            $t->string('foto_mime', 60)->nullable();
            $t->text('notas')->nullable();
            $t->string('alterado_por')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('motoristas');
    }
};
