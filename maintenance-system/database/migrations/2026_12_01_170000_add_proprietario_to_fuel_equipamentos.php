<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fuel_equipamentos', fn (Blueprint $t) => $t->string('proprietario', 100)->nullable());
    }

    public function down(): void
    {
        Schema::table('fuel_equipamentos', fn (Blueprint $t) => $t->dropColumn('proprietario'));
    }
};
