<?php

namespace App\Support;

/**
 * Gráfico de linhas em SVG para os PDF (o dompdf não corre JavaScript, por isso não há Chart.js).
 * Devolve um data URI para usar num <img>.
 */
class GraficoSvg
{
    /**
     * @param  string[]  $rotulos  um por ponto (ex.: "set 26")
     * @param  array<int, array{nome: string, cor: string, valores: array<int, float|null>}>  $series
     * @param  float|null  $referencia  linha tracejada (ex.: média da frota)
     */
    public static function linhas(array $rotulos, array $series, ?float $referencia, string $refNome, string $unidade, int $w = 780, int $h = 270): string
    {
        [$esq, $dir, $cima, $baixo] = [44, 16, 16, 44];
        $todos = collect($series)->flatMap(fn ($s) => $s['valores'])->push($referencia)->filter(fn ($v) => $v !== null);
        $min = $todos->isEmpty() ? 0 : $todos->min();
        $max = $todos->isEmpty() ? 1 : $todos->max();
        $folga = max(($max - $min) * 0.15, 1);
        [$min, $max] = [max(0, floor($min - $folga)), ceil($max + $folga)];

        $n  = max(count($rotulos), 1);
        $x  = fn (int $i) => $esq + ($n === 1 ? ($w - $esq - $dir) / 2 : $i * ($w - $esq - $dir) / ($n - 1));
        $y  = fn (float $v) => $cima + ($max - $v) / ($max - $min) * ($h - $cima - $baixo);
        $f  = fn (float $v) => number_format($v, 1, '.', '');
        $num = fn (float $v) => number_format($v, 1, ',', '');
        $e  = fn (string $t) => htmlspecialchars($t, ENT_XML1);

        $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='{$w}' height='{$h}' viewBox='0 0 {$w} {$h}' font-family='Helvetica' font-size='10'>";
        for ($k = 0; $k <= 4; $k++) {
            $v  = $min + ($max - $min) * $k / 4;
            $yy = $f($y($v));
            $svg .= "<line x1='{$esq}' y1='{$yy}' x2='" . ($w - $dir) . "' y2='{$yy}' stroke='#e2e8f0' stroke-width='1'/>"
                . "<text x='" . ($esq - 5) . "' y='" . $f($y($v) + 3) . "' text-anchor='end' fill='#64748b'>" . $num($v) . '</text>';
        }
        $passo = (int) ceil($n / 12);
        foreach ($rotulos as $i => $r) {
            if ($i % $passo === 0 || $i === $n - 1) {
                $svg .= "<text x='" . $f($x($i)) . "' y='" . ($h - $baixo + 14) . "' text-anchor='middle' fill='#64748b'>" . $e($r) . '</text>';
            }
        }
        if ($referencia !== null) {
            $yy = $f($y($referencia));
            $svg .= "<line x1='{$esq}' y1='{$yy}' x2='" . ($w - $dir) . "' y2='{$yy}' stroke='#94a3b8' stroke-width='1.5' stroke-dasharray='6,4'/>";
        }
        foreach (array_reverse($series, true) as $ns => $s) {
            $pts = collect($s['valores'])->map(fn ($v, $i) => $v === null ? null : [$x($i), $y($v), $v])->filter()->values();
            if ($pts->count() > 1) {
                $svg .= "<polyline fill='none' stroke='{$s['cor']}' stroke-width='2.4' points='" . $pts->map(fn ($p) => $f($p[0]) . ',' . $f($p[1]))->implode(' ') . "'/>";
            }
            foreach ($pts as $k => $p) {
                $ancora = $k === 0 ? 'start' : ($k === $pts->count() - 1 ? 'end' : 'middle');
                $svg .= "<circle cx='" . $f($p[0]) . "' cy='" . $f($p[1]) . "' r='3' fill='{$s['cor']}'/>";
                if ($ns === 0 && $pts->count() <= 8) {
                    $svg .= "<text x='" . $f($p[0]) . "' y='" . $f($p[1] - 7) . "' text-anchor='{$ancora}' fill='{$s['cor']}' font-size='9'>" . $num($p[2]) . '</text>';
                }
            }
        }

        // Legenda por baixo
        $lx = $esq;
        $ly = $h - 8;
        foreach ([...array_map(fn ($s) => [$s['nome'], $s['cor'], false], $series), ...($referencia !== null ? [[$refNome, '#94a3b8', true]] : [])] as [$nome, $cor, $tracejada]) {
            $svg .= "<line x1='{$lx}' y1='" . ($ly - 3) . "' x2='" . ($lx + 16) . "' y2='" . ($ly - 3) . "' stroke='{$cor}' stroke-width='2'" . ($tracejada ? " stroke-dasharray='4,3'" : '') . '/>'
                . "<text x='" . ($lx + 21) . "' y='{$ly}' fill='#334155'>" . $e($nome) . '</text>';
            $lx += 32 + (int) (mb_strlen($nome) * 5.4);
        }
        $svg .= "<text x='" . ($w - $dir) . "' y='{$ly}' text-anchor='end' fill='#94a3b8'>" . $e($unidade) . '</text></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
