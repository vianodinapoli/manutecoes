<?php

namespace App\Support;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR dos cartões de acesso (pessoas "FEMP:<token>" e visitantes "FEMV:<token>").
 *
 * Cada cartão tem o seu próprio gerador: o QRCode da biblioteca junta o texto de cada
 * render() ao anterior, e reutilizá-lo num ciclo punha os códigos de todos os cartões
 * anteriores dentro do mesmo QR.
 */
class CartaoQr
{
    /** Imagem PNG em data URI, pronta para o PDF. */
    public static function png(string $texto): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QRCode::OUTPUT_IMAGE_PNG,
            'scale'      => 6,
            'margin'     => 1,
            'eccLevel'   => QRCode::ECC_M,
        ])))->render($texto);
    }

    /**
     * O código do cartão dentro do texto lido: ['P'|'V', token] ou null.
     * Usa o último código encontrado: nos cartões impressos com o erro acima,
     * o código do próprio cartão é o último dentro do QR.
     */
    public static function ler(string $lido): ?array
    {
        if (preg_match_all('/FEM([PV]):([A-Za-z0-9]{32})/', $lido, $m, PREG_SET_ORDER)) {
            $ultimo = end($m);

            return [$ultimo[1], $ultimo[2]];
        }
        if (preg_match('/^\s*([A-Za-z0-9]{32})\s*$/', $lido, $m)) {
            return ['P', $m[1]];
        }

        return null;
    }
}
