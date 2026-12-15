<?php

namespace App\Services;

use App\Models\PresencaVisita;
use App\Models\PresencaVisitanteCartao;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Regras dos cartões de visitante. Ler um cartão livre pede os dados da visita;
 * ler um cartão em uso regista a saída e o cartão volta a ficar livre.
 */
class Visitantes
{
    /** Uma foto da viatura não passa disto (depois de descodificada). */
    public const FOTO_MAX_BYTES = 6 * 1024 * 1024;

    /** Cria mais $n cartões, a seguir ao último número da sequência. */
    public function gerarCartoes(int $n): Collection
    {
        return DB::transaction(function () use ($n) {
            $ultimo = (int) PresencaVisitanteCartao::lockForUpdate()->max('numero');

            return collect(range($ultimo + 1, $ultimo + $n))->map(fn ($num) => PresencaVisitanteCartao::create([
                'numero' => $num,
                'codigo' => PresencaVisitanteCartao::codigoPara($num),
                'token'  => PresencaVisitanteCartao::novoToken(),
            ]));
        });
    }

    /**
     * Leitura no tablet. Devolve ['accao' => livre|saida|repetida, 'visita' => ?PresencaVisita].
     * "repetida": o cartão foi atribuído há instantes (a câmara leu-o outra vez), não conta como saída.
     */
    public function ler(PresencaVisitanteCartao $c, ?int $userId): array
    {
        return DB::transaction(function () use ($c, $userId) {
            $v = PresencaVisita::where('cartao_id', $c->id)->whereNull('saida_em')->lockForUpdate()->latest('entrada_em')->first();

            if (! $v) {
                return ['accao' => 'livre', 'visita' => null];
            }
            if ($v->entrada_em->gt(now()->subSeconds(Presencas::REPETIDA_SEG))) {
                return ['accao' => 'repetida', 'visita' => $v];
            }

            $this->fecharVisita($v, $userId);

            return ['accao' => 'saida', 'visita' => $v];
        });
    }

    /** Atribui um cartão livre a um visitante. Recusa se o cartão já estiver com alguém. */
    public function atribuir(PresencaVisitanteCartao $c, array $d, ?int $userId): PresencaVisita
    {
        $foto = isset($d['foto_viatura']) && $d['foto_viatura'] !== '' ? $this->descodificarFoto($d['foto_viatura']) : null;

        $v = DB::transaction(function () use ($c, $d, $userId) {
            $ocupado = PresencaVisita::where('cartao_id', $c->id)->whereNull('saida_em')->lockForUpdate()->exists();
            if ($ocupado) {
                throw ValidationException::withMessages(['cartao' => "O cartão {$c->codigo} já está com outro visitante. Leia-o primeiro para registar a saída."]);
            }

            return PresencaVisita::create([
                'cartao_id'     => $c->id,
                'cartao_codigo' => $c->codigo,
                'nome'          => trim($d['nome']),
                'motivo'        => trim($d['motivo']),
                'visitado_id'   => $d['visitado_id'] ?? null,
                'matricula'     => isset($d['matricula']) && trim($d['matricula']) !== '' ? mb_strtoupper(preg_replace('/\s+/', ' ', trim($d['matricula']))) : null,
                'entrada_em'    => now(),
                'entrada_por'   => $userId,
                'avisos_enviados' => 0,
            ]);
        });

        if ($foto) {
            $path = "presencas/visitas/{$v->id}." . $foto['ext'];
            Storage::disk('local')->put($path, $foto['bytes']);
            $v->update(['foto_viatura_path' => $path]);
        }

        if ($v->visitado_id) {
            $v->update(['avisos_enviados' => app(NotificacoesPush::class)->visitaChegou($v)]);
        }

        return $v;
    }

    /** Saída feita na central (o visitante foi embora sem devolver o cartão no tablet). */
    public function fecharVisita(PresencaVisita $v, ?int $userId): void
    {
        if (! $v->saida_em) {
            $v->update(['saida_em' => now(), 'saida_por' => $userId]);
        }
    }

    /** Dados para o tablet depois de ler ou atribuir. */
    public function resposta(PresencaVisitanteCartao $c, string $accao, ?PresencaVisita $v): array
    {
        $v?->loadMissing('visitado');

        return [
            'tipo'   => 'visitante',
            'accao'  => $accao,
            'cartao' => ['codigo' => $c->codigo, 'token' => $c->token],
            'visita' => $v ? [
                'id'              => $v->id,
                'nome'            => $v->nome,
                'motivo'          => $v->motivo,
                'visitado'        => $v->visitado?->name,
                'matricula'       => $v->matricula,
                'entrada'         => $v->entrada_em->copy()->setTimezone(Presencas::TZ)->format('H:i'),
                'saida'           => $v->saida_em?->copy()->setTimezone(Presencas::TZ)->format('H:i'),
                'duracao'         => $v->duracao(),
                'avisos_enviados' => $v->avisos_enviados,
            ] : null,
        ];
    }

    /** "data:image/jpeg;base64,..." → bytes, só se for mesmo uma imagem. */
    private function descodificarFoto(string $dataUri): array
    {
        $erro = fn () => ValidationException::withMessages(['foto_viatura' => 'A foto da viatura não é uma imagem válida. Tire outra.']);

        if (! preg_match('#^data:image/(jpeg|png|webp);base64,#', $dataUri, $m)) {
            throw $erro();
        }
        $bytes = base64_decode(substr($dataUri, strlen($m[0])), true);
        if ($bytes === false || $bytes === '') {
            throw $erro();
        }
        if (strlen($bytes) > self::FOTO_MAX_BYTES) {
            throw ValidationException::withMessages(['foto_viatura' => 'A foto da viatura é demasiado grande.']);
        }
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw $erro();
        }

        return ['bytes' => $bytes, 'ext' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime']]];
    }
}
