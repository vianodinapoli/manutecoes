<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // N.º do ticket (talão) da balança, indicado ao lançar o camião na Central
        Schema::table('descargas', function (Blueprint $t) {
            $t->string('ticket_balanca', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('descargas', function (Blueprint $t) {
            $t->dropColumn('ticket_balanca');
        });
    }
};
