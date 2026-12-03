<?php

namespace App\Services;

use App\Models\FuelLog;
use App\Models\User;
use App\Support\Paginas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Ao registar um abastecimento, quem o regista pode escolher quem é avisado no telemóvel. */
class AvisoAbastecimento
{
    /** Quem se pode escolher: quem tem alguma página do combustível e os super-admins. Nunca quem regista. */
    public static function pessoas(?User $quem = null): Collection
    {
        return User::orderBy('name')->get()
            ->filter(fn (User $u) => $u->id !== $quem?->id && ($u->hasRole('super-admin') || Paginas::temCombustivel($u)))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values();
    }

    /** Os ids escolhidos que são mesmo de pessoas que se podem avisar. */
    public static function escolhidos(Request $request): array
    {
        $ids = $request->validate(['avisar' => 'nullable|array|max:50', 'avisar.*' => 'integer'])['avisar'] ?? [];

        return $ids ? self::pessoas($request->user())->whereIn('id', $ids)->pluck('id')->all() : [];
    }

    /** Envia depois da resposta, para quem regista não ficar à espera. */
    public static function enviar(FuelLog $log, array $ids): void
    {
        // Os gestores que escolheram receber sempre os abastecimentos também recebem, mesmo sem ninguém escolhido
        if ($ids || User::role('gestor')->whereNotNull('avisos_sempre')->exists()) {
            [$id, $quem] = [$log->id, auth()->id()];
            dispatch(fn () => app(NotificacoesPush::class)->abastecimento(FuelLog::findOrFail($id), $ids, $quem))->afterResponse();
        }
    }
}
