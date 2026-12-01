<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pedido feito no tablet; o operador da bomba completa-o (tanque e contadores) e nasce a saída.
        Schema::create('fuel_requests', function (Blueprint $t) {
            $t->id();
            $t->uuid('client_uuid')->nullable()->unique();   // reenviar o mesmo pedido não o duplica
            $t->string('matricula', 50);                     // matrícula ou ID do equipamento
            $t->string('leitura_tipo', 10);                  // km | horimetro
            $t->decimal('leitura', 12, 1);
            $t->string('operador', 100);                     // quem conduz / opera o equipamento
            $t->string('referencia', 100)->nullable();
            $t->decimal('quantidade', 10, 2);                // litros pedidos
            $t->string('local', 100);                        // localização ou empresa
            $t->string('estado', 12)->default('pendente')->index(); // pendente | atendido | recusado | cancelado
            $t->foreignId('pedido_por')->nullable()->constrained('users')->nullOnDelete();
            $t->string('pedido_por_nome')->nullable();
            $t->foreignId('tratado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->string('tratado_por_nome')->nullable();
            $t->timestamp('tratado_em')->nullable();
            $t->string('motivo', 500)->nullable();           // recusa, ou porque se deu mais do que o pedido
            $t->foreignId('fuel_log_id')->nullable()->constrained('fuel_logs')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_requests');
    }
};
