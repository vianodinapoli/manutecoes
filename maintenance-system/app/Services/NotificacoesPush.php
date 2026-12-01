<?php

namespace App\Services;

use App\Models\Discharge;
use App\Models\FuelRequest;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Notificações nos telemóveis (Web Push). Uma falha aqui nunca estraga o pedido. */
class NotificacoesPush
{
    private const COMBUSTIVEL = 'acesso combustivel';
    private const DESCARGAS   = 'acesso discharges';

    public function configurado(): bool
    {
        return config('webpush.public_key') && config('webpush.private_key');
    }

    /** Pedido novo → quem o pode aprovar. */
    public function novoPedido(FuelRequest $p): void
    {
        $this->pedido($p, 'aprovar-combustivel', "Por aprovar: {$p->matricula}", '/pedidos/lista?estado=pendente');
    }

    /** Pedido aprovado → a bomba. */
    public function pedidoAprovado(FuelRequest $p): void
    {
        $this->pedido($p, self::COMBUSTIVEL, "Pedido aprovado: {$p->matricula}", '/combustivel?pedidos=1');
    }

    private function pedido(FuelRequest $p, string $quem, string $titulo, string $url): void
    {
        $litros = rtrim(rtrim(number_format($p->quantidade, 2, ',', '.'), '0'), ',');

        $this->enviar(fn () => $this->aparelhosCom($quem), [
            'titulo' => $titulo,
            'corpo'  => "{$litros} L · {$p->local} · {$p->operador}",
            'url'    => $url,
            'tag'    => "pedido-{$p->id}",
        ]);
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

    private function enviar(callable $procurar, array $mensagem): int
    {
        if (! $this->configurado()) {
            return 0;
        }

        $ok = 0;
        try {
            // Procurar também fica protegido: uma falha aqui nunca pode chegar a quem pediu
            $aparelhos = $procurar();
            if ($aparelhos->isEmpty()) {
                return 0;
            }

            $push = $this->cliente();
            $json = json_encode($mensagem, JSON_UNESCAPED_UNICODE);

            foreach ($aparelhos as $a) {
                $push->queueNotification(Subscription::create([
                    'endpoint'        => $a->endpoint,
                    'contentEncoding' => 'aes128gcm',
                    'keys'            => ['p256dh' => $a->p256dh, 'auth' => $a->auth],
                ]), $json, ['TTL' => 3600, 'urgency' => 'high']);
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
