<?php

namespace App\Exports;

use App\Services\MediasCombustivel;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

final class FolhaMediasXlsx
{
    public static function gerar(array $m, string $titulo, string $data)
    {
        $x   = XlsxHelper::nova();
        $s   = XlsxHelper::folha($x, 'Folha do dia', true);
        $h   = $m['emHoras'];
        $cab = ['Matrícula', 'Destino', $h ? 'Horas anterior' : 'Kms anterior', $h ? 'Horas actual' : 'Kms actual', $h ? 'Horas feitas' : 'Kms feitos',
            'Qtd. abastecida (L)', 'Média (' . MediasCombustivel::unidade($h) . ')', $h ? 'Operador' : 'Motorista', 'Proprietário', 'Nota'];
        XlsxHelper::titulo($s, "Folha do dia: $titulo", 'Data ' . Carbon::parse($data)->format('d/m/Y'), count($cab));

        $l = 4;
        foreach ($m['empresas'] as $e) {
            XlsxHelper::celula($s, 1, $l, $e['nome']);
            $s->mergeCells([1, $l, count($cab), $l]);
            $s->getStyle([1, $l])->getFont()->setBold(true)->setSize(13);
            $s->getStyle([1, $l])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            XlsxHelper::cabecalho($s, ++$l, $cab);
            $ini = ++$l;
            foreach ($e['linhas'] as $r) {
                XlsxHelper::escrever($s, $l++, [$r['equipamento']->matricula, $r['destino'], $r['anterior'], $r['actual'], $r['feito'],
                    $r['abastecido'], $r['media'], $r['motorista'], $r['equipamento']->proprietario, $r['nota']]);
            }
            XlsxHelper::escrever($s, $l, ['TOTAL', null, null, null, $e['feito'], $e['abastecido'], $e['media']]);
            XlsxHelper::formato($s, $ini, $l, [3 => $h ? XlsxHelper::T1 : XlsxHelper::INT, 4 => $h ? XlsxHelper::T1 : XlsxHelper::INT, 5 => $h ? XlsxHelper::T1 : XlsxHelper::INT, 6 => XlsxHelper::INT, 7 => '0.00']);
            XlsxHelper::grelha($s, $ini, $l, count($cab));
            XlsxHelper::totais($s, $l, count($cab));
            $l += 2;
        }
        XlsxHelper::larguras($s, [18, 24, 15, 15, 13, 18, 18, 24, 26, 44]);

        return XlsxHelper::descarregar($x, 'Folha_' . \Illuminate\Support\Str::ascii($titulo) . "_$data.xlsx");
    }
}
