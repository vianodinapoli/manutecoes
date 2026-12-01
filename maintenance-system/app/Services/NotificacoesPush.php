<?php

namespace App\Services;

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
    private const PERMISSAO = 'acesso combustivel';

    public function configurado(): bool
    {
        return config('webpush.public_key') && config('webpush.private_key');
    }

    /** Pedido novo → todos os que têm acesso ao combustível. */
    public function novoPedido(FuelRequest $p): void
    {
        $litros = rtrim(rtrim(number_format($p->quantidade, 2, ',', '.'), '0'), ',');

        $this->enviar(fn () => $this->aparelhosDoCombustivel(), [
            'titulo' => "Novo pedido: {$p->matricula}",
            'corpo'  => "{$litros} L · {$p->local} · {$p->operador}",
            'url'    => '/combustivel?pedidos=1',
            'tag'    => "pedido-{$p->id}",
        ]);
    }

    /** Teste para os aparelhos de um utilizador. Devolve quantos receberam. */
    public function teste(User $user): int
    {
        return $this->enviar(fn () => PushSubscription::where('user_id', $user->id)->get(), [
            'titulo' => 'Notificações activas',
            'corpo'  => 'É assim que vai receber os novos pedidos de combustível.',
            'url'    => '/combustivel',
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
    private function aparelhosDoCombustivel(): Collection
    {
        return PushSubscription::with('user')->get()
            ->filter(fn ($s) => $s->user?->can(self::PERMISSAO))->values();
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
