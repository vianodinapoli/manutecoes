<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Só uma empresa pode ficar em dívida: uma localização ("Pátio Norte") não passa a empresa sozinha
        Schema::table('fuel_requests', fn (Blueprint $t) => $t->string('local_tipo', 12)->default('empresa')); // empresa | localizacao
    }

    public function down(): void
    {
        Schema::table('fuel_requests', fn (Blueprint $t) => $t->dropColumn('local_tipo'));
    }
};
