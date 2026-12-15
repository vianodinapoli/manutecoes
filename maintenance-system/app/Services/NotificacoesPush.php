<?php

namespace App\Services;

use App\Models\Discharge;
use App\Models\DischargeOperation;
use App\Models\FuelLog;
use App\Models\FuelRequest;
use App\Models\MaterialPurchase;
use App\Models\MaterialPurchaseEvento;
use App\Services\PedidosInternos;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Paginas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Notificações nos telemóveis (Web Push). Uma falha aqui nunca estraga o pedido. */
class NotificacoesPush
{
    private const DESCARGAS   = 'acesso discharges';

    /** Avisos que um gestor pode escolher receber sempre, mesmo sem ser escolhido nem ter a página. */
    public const TIPOS = [
        'abastecimentos'      => 'Abastecimentos registados',
        'pedidos_combustivel' => 'Pedidos de combustível (novo, aprovado, recusado, abastecido)',
        'descargas'           => 'Descargas de navio (início e fim da operação, saída do porto, atrasos, concluídas, conferir turno)',
        'pedidos_internos'    => 'Pedidos internos (novos, compras, mensagens)',
        'presencas'           => 'Presenças (atrasos e testes de bafómetro positivos)',
    ];

    public function configurado(): bool
    {
        return config('webpush.public_key') && config('webpush.private_key');
    }

    /* ── Pedidos de combustível → todos os que têm alguma página do módulo, menos quem fez a acção ── */

    public function novoPedido(FuelRequest $p, ?int $quemFez = null): void
    {
        $this->pedido($p, "Por aprovar: {$p->matricula}", "por {$p->pedido_por_nome}", $quemFez);
    }

    public function pedidoAprovado(FuelRequest $p, ?int $quemFez = null): void
    {
        $this->pedido($p, "Pedido aprovado: {$p->matricula}", "por {$p->aprovado_por_nome}", $quemFez);
    }

    public function pedidoRecusado(FuelRequest $p, ?int $quemFez = null): void
    {
        $this->pedido($p, "Pedido recusado: {$p->matricula}", "por {$p->tratado_por_nome}: {$p->motivo}", $quemFez);
    }

    public function pedidoAtendido(FuelRequest $p, ?int $quemFez = null): void
    {
        $dados = $p->fuelLog ? 'deram-se ' . $this->litros((float) $p->fuelLog->quantity) : null;
        $this->pedido($p, "Abastecido: {$p->matricula}", $dados, $quemFez);
    }

    private function pedido(FuelRequest $p, string $titulo, ?string $fim, ?int $quemFez): void
    {
        $mensagem = [
            'titulo' => $titulo,
            'corpo'  => mb_substr(implode(' · ', array_filter([$this->litros($p->quantidade), $p->local, $p->operador, $fim])), 0, 250),
            'tag'    => "pedido-{$p->id}",   // o aviso novo do mesmo pedido substitui o anterior
        ];

        $this->enviar(
            fn () => PushSubscription::with('user')->get()
                ->filter(fn ($s) => $s->user && $s->user->id !== $quemFez && Paginas::temCombustivel($s->user))->values(),
            fn ($aparelho) => $mensagem + ['url' => $this->urlDoPedido($p, $aparelho->user)],
            'pedidos_combustivel', $quemFez,
        );
    }

    /** Abastecimento registado → as pessoas que quem o registou escolheu avisar. */
    public function abastecimento(FuelLog $log, array $ids, ?int $quemFez = null): void
    {
        $leitura = match (true) {
            $log->km !== null        => number_format((float) $log->km, 0, ',', '.') . ' km',
            $log->horimetro !== null => rtrim(rtrim(number_format((float) $log->horimetro, 1, ',', '.'), '0'), ',') . ' h',
            default                  => null,
        };
        $tanque = \App\Models\Tank::withTrashed()->find($log->tank_id)?->nome;
        $sem = fn (?string $v) => in_array(trim((string) $v), [...FuelLog::SEM_MOTORISTA, 'Não informado'], true) ? null : $v;

        $this->enviar(
            fn () => PushSubscription::with('user')->whereIn('user_id', $ids)->get(),
            fn ($aparelho) => [
                'titulo' => "Abastecimento: {$log->plate} · " . $this->litros((float) $log->quantity),
                'corpo'  => mb_substr(implode(' · ', array_filter([
                    $sem($log->company), $sem($log->driver), $leitura, $tanque ? "tanque {$tanque}" : null,
                    $log->destino, $log->notes, "por {$log->operator}",
                ])), 0, 250),
                'url'    => $aparelho->user?->can('acesso combustivel') ? '/combustivel' : '/',
                'tag'    => "abastecimento-{$log->id}",
            ],
            'abastecimentos', $quemFez,
        );
    }

    /** Uma página do tablet que esta pessoa pode abrir. */
    private function urlDoPedido(FuelRequest $p, User $u): string
    {
        $lista = $u->can('combustivel lista') || $u->can('combustivel pedir') || Paginas::podeAprovar($u);

        return match (true) {
            $p->estado === 'aprovado' && $u->can('acesso combustivel') => '/combustivel?pedidos=1',
            $lista                                                     => "/pedidos/lista?estado={$p->estado}",
            $u->can('acesso combustivel')                              => '/combustivel',
            default                                                    => '/',
        };
    }

    private function litros(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',') . ' L';
    }

    /** Cada passo de um pedido interno → quem pediu, super-admins, quem participa e os escolhidos. Nunca quem o fez. */
    public function pedidoInterno(MaterialPurchase $c, int $eventoId): void
    {
        $e = MaterialPurchaseEvento::find($eventoId);
        if (! $e) {
            return;
        }
        $de = $e->quem ?: 'Alguém';
        $sinal = fn (?string $para) => match ($para) { 'Comprado' => '', 'Não vai ser comprado' => '', default => '' };
        [$titulo, $corpo] = match ($e->tipo) {
            'criado'   => ["Novo pedido interno nº {$c->id}", "{$de} · " . $c->items()->pluck('item_name')->take(3)->implode(', ')],
            'estado'   => ["Pedido interno nº {$c->id}: {$e->dados['para']}", (isset($e->dados['artigo']) ? "Comprado: {$e->dados['artigo']} · " . $this->progresso($c) . ' · ' : '') . "por {$de}"],
            'item'     => ["Pedido interno nº {$c->id}: " . $sinal($e->dados['para'] ?? null) . ($e->dados['para'] ?? ''),
                "{$e->dados['artigo']} · " . $this->progresso($c) . " · {$de}"],
            'mensagem' => ["Mensagem · pedido interno nº {$c->id}", "{$de}: " . mb_substr((string) $e->texto, 0, 180)],
            'justificacao' => ["Pedido interno nº {$c->id} ainda pendente", "{$de}: " . mb_substr((string) $e->texto, 0, 180)],
            default    => ["Pedido interno nº {$c->id}", "Editado por {$de}"],
        };

        $this->enviar(fn () => PushSubscription::whereIn('user_id', PedidosInternos::destinatarios($c, $e->user_id))->get(), [
            // Etiqueta própria por passo: cada compra / não compra fica no telemóvel, em vez de substituir a anterior
            'titulo' => $titulo, 'corpo' => $corpo, 'url' => "/pedidos-internos/{$c->id}", 'tag' => "interno-{$c->id}-{$e->id}",
        ], 'pedidos_internos', $e->user_id);
    }

    /** "2 de 5 comprados" (e quantos não vão ser comprados). */
    private function progresso(MaterialPurchase $c): string
    {
        $estados = $c->items()->pluck('item_status');
        $txt = $estados->filter(fn ($s) => $s === 'purchased')->count() . ' de ' . $estados->count() . ' comprados';
        $nao = $estados->filter(fn ($s) => $s === 'rejected')->count();

        return $nao ? "{$txt}, {$nao} não" : $txt;
    }

    /** Um aviso igual para vários aparelhos (ex.: o lembrete diário). */
    public function lembrete(callable $aparelhos, string $titulo, string $corpo, string $url, string $tag): int
    {
        return $this->enviar($aparelhos, ['titulo' => $titulo, 'corpo' => $corpo, 'url' => $url, 'tag' => $tag]);
    }

    /** Camião saiu do porto → todos os que têm acesso às descargas. */
    public function saiuDoPorto(Discharge $d): void
    {
        $sacos = (int) $d->total_sacos;

        $this->descarga($d, "Saiu do porto: {$d->matricula}", [
            $d->motorista, $d->transportadora, $sacos > 0 ? "{$sacos} sacos" : null, $d->operation?->navio,
        ]);
    }

    /** Passou o limite de tempo até à balança. */
    public function atraso(Discharge $d, int $minutos, string $nivel): void
    {
        $this->descarga($d, ($nivel === 'danger' ? 'Atrasado: ' : 'A atrasar-se: ') . "{$d->matricula} ({$minutos} min)", [
            $d->motorista, $d->transportadora, $d->operation?->navio,
        ]);
    }

    /**
     * Primeiro peso feito = o camião chegou à balança (a chegada é marcada por esse peso).
     * Lançado na Central não tem saída do porto, por isso não leva o tempo de viagem.
     */
    public function aPesar(Discharge $d): void
    {
        $kg = fn ($v) => number_format((float) $v, 0, ',', '.') . ' kg';
        $viagem = $d->saiu_porto_em && $d->chegou_balanca_em
            ? 'Viagem ' . (int) $d->saiu_porto_em->diffInMinutes($d->chegou_balanca_em) . ' min'
            : null;

        $this->descarga($d, "Chegou à balança: {$d->matricula}", [
            $d->peso_bruto !== null ? 'Cheio ' . $kg($d->peso_bruto) . ' · falta o vazio'
                : ($d->tara !== null ? 'Vazio ' . $kg($d->tara) . ' · falta o cheio' : null),
            $viagem, $d->motorista, $d->transportadora, $d->operation?->navio,
        ]);
    }

    /** Último peso feito: a descarga ficou confirmada. */
    public function descargaConcluida(Discharge $d): void
    {
        $this->descarga($d, "Descarga concluída: {$d->matricula}", [
            $d->peso_liquido !== null ? 'Líquido ' . number_format((float) $d->peso_liquido, 0, ',', '.') . ' kg' : null,
            "Guia {$d->numero_guia}",
            $d->hasDivergence() ? 'COM DIVERGÊNCIA' : null,
            $d->operation?->navio,
        ]);
    }

    private function descarga(Discharge $d, string $titulo, array $corpo): void
    {
        $this->enviar(fn () => $this->aparelhosCom(self::DESCARGAS), [
            'titulo' => $titulo,
            'corpo'  => implode(' · ', array_filter($corpo)),
            'url'    => "/operacoes/{$d->operation_id}/camioes/{$d->id}",
            'tag'    => "camiao-{$d->id}",   // o aviso novo do mesmo camião substitui o anterior
        ], 'descargas');
    }

    /**
     * A operação foi planeada, iniciada, terminada ou reactivada → todos os aparelhos com notificações activas.
     * Quem não tem acesso às descargas abre o início da app (não a operação).
     */
    public function operacao(DischargeOperation $op, string $titulo, array $corpo): int
    {
        $url = $op->status === 'archived' ? '/operacoes' : "/operacoes/{$op->id}";

        return $this->enviar(
            fn () => PushSubscription::with('user')->get()->filter(fn ($a) => $a->user)->values(),
            fn ($a) => [
                'titulo' => $titulo,
                'corpo'  => mb_substr(implode(' · ', array_filter($corpo)), 0, 250),
                'url'    => $a->user->can(self::DESCARGAS) ? $url : '/',
                'tag'    => "operacao-{$op->id}",
            ],
        );
    }

    /** 07:00 e 19:00: pedir para conferir o turno de uma operação em curso. */
    public function conferirTurno(DischargeOperation $op, string $titulo, string $corpo): int
    {
        return $this->enviar(fn () => $this->aparelhosCom(self::DESCARGAS), [
            'titulo' => $titulo,
            'corpo'  => $corpo,
            'url'    => "/operacoes/{$op->id}",
            'tag'    => "turno-{$op->id}",
        ], 'descargas');
    }

    /** Presenças: atraso ou bafómetro positivo → quem tem a página Presenças (e os super-admins). */
    public function presenca(string $titulo, array $corpo, string $tag, string $url = '/presencas'): int
    {
        return $this->enviar(fn () => $this->aparelhosCom('acesso presencas'), [
            'titulo' => $titulo,
            'corpo'  => mb_substr(implode(' · ', array_filter($corpo)), 0, 250),
            'url'    => $url,
            'tag'    => $tag,
        ], 'presencas');
    }

    /** Visitante chegou → só a pessoa com quem vai falar. Devolve em quantos aparelhos chegou. */
    public function visitaChegou(\App\Models\PresencaVisita $v): int
    {
        $hora = $v->entrada_em->copy()->setTimezone(Presencas::TZ)->format('H:i');

        return $this->enviar(fn () => PushSubscription::with('user')->where('user_id', $v->visitado_id)->get(), [
            'titulo' => "{$v->nome} já está no recinto",
            'corpo'  => mb_substr(implode(' · ', array_filter([
                "Motivo: {$v->motivo}",
                "entrou às {$hora}",
                $v->matricula ? "viatura {$v->matricula}" : null,
            ])), 0, 250),
            'url'    => '/',
            'tag'    => "visita-{$v->id}",
        ]);
    }

    /** Teste para os aparelhos de um utilizador. Devolve quantos receberam. */
    public function teste(User $user): int
    {
        return $this->enviar(fn () => PushSubscription::where('user_id', $user->id)->get(), [
            'titulo' => 'Notificações activas',
            'corpo'  => 'É assim que vai receber os avisos.',
            'url'    => '/',
            'tag'    => 'teste',
        ]);
    }

    /** O endereço tem de ser de um serviço oficial de notificações. */
    public static function enderecoValido(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        if (($u['scheme'] ?? '') !== 'https' || isset($u['user']) || (isset($u['port']) && $u['port'] !== 443)) {
            return false;
        }

        $host = strtolower($u['host'] ?? '');
        foreach (config('webpush.servicos') as $s) {
            if ($host === $s || (str_starts_with($s, '*') && str_ends_with($host, substr($s, 1)))) {
                return true;
            }
        }

        return false;
    }

    /** A permissão vê-se no momento de enviar: quem a perdeu deixa logo de receber. */
    private function aparelhosCom(string $permissao): Collection
    {
        return PushSubscription::with('user')->get()
            ->filter(fn ($s) => $s->user?->can($permissao))->values();
    }

    /**
     * $mensagem: a mesma para todos, ou uma função que a faz para cada aparelho.
     * $tipo: junta os gestores que escolheram receber sempre este aviso (nunca $excepto, quem o fez).
     */
    private function enviar(callable $procurar, array|callable $mensagem, ?string $tipo = null, ?int $excepto = null): int
    {
        if (! $this->configurado()) {
            return 0;
        }

        $ok = 0;
        try {
            // Procurar também fica protegido: uma falha aqui nunca pode chegar a quem pediu
            $aparelhos = $procurar();
            if ($tipo) {
                $aparelhos = $aparelhos->concat(
                    PushSubscription::with('user')->whereNotIn('id', $aparelhos->pluck('id')->all())->get()
                        ->filter(fn ($a) => $a->user && $a->user->id !== $excepto && $a->user->recebeSempre($tipo))
                )->values();
            }
            if ($aparelhos->isEmpty()) {
                return 0;
            }

            $push = $this->cliente();
            $contas = []; // um cálculo por pessoa, mesmo com vários aparelhos

            foreach ($aparelhos as $a) {
                // "badge": o número que o ícone da app passa a mostrar (como no WhatsApp)
                $contas[$a->user_id] ??= app(Novidades::class)->contar($a->user)['total'];
                $dados = (is_callable($mensagem) ? $mensagem($a) : $mensagem) + ['badge' => $contas[$a->user_id]];

                $push->queueNotification(Subscription::create([
                    'endpoint'        => $a->endpoint,
                    'contentEncoding' => 'aes128gcm',
                    'keys'            => ['p256dh' => $a->p256dh, 'auth' => $a->auth],
                ]), json_encode($dados, JSON_UNESCAPED_UNICODE), ['TTL' => 3600, 'urgency' => 'high']);
            }

            foreach ($push->flush() as $r) {
                if ($r->isSuccess()) {
                    $ok++;
                } elseif ($r->isSubscriptionExpired()) {
                    // App desinstalada ou notificações desligadas no telemóvel
                    PushSubscription::where('endpoint_hash', hash('sha256', $r->getEndpoint()))->delete();
                } else {
                    Log::warning('Notificação não enviada: ' . $r->getResponse()?->getStatusCode() . ' ' . mb_substr($r->getReason(), 0, 200));
                }
            }
        } catch (Throwable $e) {
            Log::error('Notificações: ' . $e->getMessage());
        }

        return $ok;
    }

    protected function cliente(): WebPush
    {
        return new WebPush(['VAPID' => [
            'subject'    => config('webpush.subject'),
            'publicKey'  => config('webpush.public_key'),
            'privateKey' => config('webpush.private_key'),
        ]], [], (int) config('webpush.timeout'), ['connect_timeout' => 3, 'allow_redirects' => false]);
    }
}
