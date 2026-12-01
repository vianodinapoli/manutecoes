<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Dívidas de combustível entre empresas (usado na página, nas devoluções e ao apagar tanques). */
class DividasCombustivel
{
    /** Nome da empresa para comparar: sem espaços a mais nem diferenças de maiúsculas. */
    public static function chave(?string $nome): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $nome)));
    }

    /**
     * Dívida por empresa E por dono do tanque: o que a empresa tira de tanques de outro proprietário,
     * menos o que devolveu aos tanques desse mesmo proprietário. Ex.: a Portocargas abastece num tanque
     * da Bymoze → deve à Bymoze; devolver num tanque da FEM não abate essa dívida.
     * Tanques sem proprietário e saídas sem empresa não geram dívida.
     */
    public function saldos(): array
    {
        $saidas = DB::table('fuel_logs')
            ->join('tanks', 'fuel_logs.tank_id', '=', 'tanks.id')
            ->selectRaw('fuel_logs.company, tanks.owner, SUM(fuel_logs.quantity) as litros, COUNT(*) as movimentos')
            ->groupBy('fuel_logs.company', 'tanks.owner')
            ->get();

        $devolucoes = DB::table('fuel_settlements')
            ->join('tanks', 'fuel_settlements.tank_id', '=', 'tanks.id')
            ->selectRaw('fuel_settlements.company, tanks.owner, SUM(fuel_settlements.quantity) as litros')
            ->groupBy('fuel_settlements.company', 'tanks.owner')
            ->get();

        $acertos = [];
        foreach ($devolucoes as $d) {
            $empresa = self::chave($d->company);
            $dono    = self::chave($d->owner);
            $acertos[$empresa][$dono] = ($acertos[$empresa][$dono] ?? 0) + (float) $d->litros;
        }

        $saldos = [];
        foreach ($saidas as $r) {
            $empresa = self::chave($r->company);
            $dono    = self::chave($r->owner);
            if (in_array($empresa, ['', 'n/a'], true) || $dono === '' || $empresa === $dono) {
                continue;
            }

            $saldos[$empresa] ??= ['empresa' => trim($r->company), 'movimentos' => 0, 'credores' => []];
            $saldos[$empresa]['movimentos'] += (int) $r->movimentos;
            $saldos[$empresa]['credores'][$dono] ??= ['nome' => trim($r->owner), 'saidas' => 0.0];
            $saldos[$empresa]['credores'][$dono]['saidas'] += (float) $r->litros;
        }

        foreach ($saldos as $empresa => &$s) {
            foreach ($s['credores'] as $dono => &$c) {
                // Só conta até ao que deve a este dono: o excesso não paga a dívida a outro
                $c['acertado'] = min($c['saidas'], $acertos[$empresa][$dono] ?? 0.0);
                $c['divida']   = $c['saidas'] - $c['acertado'];
            }
            unset($c);

            uasort($s['credores'], fn ($a, $b) => $b['divida'] <=> $a['divida']);
            foreach (['saidas', 'acertado', 'divida'] as $campo) {
                $s[$campo] = (float) array_sum(array_column($s['credores'], $campo));
            }
        }
        unset($s);

        uasort($saldos, fn ($a, $b) => $b['divida'] <=> $a['divida']);

        return $saldos;
    }

    /** Dívida de uma empresa ao dono de um tanque. */
    public function daEmpresaAoDono(string $empresa, ?string $dono): float
    {
        return $this->saldos()[self::chave($empresa)]['credores'][self::chave($dono)]['divida'] ?? 0.0;
    }

    /** Total que todas as empresas devem a um dono. */
    public function totalAoDono(?string $dono): float
    {
        $chave = self::chave($dono);

        return $chave === '' ? 0.0 : (float) array_sum(array_map(
            fn ($s) => $s['credores'][$chave]['divida'] ?? 0.0,
            $this->saldos()
        ));
    }
}
