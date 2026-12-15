<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FuelEquipamento;
use App\Models\PresencaBafometro;
use App\Models\PresencaPessoa;
use App\Models\PresencaRegisto;
use App\Models\PresencaVisita;
use App\Models\PresencaVisitanteCartao;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\NotificacoesPush;
use App\Services\Presencas;
use App\Services\Visitantes;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Tablet: ler cartões, escolher a viatura do dia e registar testes de bafómetro. */
class PresencaApiController extends Controller
{
    public function __construct(private Presencas $presencas, private Visitantes $visitantes) {}

    /** O QR tem "FEMP:<token>" (pessoa) ou "FEMV:<token>" (cartão de visitante). Aceita também só o token. */
    public function scan(Request $request): JsonResponse
    {
        $request->validate(['codigo' => 'required|string|max:4000', 'em' => 'nullable|date'], [
            'codigo.required' => 'Não foi lido nenhum código.',
            'codigo.max'      => 'Este código QR não é um cartão FEM.',
        ]);

        $codigo = trim($request->string('codigo'));

        // A câmara às vezes devolve o código com texto a mais: fica só "FEMP:/FEMV:" + o token
        if (preg_match('/FEM([PV]):([A-Za-z0-9]{32})/', $codigo, $m)) {
            [$tipo, $token] = [$m[1], $m[2]];
        } elseif (preg_match('/^(?:FEMP:)?([A-Za-z0-9]{32})$/', $codigo, $m)) {
            [$tipo, $token] = ['P', $m[1]];
        } else {
            Log::warning('Presenças: código lido não é um cartão FEM', ['tamanho' => mb_strlen($codigo), 'inicio' => mb_substr($codigo, 0, 80)]);

            return response()->json(['message' => 'Este código QR não é um cartão de acesso FEM.'], 422);
        }

        if ($tipo === 'V') {
            return $this->lerVisitante($token, $request);
        }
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

    /** Cartão de visitante: livre → o tablet pede os dados; em uso → mostra a visita (a saída é com o botão). */
    private function lerVisitante(string $token, Request $request): JsonResponse
    {
        $c = PresencaVisitanteCartao::where('token', $token)->first();
        if (! $c) {
            return response()->json(['message' => 'Cartão de visitante desconhecido. Não pertence à sequência criada na central.'], 404);
        }

        $res = $this->visitantes->ler($c);

        return response()->json($this->visitantes->resposta($c, $res['accao'], $res['visita']));
    }

    /** Botão «Dar saída» no tablet: regista a saída e o cartão volta a ficar livre. */
    public function saidaVisitante(Request $request, PresencaVisita $visita): JsonResponse
    {
        $this->visitantes->fecharVisita($visita, $request->user()->id);
        $visita->loadMissing('cartao');

        return response()->json($this->visitantes->resposta(
            $visita->cartao ?? new PresencaVisitanteCartao(['codigo' => $visita->cartao_codigo, 'token' => '']),
            'saida',
            $visita->fresh(),
        ));
    }

    /** Atribuir um cartão de visitante livre, a quem chegou agora. Avisa logo a pessoa visitada. */
    public function atribuirVisitante(Request $request): JsonResponse
    {
        $d = $request->validate([
            'cartao'       => 'required|string|max:200',
            'nome'         => 'required|string|max:150',
            'motivo'       => 'required|string|max:255',
            'visitado_id'  => 'nullable|integer|exists:users,id',
            'matricula'    => 'nullable|string|max:20',
            'foto_viatura' => 'nullable|string|max:9000000',
        ], [
            'nome.required'   => 'Escreva o nome do visitante.',
            'motivo.required' => 'Escreva o motivo da visita.',
        ]);

        $token = preg_replace('/^' . preg_quote(PresencaVisitanteCartao::PREFIXO_QR, '/') . '/', '', trim($d['cartao']));
        $c = PresencaVisitanteCartao::where('token', $token)->first();
        if (! $c) {
            return response()->json(['message' => 'Cartão de visitante desconhecido.'], 404);
        }

        $v = $this->visitantes->atribuir($c, $d, $request->user()->id);

        return response()->json($this->visitantes->resposta($c, 'atribuido', $v), 201);
    }

    /** Pessoas a quem se pode dizer que chegou uma visita (utilizadores do sistema). */
    public function pessoasParaVisita(): JsonResponse
    {
        $comAvisos = PushSubscription::distinct()->pluck('user_id')->flip();

        return response()->json(User::orderBy('name')->get(['id', 'name', 'departamento', 'funcao'])->map(fn ($u) => [
            'id'           => $u->id,
            'nome'         => $u->name,
            'detalhe'      => collect([$u->funcao, $u->departamento])->filter()->implode(' · ') ?: null,
            'notificacoes' => $comAvisos->has($u->id),
        ])->values());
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
                "Bafómetro POSITIVO: {$p->nome}",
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
            'visitantes'=> PresencaVisita::whereNull('saida_em')->count(),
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
