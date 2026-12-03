<?php

namespace App\Exports;

use App\Services\MediasCombustivel;
use Carbon\Carbon;

/** Lista dos equipamentos marcados na página das médias, separada por empresa. */
final class MediasSelecionadosXlsx
{
    public static function gerar(array $d, string $nome)
    {
        $x   = XlsxHelper::nova();
        $s   = XlsxHelper::folha($x, 'Selecionados', true);
        $un  = MediasCombustivel::unidade($d['emHoras']);
        $dia = fn ($v) => $v ? Carbon::parse($v)->format('d/m/Y') : '—';
        $f   = $d['f'];
        $cab = ['Matrícula / ID', 'Proprietário', $d['emHoras'] ? 'Operadores' : 'Motoristas', 'Abastecimentos', 'Abastecido (L)',
            $d['emHoras'] ? 'Horas' : 'Km', "Média ($un)", "Último ($un)", 'Estado'];
        $n   = count($cab);

        XlsxHelper::titulo($s, "Médias de consumo: {$d['titulo']} selecionados",
            ($f['de'] || $f['ate'] ? $dia($f['de']) . '  →  ' . $dia($f['ate']) : 'Todo o período') . ' · Média geral: ' . MediasCombustivel::med($d['total']) . " $un", $n);

        $l = 4;
        foreach ($d['porEmpresa'] as $e) {
            $l = XlsxHelper::secao($s, $l, "{$e['nome']} · média " . MediasCombustivel::med($e['media']) . " $un", $n);
            XlsxHelper::cabecalho($s, $l++, $cab);
            $de = $l;
            foreach ($e['linhas'] as $r) {
                XlsxHelper::escrever($s, $l++, [$r['equipamento']->matricula, $r['equipamento']->proprietario, implode(', ', $r['motoristas']),
                    $r['abastecimentos'], $r['abastecido'], $r['feito'], $r['media'], $r['ultima'], self::estado($r)]);
            }
            XlsxHelper::formato($s, $de, $l - 1, [4 => XlsxHelper::INT, 5 => XlsxHelper::INT, 6 => XlsxHelper::T1, 7 => '0.00', 8 => '0.00']);
            XlsxHelper::grelha($s, $de, $l - 1, $n);
            XlsxHelper::escrever($s, $l, ['Total ' . $e['nome'], null, null, null, $e['abastecido'], $e['feito'], $e['media']]);
            XlsxHelper::formato($s, $l, $l, [5 => XlsxHelper::INT, 6 => XlsxHelper::T1, 7 => '0.00']);
            XlsxHelper::totais($s, $l, $n);
            $l += 2;
        }
        XlsxHelper::larguras($s, [13, 16, 22, 8, 10, 9, 10, 10, 18]);
        // Na vertical, a caber na largura da folha
        $s->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT);
        $s->getPageMargins()->setLeft(0.4)->setRight(0.4)->setTop(0.5)->setBottom(0.5);
        $s->getStyle('A1:I' . $l)->getAlignment()->setWrapText(true);
        $s->getStyle('A1:A3')->getAlignment()->setWrapText(false);

        return XlsxHelper::descarregar($x, $nome);
    }

    public static function estado(array $r): string
    {
        return collect([
            $r['alerta'] ? "+{$r['alerta']}% do normal" : null,
            $r['avisos'] ? count($r['avisos']) . ' leitura(s) a corrigir' : null,
            $r['media'] === null ? 'Sem dados suficientes' : null,
        ])->filter()->implode(' · ') ?: 'Normal';
    }
}
