<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Gestor: vê todas as páginas e recebe sempre os avisos escolhidos. Visita: só vê as páginas atribuídas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->json('avisos_sempre')->nullable()->after('funcao');
        });

        Role::findOrCreate('gestor', 'web');
        Role::findOrCreate('visita', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('avisos_sempre'));
        Role::where('name', 'visita')->where('guard_name', 'web')->delete();
    }
};
