<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // Cada passo do pedido interno: criado, estado, artigo, editado e mensagens (a conversa)
        if (! Schema::hasTable('material_purchase_eventos')) {
            Schema::create('material_purchase_eventos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('material_purchase_id')->constrained()->cascadeOnDelete();
                $t->string('tipo', 12);                 // criado | estado | item | editado | mensagem
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->string('quem')->nullable();
                $t->boolean('do_pedinte')->default(false); // escrito por quem fez o pedido (senão, pela central)
                $t->text('texto')->nullable();
                $t->json('dados')->nullable();          // de/para, artigo...
                $t->timestamp('created_at')->nullable()->index();
            });
        }

        Schema::table('material_purchases', function (Blueprint $t) {
            if (! Schema::hasColumn('material_purchases', 'client_uuid')) {
                $t->uuid('client_uuid')->nullable()->unique(); // reenviar sem rede não duplica
                // Último passo que cada lado já viu: o que vem depois é novo para ele
                $t->unsignedBigInteger('visto_pedinte_ate')->nullable();
                $t->unsignedBigInteger('visto_central_ate')->nullable();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('pedidos internos tablet', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('material_purchase_eventos');
        Schema::table('material_purchases', function (Blueprint $t) {
            $t->dropUnique(['client_uuid']);
            $t->dropColumn(['client_uuid', 'visto_pedinte_ate', 'visto_central_ate']);
        });
    }
};
