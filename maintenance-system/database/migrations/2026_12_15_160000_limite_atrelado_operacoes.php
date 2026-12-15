<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Limite normal/link por operação, em toneladas (peso estimado: sacos × kg do plano).
 * Antes era fixo em 24 sacos; as operações que já existem ficam com o equivalente
 * (24 × o saco mais pesado do plano), para não mudar o que já foi classificado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discharge_operations', function (Blueprint $t) {
            $t->decimal('limite_atrelado_t', 6, 2)->nullable()->after('quantidade_esperada');
        });

        foreach (DB::table('discharge_operations')->pluck('id') as $id) {
            $kg = (float) DB::table('discharge_operation_items')
                ->where('operation_id', $id)
                ->where('unidade', 'saco')
                ->max('peso_unitario_kg');

            DB::table('discharge_operations')->where('id', $id)->update([
                'limite_atrelado_t' => $kg > 0 ? round(24 * $kg / 1000, 2) : 28.8,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('discharge_operations', function (Blueprint $t) {
            $t->dropColumn('limite_atrelado_t');
        });
    }
};
