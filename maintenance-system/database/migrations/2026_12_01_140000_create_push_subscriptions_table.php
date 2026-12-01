<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Um registo por telemóvel/navegador que activou as notificações
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->text('endpoint');
            $t->char('endpoint_hash', 64)->unique();   // o endereço é longo demais para índice único
            $t->string('p256dh', 200);
            $t->string('auth', 100);
            $t->string('aparelho', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
