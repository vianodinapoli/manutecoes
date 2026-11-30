<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Ajusta se a tabela dos abastecimentos tiver outro nome
    private string $tabela = 'fuel_logs';

    public function up(): void
    {
        Schema::table($this->tabela, function (Blueprint $table) {
            if (!Schema::hasColumn($this->tabela, 'km')) {
                $table->unsignedInteger('km')->nullable();
            }
            if (!Schema::hasColumn($this->tabela, 'notes')) {
                $table->string('notes', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table($this->tabela, function (Blueprint $table) {
            $table->dropColumn(['km', 'notes']);
        });
    }
};
