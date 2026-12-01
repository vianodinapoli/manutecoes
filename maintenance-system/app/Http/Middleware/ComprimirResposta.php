<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comprime (gzip) o HTML e o JSON. As listas são muito repetitivas e ficam várias vezes mais
 * pequenas na rede. Não mexe em ficheiros, downloads nem no que o servidor já comprimiu.
 */
class ComprimirResposta
{
    private const MINIMO = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return $response;
        }

        $tipo = (string) $response->headers->get('Content-Type');
        if (! preg_match('#^(text/html|application/json)#i', $tipo)
            || $response->headers->has('Content-Encoding')
            || ini_get('zlib.output_compression')) {
            return $response;
        }

        $response->setVary('Accept-Encoding', false);

        $conteudo = $response->getContent();
        if (! in_array('gzip', $request->getEncodings(), true) || $conteudo === false || strlen($conteudo) < self::MINIMO) {
            return $response;
        }

        $response->setContent(gzencode($conteudo, 5));
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->remove('Content-Length');

        return $response;
    }
}
