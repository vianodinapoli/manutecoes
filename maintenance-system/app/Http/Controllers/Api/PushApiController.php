<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\NotificacoesPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Activar e desligar notificações num telemóvel (quem tem acesso ao combustível ou às descargas). */
class PushApiController extends Controller
{
    public function __construct(private NotificacoesPush $push) {}

    public function chave(): JsonResponse
    {
        return response()->json(['chave' => $this->push->configurado() ? config('webpush.public_key') : null]);
    }

    public function activar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'endpoint'    => ['required', 'string', 'max:1000', fn ($a, $v, $f) => NotificacoesPush::enderecoValido($v) ?: $f('Este navegador não é suportado.')],
            'keys.p256dh' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
            'keys.auth'   => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-=+\/]+$/'],
        ]);

        // O mesmo telemóvel com outra pessoa passa para essa pessoa
        PushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $d['endpoint'])], [
            'user_id'  => $request->user()->id,
            'endpoint' => $d['endpoint'],
            'p256dh'   => $d['keys']['p256dh'],
            'auth'     => $d['keys']['auth'],
            'aparelho' => mb_substr((string) $request->input('aparelho'), 0, 255) ?: null,
        ]);

        return response()->json(['success' => true, 'message' => 'Notificações activadas neste aparelho.']);
    }

    public function desligar(Request $request): JsonResponse
    {
        $d = $request->validate(['endpoint' => 'required|string|max:1000']);
        PushSubscription::where('endpoint_hash', hash('sha256', $d['endpoint']))->where('user_id', $request->user()->id)->delete();

        return response()->json(['success' => true, 'message' => 'Notificações desligadas neste aparelho.']);
    }

    public function teste(Request $request): JsonResponse
    {
        $n = $this->push->teste($request->user());

        return response()->json(
            ['success' => $n > 0, 'message' => $n > 0 ? "Notificação enviada para {$n} aparelho(s)." : 'O servidor não conseguiu enviar a notificação.'],
            $n > 0 ? 200 : 503
        );
    }
}
