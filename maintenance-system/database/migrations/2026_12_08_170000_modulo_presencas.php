<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Módulo Presenças: cartões de acesso com QR, leitura no tablet, horários, ausências e bafómetro. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presenca_empresas', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120);
            $t->string('codigo', 10)->unique();          // prefixo dos cartões: FEM-0007
            $t->string('hora_entrada', 5)->default('07:30');
            $t->string('hora_saida', 5)->default('17:00');
            $t->string('sabado_saida', 5)->nullable();   // null = não trabalha ao sábado
            $t->unsignedSmallInteger('tolerancia_min')->default(10);
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });

        Schema::create('presenca_pessoas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('presenca_empresas')->cascadeOnDelete();
            $t->string('tipo', 12)->default('trabalhador'); // motorista | trabalhador
            $t->string('nome', 150);
            $t->string('funcao', 100)->nullable();
            $t->string('telefone', 30)->nullable();
            $t->string('foto_path')->nullable();
            $t->foreignId('motorista_id')->nullable()->constrained('motoristas')->nullOnDelete();
            $t->foreignId('viatura_id')->nullable()->constrained('fuel_equipamentos')->nullOnDelete();
            $t->string('hora_entrada', 5)->nullable();   // null = horário da empresa
            $t->string('hora_saida', 5)->nullable();
            $t->string('cartao_codigo', 20)->unique();
            $t->string('cartao_token', 40)->unique();    // o que vai no QR
            $t->boolean('activo')->default(true);
            $t->text('notas')->nullable();
            $t->timestamps();
        });

        Schema::create('presenca_registos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pessoa_id')->constrained('presenca_pessoas')->cascadeOnDelete();
            $t->date('data')->index();
            $t->timestamp('entrada_em')->nullable();
            $t->timestamp('saida_em')->nullable();
            $t->foreignId('entrada_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('saida_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('viatura_id')->nullable()->constrained('fuel_equipamentos')->nullOnDelete();
            $t->boolean('outra_viatura')->default(false);
            $t->integer('atraso_min')->default(0);       // > 0 atrasado, < 0 chegou cedo
            $t->boolean('meio_dia')->default(false);     // entrou muito depois da hora
            $t->string('nota', 500)->nullable();
            $t->timestamps();
            $t->unique(['pessoa_id', 'data']);
        });

        Schema::create('presenca_ausencias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pessoa_id')->constrained('presenca_pessoas')->cascadeOnDelete();
            $t->date('de');
            $t->date('ate');
            $t->string('tipo', 20)->default('ferias');   // ferias | baixa | justificada | outro
            $t->string('nota', 500)->nullable();
            $t->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('presenca_notas_dia', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pessoa_id')->constrained('presenca_pessoas')->cascadeOnDelete();
            $t->date('data');
            $t->string('nota', 500);
            $t->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['pessoa_id', 'data']);
        });

        Schema::create('presenca_bafometro', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pessoa_id')->constrained('presenca_pessoas')->cascadeOnDelete();
            $t->foreignId('registo_id')->nullable()->constrained('presenca_registos')->nullOnDelete();
            $t->decimal('valor', 5, 2);                  // g/L
            $t->boolean('positivo')->default(false);
            $t->json('testemunhas')->nullable();
            $t->string('observacoes', 1000)->nullable();
            $t->string('documento_path')->nullable();    // auto assinado (scan)
            $t->string('documento_mime', 60)->nullable();
            $t->foreignId('feito_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('em');
            $t->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('acesso presencas', 'web');
        Permission::findOrCreate('presencas tablet', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('presenca_bafometro');
        Schema::dropIfExists('presenca_notas_dia');
        Schema::dropIfExists('presenca_ausencias');
        Schema::dropIfExists('presenca_registos');
        Schema::dropIfExists('presenca_pessoas');
        Schema::dropIfExists('presenca_empresas');
    }
};
