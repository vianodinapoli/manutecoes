<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Ícones (Bootstrap Icons) como imagem SVG embutida, para PDFs e páginas de impressão
 * onde a fonte de ícones não carrega. Nas páginas normais usa-se <i class="bi bi-...">.
 */
class Icone
{
    private const CAMINHOS = [
        'check'    => 'M12.736 3.97a.733.733 0 0 1 1.047 0c.286.289.29.756.01 1.05L7.88 12.01a.733.733 0 0 1-1.065.02L3.217 8.384a.757.757 0 0 1 0-1.06.733.733 0 0 1 1.047 0l3.052 3.093 5.4-6.425z',
        'x'        => 'M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z',
        'aviso'    => 'M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2',
        'check-circle' => 'M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z',
        'pin'      => 'M8 16s6-5.686 6-10A6 6 0 0 0 2 6c0 4.314 6 10 6 10m0-7a3 3 0 1 1 0-6 3 3 0 0 1 0 6',
    ];

    /** Visto «a lápis» (traço desenhado), para os camiões conferidos. */
    public static function visto(int $px = 12, string $cor = '#334155'): HtmlString
    {
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 24 24"><path d="M3.5 13.5c1.6 1.2 3 2.8 4.3 4.6 3-5.6 6.9-10 12.7-13.6" fill="none" stroke="%2$s" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            $px, $cor
        );

        return new HtmlString(sprintf(
            '<img src="data:image/svg+xml;base64,%s" width="%d" height="%d" alt="Conferido" title="Conferido" style="vertical-align:-2px">',
            base64_encode($svg), $px, $px
        ));
    }

    public static function img(string $nome, string $cor = '#0f172a', int $px = 10): HtmlString
    {
        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 16 16"><path fill="%2$s" d="%3$s"/></svg>',
            $px, $cor, self::CAMINHOS[$nome] ?? self::CAMINHOS['check']
        );

        return new HtmlString(sprintf(
            '<img src="data:image/svg+xml;base64,%s" width="%d" height="%d" alt="" style="vertical-align:-1px">',
            base64_encode($svg), $px, $px
        ));
    }
}
