<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Support\Collection;

final class RelatorioCombustivelXlsx
{
    public static function gerar(Collection $movimentos, array $f)
    {
        $x   = XlsxHelper::nova();
        $s   = XlsxHelper::folha($x, 'Movimentos', true);
        $dia = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : '—';
        $cab = ['Data', 'Tipo', 'Tanque', 'Identificação', 'Empresa', 'Contador inicial', 'Contador final',
                'Entrada (L)', 'Saída (L)', 'Operador', 'Motorista', 'Km', 'Nota', 'Horímetro', 'Destino'];

        $periodo = $f['from_date'] || $f['to_date'] ? $dia($f['from_date']) . '  →  ' . $dia($f['to_date']) : 'Todo o período';
        XlsxHelper::titulo($s, 'Relatório de combustível', $periodo, count($cab));
        XlsxHelper::cabecalho($s, 4, $cab);

        $num = fn ($v) => $v !== null ? (float) $v : null;
        $l   = 5;
        foreach ($movimentos as $m) {
            $entrada = $m->tipo === 'ENTRADA';
            XlsxHelper::escrever($s, $l++, [
                XlsxHelper::dia(Carbon::parse($m->date)), $m->tipo, $m->tanque_nome, $m->ident, $m->company,
                $num($m->start_counter), $num($m->end_counter),
                $entrada ? (float) $m->quantity : null, $entrada ? null : (float) $m->quantity,
                $m->operator, $m->driver, $num($m->km), $m->notes, $num($m->horimetro), $m->destino,
            ]);
        }

        if ($movimentos->isNotEmpty()) {
            $fim = $l - 1;
            XlsxHelper::formato($s, 5, $fim, [1 => XlsxHelper::DATA] + array_fill_keys([6, 7, 8, 9, 12], XlsxHelper::INT));
            XlsxHelper::grelha($s, 5, $fim, count($cab));
            XlsxHelper::celula($s, 1, $l, 'TOTAL');
            XlsxHelper::soma($s, $l, 8, 5, $fim, XlsxHelper::INT);
            XlsxHelper::soma($s, $l, 9, 5, $fim, XlsxHelper::INT);
            XlsxHelper::totais($s, $l, count($cab));
            XlsxHelper::tabela($s, 4, $fim, count($cab));
        }
        XlsxHelper::larguras($s, [12, 11, 20, 20, 20, 15, 15, 13, 13, 20, 20, 11, 30, 12, 22]);

        return XlsxHelper::descarregar($x, 'Relatorio_Combustivel_' . now(XlsxHelper::TZ)->format('Ymd') . '.xlsx');
    }
}
