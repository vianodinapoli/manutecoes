<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Apagar um tanque tira-o de uso, mas os movimentos e as dívidas dele mantêm-se
        Schema::table('tanks', fn (Blueprint $t) => $t->softDeletes());

        // Quem criou, editou, apagou ou reactivou cada tanque. Só se acrescenta, nunca se altera.
        Schema::create('tank_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tank_id')->constrained('tanks');
            $t->string('tank_nome', 100);                  // como se chamava nesse momento
            $t->string('acao', 20);                        // criado | editado | apagado | reactivado
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('user_nome')->nullable();           // fica mesmo que o utilizador seja apagado
            $t->double('stock')->nullable();               // stock nesse momento
            $t->text('justificacao')->nullable();
            $t->json('detalhes')->nullable();              // alterações de → para, destino do combustível...
            $t->timestamp('created_at')->nullable();
            $t->index(['tank_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tank_histories');
        Schema::table('tanks', fn (Blueprint $t) => $t->dropSoftDeletes());
    }
};
