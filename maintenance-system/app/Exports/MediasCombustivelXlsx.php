<?php

namespace App\Exports;

use App\Services\MediasCombustivel;
use Carbon\Carbon;

final class MediasCombustivelXlsx
{
    public static function gerar(array $m, string $titulo, array $f)
    {
        $x   = XlsxHelper::nova();
        $un  = MediasCombustivel::unidade($m['emHoras']);
        $fez = $m['emHoras'] ? 'Horas' : 'Km';
        $dia = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : '—';
        $sub = ($f['de'] || $f['ate'] ? $dia($f['de']) . '  →  ' . $dia($f['ate']) : 'Todo o período') . ($f['empresa'] !== '' ? " · {$f['empresa']}" : '');

        $folha = function (string $nome, array $cab, array $linhas, array $formatos, array $larguras, bool $primeira = false) use ($x, $titulo, $sub) {
            $s = XlsxHelper::folha($x, $nome, $primeira);
            XlsxHelper::titulo($s, "Médias de consumo: $titulo", $sub, count($cab));
            XlsxHelper::cabecalho($s, 4, $cab);
            $l = 5;
            foreach ($linhas as $linha) {
                XlsxHelper::escrever($s, $l++, $linha);
            }
            if ($linhas) {
                XlsxHelper::formato($s, 5, $l - 1, $formatos);
                XlsxHelper::grelha($s, 5, $l - 1, count($cab));
                XlsxHelper::tabela($s, 4, $l - 1, count($cab));
            }
            XlsxHelper::larguras($s, $larguras);
        };

        $folha('Por empresa', ['Empresa', $titulo, 'Abastecido (L)', 'Litros na média', $fez, "Média ($un)"],
            $m['empresas']->map(fn ($e) => [$e['nome'], $e['equipamentos'], $e['abastecido'], $e['litros'], $e['feito'], $e['media']])->all(),
            [2 => XlsxHelper::INT, 3 => XlsxHelper::INT, 4 => XlsxHelper::INT, 5 => XlsxHelper::T1, 6 => '0.00'], [28, 12, 16, 16, 14, 18], true);

        $folha('Por equipamento', ['Matrícula / ID', 'Empresa', 'Proprietário', $m['emHoras'] ? 'Operadores' : 'Motoristas', 'Destinos', 'Abastecimentos', 'Sem leitura', 'Abastecido (L)', 'Litros na média', $fez, "Média ($un)", "Último ($un)", 'Acima do normal (%)', 'Leituras a corrigir'],
            $m['linhas']->map(fn ($l) => [$l['equipamento']->matricula, $l['equipamento']->empresa, $l['equipamento']->proprietario, implode(', ', $l['motoristas']), implode(', ', $l['destinos']), $l['abastecimentos'], $l['sem_leitura'], $l['abastecido'],
                $l['litros'], $l['feito'], $l['media'], $l['ultima'], $l['alerta'], count($l['avisos'])])->all(),
            array_fill_keys([6, 7, 8, 9, 13, 14], XlsxHelper::INT) + [10 => XlsxHelper::T1, 11 => '0.00', 12 => '0.00'], [20, 24, 26, 30, 26, 15, 13, 15, 16, 13, 17, 17, 19, 19]);

        $det = [];
        foreach ($m['linhas'] as $l) {
            foreach ($l['intervalos'] as $i) {
                $det[] = [XlsxHelper::dia(Carbon::parse($i['data'])), $l['equipamento']->matricula, $l['equipamento']->empresa, $i['motorista'], $i['destino'], $i['de'], $i['ate'], $i['feito'], $i['litros'], $i['media']];
            }
        }
        $folha('Intervalos', ['Data', 'Matrícula / ID', 'Empresa', $m['emHoras'] ? 'Operador' : 'Motorista', 'Destino', 'Leitura anterior', 'Leitura', $fez, 'Litros', "Média ($un)"], $det,
            [1 => XlsxHelper::DATA, 6 => XlsxHelper::T1, 7 => XlsxHelper::T1, 8 => XlsxHelper::T1, 9 => XlsxHelper::INT, 10 => '0.00'], [12, 20, 24, 26, 22, 17, 14, 12, 12, 17]);

        foreach (['porMotorista' => $m['emHoras'] ? 'Por operador' : 'Por motorista', 'porDestino' => 'Por destino'] as $k => $nome) {
            $folha($nome, ['Nome', 'Vezes', $titulo, $fez, 'Litros', "Média ($un)"],
                $m[$k]->map(fn ($g) => [$g['nome'], $g['vezes'], $g['equipamentos'], $g['feito'], $g['litros'], $g['media']])->all(),
                [2 => XlsxHelper::INT, 3 => XlsxHelper::INT, 4 => XlsxHelper::T1, 5 => XlsxHelper::INT, 6 => '0.00'], [30, 10, 12, 14, 12, 18]);
        }

        return XlsxHelper::descarregar($x, 'Medias_' . \Illuminate\Support\Str::ascii($titulo) . '_' . now(XlsxHelper::TZ)->format('Ymd') . '.xlsx');
    }
}
