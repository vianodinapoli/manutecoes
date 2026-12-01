<?php

use App\Support\Paginas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * 1. Aprovação dos pedidos de combustível.
 * 2. Cada página passa a ter a sua permissão. Ninguém perde nem ganha acesso: quem tinha o módulo fica com
 *    as páginas dele, e o que vinha do cargo passa para o utilizador, para se poder tirar na ficha.
 */
return new class extends Migration
{
    /** permissão antiga => páginas que já abria */
    private const DIVIDE = [
        'acesso combustivel' => ['combustivel pedir', 'combustivel lista', 'combustivel medias', 'combustivel frota'],
        'acesso discharges'  => ['dashboard descargas', 'dashboard saidas', 'acesso saidas', 'acesso contentores', 'acesso arquivo'],
        'acesso manutencoes' => ['acesso consumo'],
        'acesso pedidos'     => ['acesso requisicoes'],
    ];

    public function up(): void
    {
        // O SQLite não desfaz o que já fez se algo falhar a meio: assim pode repetir-se
        if (! Schema::hasColumn('fuel_requests', 'aprovado_em')) {
            Schema::table('fuel_requests', function (Blueprint $t) {
                $t->foreignId('aprovado_por')->nullable()->constrained('users')->nullOnDelete();
                $t->string('aprovado_por_nome')->nullable();
                $t->timestamp('aprovado_em')->nullable();
            });
        }

        // Com a lista em cache desactualizada, as permissões pareciam já existir e não se criavam
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (array_keys(Paginas::todas()) as $p) {
            Permission::findOrCreate($p, 'web');
        }
        DB::transaction(function () {
            $ids = DB::table('permissions')->where('guard_name', 'web')->pluck('id', 'name');
            $cargos = DB::table('roles')->where('guard_name', 'web')->pluck('id', 'name');

            $dar = function (int $user, array $nomes) use ($ids) {
                foreach ($nomes as $n) {
                    DB::table('model_has_permissions')->insertOrIgnore(['permission_id' => $ids[$n], 'model_type' => \App\Models\User::class, 'model_id' => $user]);
                }
            };
            $comCargo = fn (string $c) => isset($cargos[$c]) ? DB::table('model_has_roles')->where('role_id', $cargos[$c])->pluck('model_id')->all() : [];
            $gestores = $comCargo('gestor');
            $super    = $comCargo('super-admin');

            // O que vinha do cargo (ex.: Dashboard para todos) passa para cada utilizador
            foreach ($cargos->except('super-admin') as $cargo) {
                $doCargo = DB::table('role_has_permissions')->where('role_id', $cargo)->whereIn('permission_id', $ids->only(array_keys(Paginas::todas())))->pluck('permission_id');
                $nomes = $ids->flip()->only($doCargo->all())->values()->all();
                foreach (DB::table('model_has_roles')->where('role_id', $cargo)->pluck('model_id') as $u) {
                    if (! in_array($u, $super)) {
                        $dar($u, $nomes);
                    }
                }
                DB::table('role_has_permissions')->where('role_id', $cargo)->whereIn('permission_id', $doCargo)->delete();
            }

            foreach (DB::table('users')->pluck('id') as $u) {
                if (in_array($u, $super)) {
                    continue;
                }
                $tem = DB::table('model_has_permissions')->where('model_type', \App\Models\User::class)->where('model_id', $u)->pluck('permission_id')->all();
                $tinha = $ids->flip()->only($tem)->values()->all();
                foreach (self::DIVIDE as $antiga => $novas) {
                    if (in_array($antiga, $tinha, true)) {
                        $dar($u, $novas);
                    }
                }
                if (in_array($u, $gestores)) {
                    if (in_array('acesso combustivel', $tinha, true)) {
                        $dar($u, [Paginas::APROVAR]);
                    }
                    if (in_array('acesso pedidos', $tinha, true) || in_array('requisicoes-material', $tinha, true)) {
                        $dar($u, ['acesso fornecedores', 'acesso requisicoes']); // já os via no menu
                    }
                }
            }
            // Quem já pediu combustível continua a poder pedir
            foreach (DB::table('fuel_requests')->whereNotNull('pedido_por')->distinct()->pluck('pedido_por') as $u) {
                if (! in_array($u, $super)) {
                    $dar($u, ['combustivel pedir']);
                }
            }

            if (isset($cargos['super-admin'])) {
                foreach ($ids as $id) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $cargos['super-admin']]);
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('fuel_requests')->where('estado', 'aprovado')->update(['estado' => 'pendente']);
        Schema::table('fuel_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('aprovado_por');
            $t->dropColumn(['aprovado_por_nome', 'aprovado_em']);
        });
        // As permissões ficam: tirá-las podia fechar páginas a quem as usa
    }
};
