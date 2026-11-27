<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UUID gerado no tablet: garante que reenviar o mesmo registo nunca o duplica.
        // Nullable + unique: as descargas antigas (sem UUID) não são afectadas.
        Schema::table('descargas', function (Blueprint $t) {
            $t->uuid('client_uuid')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropUnique(['client_uuid']);
            $t->dropColumn('client_uuid');
        });
    }
};
