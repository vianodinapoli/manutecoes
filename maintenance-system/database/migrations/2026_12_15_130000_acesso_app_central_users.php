<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Último acesso separado por origem: app (tablet / telefone, app.femoperacoes.com) e central (femoperacoes.com).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('ultimo_acesso_app')->nullable()->after('ultimo_acesso');
            $table->timestamp('ultimo_acesso_central')->nullable()->after('ultimo_acesso_app');
        });

        // App: o histórico já existe nos tokens do tablet
        $app = DB::table('personal_access_tokens')
            ->where('tokenable_type', 'App\\Models\\User')
            ->selectRaw('tokenable_id, max(coalesce(last_used_at, created_at)) as em')
            ->groupBy('tokenable_id')->pluck('em', 'tokenable_id');

        foreach (DB::table('users')->get(['id', 'ultimo_acesso']) as $u) {
            $emApp = $app[$u->id] ?? null;
            // Central: só se sabe quando o último acesso geral é mais recente que o último uso da app
            $emCentral = $u->ultimo_acesso && (! $emApp || strtotime($u->ultimo_acesso) > strtotime($emApp) + 120)
                ? $u->ultimo_acesso : null;
            DB::table('users')->where('id', $u->id)->update([
                'ultimo_acesso_app'     => $emApp,
                'ultimo_acesso_central' => $emCentral,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ultimo_acesso_app', 'ultimo_acesso_central']);
        });
    }
};
