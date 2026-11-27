#!/usr/bin/env bash
# Backend (Laravel): edição do camião só por gestor, com registo de quem alterou.
# Uso, na raiz do projeto LARAVEL:   bash laravel-edicao.sh
set -euo pipefail

[ -f artisan ] || { echo "Corra isto na raiz do projeto Laravel (onde está o ficheiro 'artisan')."; exit 1; }

mkdir -p app/Http/Controllers app/Models database/migrations

# ------------------------------------------------------------ Migration
cat > "database/migrations/$(date +%Y_%m_%d_%H%M%S)_add_edicao_to_discharges.php" <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('discharges', function (Blueprint $t) {
            if (!Schema::hasColumn('discharges', 'observacoes')) {
                $t->text('observacoes')->nullable();
            }
            $t->foreignId('editado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('editado_em')->nullable();
        });

        // Histórico: uma linha por edição, com quem fez, quando e o que mudou.
        Schema::create('discharge_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('discharge_id')->constrained('discharges')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('user_nome')->nullable(); // guarda o nome mesmo que o utilizador seja apagado
            $t->json('alteracoes');
            $t->timestamps();
            $t->index(['discharge_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discharge_edits');
        Schema::table('discharges', function (Blueprint $t) {
            $t->dropConstrainedForeignId('editado_por');
            $t->dropColumn('editado_em');
        });
    }
};
EOF

# ------------------------------------------------------------ Model
cat > app/Models/DischargeEdit.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DischargeEdit extends Model
{
    protected $fillable = ['discharge_id', 'user_id', 'user_nome', 'alteracoes'];

    protected $casts = ['alteracoes' => 'array'];

    public function discharge(): BelongsTo
    {
        return $this->belongsTo(Discharge::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
EOF

# ------------------------------------------------------------ Controller
cat > app/Http/Controllers/DischargeEditController.php <<'EOF'
<?php

namespace App\Http\Controllers;

use App\Models\Discharge;
use App\Models\DischargeEdit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DischargeEditController extends Controller
{
    public function update(Request $request, Discharge $discharge): JsonResponse
    {
        // A decisão é SEMPRE do servidor: esconder o botão no ecrã não protege nada.
        $user = $request->user();
        abort_unless(
            $user && strtolower(trim((string) ($user->role ?? ''))) === 'gestor',
            403,
            'Só o gestor pode editar registos.'
        );

        $dados = $request->validate([
            'matricula'      => ['sometimes', 'required', 'string', 'max:30'],
            'motorista'      => ['sometimes', 'required', 'string', 'max:120'],
            'transportadora' => ['sometimes', 'required', 'string', 'max:120'],
            'numero_guia'    => ['sometimes', 'required', 'string', 'max:60'],
            'tipo_atrelado'  => ['sometimes', 'nullable', 'in:normal,link'],
            'observacoes'    => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        // Só conta o que realmente mudou (de → para).
        $alteracoes = [];
        foreach ($dados as $campo => $novo) {
            $antigo = $discharge->{$campo};
            if ((string) ($antigo ?? '') !== (string) ($novo ?? '')) {
                $alteracoes[$campo] = ['de' => $antigo, 'para' => $novo];
            }
        }

        if ($alteracoes) {
            DB::transaction(function () use ($discharge, $dados, $alteracoes, $user) {
                // O utilizador vem da sessão/token, nunca do corpo do pedido.
                $discharge->forceFill($dados + [
                    'editado_por' => $user->id,
                    'editado_em'  => now(),
                ])->save();

                DischargeEdit::create([
                    'discharge_id' => $discharge->id,
                    'user_id'      => $user->id,
                    'user_nome'    => $user->name,
                    'alteracoes'   => $alteracoes,
                ]);
            });
        }

        return response()->json([
            'ok'               => true,
            'alterado'         => (bool) $alteracoes,
            'editado_por_nome' => $alteracoes ? $user->name : null,
            'editado_em'       => $alteracoes ? now()->toIso8601String() : null,
        ]);
    }
}
EOF

cat <<'MSG'

Ficheiros criados. Faltam 4 passos manuais:

1) Rota (routes/api.php, dentro do grupo com auth):
   Route::patch('discharges/{discharge}', [\App\Http\Controllers\DischargeEditController::class, 'update']);

2) No model App\Models\Discharge, adicione:
   public function editor() { return $this->belongsTo(User::class, 'editado_por'); }
   public function edicoes() { return $this->hasMany(DischargeEdit::class)->latest(); }

3) Na resposta de GET /discharges/{id} e da lista de camiões, acrescente:
   'observacoes'      => $d->observacoes,
   'editado_por_nome' => $d->editor?->name,
   'editado_em'       => $d->editado_em?->toIso8601String(),
   // só no detalhe/edição:
   'historico' => $d->edicoes->take(10)->map(fn ($e) => [
       'utilizador' => $e->user_nome, 'em' => $e->created_at->toIso8601String(), 'alteracoes' => $e->alteracoes,
   ])->values(),

4) php artisan migrate
MSG
