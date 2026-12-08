<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FuelEquipamento;
use App\Models\PresencaBafometro;
use App\Models\PresencaPessoa;
use App\Models\PresencaRegisto;
use App\Services\NotificacoesPush;
use App\Services\Presencas;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tablet: ler cartões, escolher a viatura do dia e registar testes de bafómetro. */
class PresencaApiController extends Controller
{
    public function __construct(private Presencas $presencas) {}

    /** O QR tem "FEMP:<token>". Aceita também só o token. */
    public function scan(Request $request): JsonResponse
    {
        $request->validate(['codigo' => 'required|string|max:200', 'em' => 'nullable|date']);

        $token = preg_replace('/^FEMP:/', '', trim($request->string('codigo')));
        $p = PresencaPessoa::with('empresa', 'viatura')->where('cartao_token', $token)->first();

        if (! $p) {
            return response()->json(['message' => 'Cartão desconhecido. Não é um cartão de acesso FEM ou foi substituído por um novo.'], 404);
        }
        if (! $p->activo) {
            return response()->json(['message' => "O cartão de {$p->nome} está desactivado. Fale com a central."], 423);
        }

        // Leitura feita sem rede: vale a hora em que foi lida (até 3 dias, nunca no futuro)
        $em = $request->filled('em') ? Carbon::parse($request->input('em')) : null;
        if ($em && ($em->gt(now()->addMinutes(2)) || $em->lt(now()->subDays(3)))) {
            $em = null;
        }

        $res = $this->presencas->lerCartao($p, $em, $request->user()->id);

        if ($res['accao'] === 'entrada' && $res['atrasado']) {
            $this->avisarAtraso($p, $res['registo']);
        }

        return response()->json($this->presencas->resposta($p, $res));
    }

    /** Veio com outra viatura neste dia. */
    public function viatura(Request $request, PresencaRegisto $registo): JsonResponse
    {
        $d = $request->validate(['viatura_id' => 'required|exists:fuel_equipamentos,id']);
        $p = $registo->pessoa;
        $registo->update([
            'viatura_id'    => $d['viatura_id'],
            'outra_viatura' => (int) $d['viatura_id'] !== (int) $p->viatura_id,
        ]);

        return response()->json(['ok' => true, 'matricula' => FuelEquipamento::find($d['viatura_id'])->matricula, 'outra_viatura' => $registo->outra_viatura]);
    }

    /** Teste de bafómetro (tablet ou central). Positivo avisa logo todos. */
    public function bafometro(Request $request): JsonResponse
    {
        $d = $request->validate([
            'pessoa_id'     => 'required|exists:presenca_pessoas,id',
            'valor'         => 'required|numeric|min:0|max:9.99',
            'observacoes'   => 'nullable|string|max:1000',
            'testemunhas'   => 'nullable|array|max:4',
            'testemunhas.*' => 'nullable|string|max:120',
        ], ['valor.required' => 'Escreva o valor que o bafómetro mostrou.']);

        $t = self::registarBafometro($d, $request->user()->id);

        return response()->json([
            'ok'       => true,
            'id'       => $t->id,
            'positivo' => $t->positivo,
            'auto_url' => $t->positivo ? route('presencas.bafometro.auto', $t) : null,
        ]);
    }

    public static function registarBafometro(array $d, ?int $userId): PresencaBafometro
    {
        $p = PresencaPessoa::with('empresa', 'viatura')->findOrFail($d['pessoa_id']);
        $hoje = now(Presencas::TZ)->toDateString();
        $registo = PresencaRegisto::where('pessoa_id', $p->id)->whereDate('data', $hoje)->first();

        $t = PresencaBafometro::create([
            'pessoa_id'   => $p->id,
            'registo_id'  => $registo?->id,
            'valor'       => round((float) $d['valor'], 2),
            'positivo'    => (float) $d['valor'] >= PresencaBafometro::LIMITE,
            'testemunhas' => collect($d['testemunhas'] ?? [])->map(fn ($n) => trim((string) $n))->filter()->values()->all(),
            'observacoes' => $d['observacoes'] ?? null,
            'feito_por'   => $userId,
            'em'          => now(),
        ]);

        if ($t->positivo) {
            $viatura = $registo?->viatura?->matricula ?? $p->viatura?->matricula;
            dispatch(fn () => app(NotificacoesPush::class)->presenca(
                "🚨 Bafómetro POSITIVO: {$p->nome}",
                [number_format($t->valor, 2, ',', '') . ' g/L', $p->empresa->nome, $viatura ? "viatura {$viatura}" : null, now(Presencas::TZ)->format('H:i')],
                "bafometro-{$t->id}",
            ))->afterResponse();
        }

        return $t;
    }

    /** Quem está presente hoje (para o ecrã do tablet). */
    public function hoje(): JsonResponse
    {
        $hoje = now(Presencas::TZ)->toDateString();
        $registos = PresencaRegisto::with('pessoa.empresa')->whereDate('data', $hoje)->latest('updated_at')->get();

        return response()->json([
            'presentes' => $registos->whereNull('saida_em')->count(),
            'sairam'    => $registos->whereNotNull('saida_em')->count(),
            'ultimos'   => $registos->take(12)->map(fn ($r) => [
                'nome'    => $r->pessoa->nome,
                'empresa' => $r->pessoa->empresa->nome,
                'entrada' => $r->entrada_em?->setTimezone(Presencas::TZ)->format('H:i'),
                'saida'   => $r->saida_em?->setTimezone(Presencas::TZ)->format('H:i'),
                'atrasado'=> $this->presencas->atrasado($r->pessoa, $r->atraso_min),
            ])->values(),
        ]);
    }

    /** Aviso de atraso a quem tem a página Presenças (enviado depois de responder ao tablet). */
    public function avisarAtraso(PresencaPessoa $p, PresencaRegisto $r): void
    {
        $min = $r->atraso_min;
        $tempo = $min >= 60 ? intdiv($min, 60) . ' h ' . ($min % 60) . ' min' : "{$min} min";
        $hora = $r->entrada_em->copy()->setTimezone(Presencas::TZ)->format('H:i');

        dispatch(fn () => app(NotificacoesPush::class)->presenca(
            "Atraso: {$p->nome} ({$tempo})",
            ["entrou às {$hora}", "hora {$p->horaEntrada()}", $p->empresa->nome, PresencaPessoa::TIPOS[$p->tipo] ?? null],
            "atraso-{$r->id}",
        ))->afterResponse();
    }
}
