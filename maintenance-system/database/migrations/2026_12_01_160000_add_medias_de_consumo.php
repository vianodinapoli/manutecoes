<?php

use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Camião, viatura ou máquina que abastece. O tipo fica por classificar quando não se sabe.
        Schema::create('fuel_equipamentos', function (Blueprint $t) {
            $t->id();
            $t->string('chave', 60)->unique();        // matrícula sem espaços nem traços: "AAB 006 TT" = "AAB-006-TT"
            $t->string('matricula', 50);
            $t->string('tipo', 10)->nullable()->index(); // camiao | viatura | maquina
            $t->string('empresa', 100)->nullable();   // empresa dona
            $t->string('alterado_por')->nullable();
            $t->timestamps();
        });

        Schema::table('fuel_logs', function (Blueprint $t) {
            $t->string('plate_key', 60)->nullable()->index();
            $t->decimal('horimetro', 12, 1)->nullable();
            $t->string('sem_leitura', 150)->nullable(); // porque não há km nem horímetro
        });

        // Horímetros já pedidos no tablet: até agora só iam para a nota da saída
        foreach (DB::table('fuel_requests')->where('leitura_tipo', 'horimetro')->whereNotNull('fuel_log_id')->get(['fuel_log_id', 'leitura']) as $p) {
            DB::table('fuel_logs')->where('id', $p->fuel_log_id)->update(['horimetro' => $p->leitura]);
        }

        // Do mais recente para o mais antigo: a empresa que fica é a última conhecida
        $vistas = [];
        FuelLog::orderByDesc('id')->get()->each(function (FuelLog $log) use (&$vistas) {
            DB::table('fuel_logs')->where('id', $log->id)->update(['plate_key' => FuelEquipamento::chave($log->plate)]);
            // Uma vez por matrícula (a mais recente): repetir só repetia as mesmas procuras
            if (! isset($vistas[$k = FuelEquipamento::chave($log->plate)])) {
                $vistas[$k] = true;
                FuelEquipamento::garantir($log);
            }
        });
    }

    public function down(): void
    {
        Schema::table('fuel_logs', function (Blueprint $t) {
            $t->dropIndex(['plate_key']);
            $t->dropColumn(['plate_key', 'horimetro', 'sem_leitura']);
        });
        Schema::dropIfExists('fuel_equipamentos');
    }
};
