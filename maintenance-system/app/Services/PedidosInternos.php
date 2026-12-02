<?php

namespace App\Services;

use App\Models\MaterialPurchase;
use App\Models\MaterialPurchaseEvento;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Pedidos internos: o que se pede, cada passo, e a conversa entre quem pede e a central. */
class PedidosInternos
{
    public const ESTADOS = ['Pendente', 'Em processo', 'Aprovado', 'Rejeitado', 'Finalizado'];
    public const ARTIGO = ['purchased' => 'Comprado', 'rejected' => 'Não vai ser comprado'];

    /** Separadores da lista de todos os pedidos no tablet: que estados entram em cada um (null = todos). */
    public const GRUPOS = [
        'pendentes'  => ['Pendente'],
        'andamento'  => ['Em processo', 'Aprovado'],
        'recusados'  => ['Rejeitado'],
        'resolvidos' => ['Finalizado'],
        'todos'      => null,
    ];

    /** Estados que passam sozinhos a "Em processo" quando se compra o primeiro artigo. */
    public const PASSAM_A_PROCESSO = ['Pendente', 'Aprovado'];

    /** Quem trata os pedidos na central. */
    public static function eCentral(?User $u): bool
    {
        return (bool) $u?->can('acesso pedidos');
    }

    /** Quem se pode escolher para avisar: quem trata os pedidos e os super-admins. */
    public static function pessoas()
    {
        return User::query()->where(fn ($q) => $q->permission('acesso pedidos')->orWhereHas('roles', fn ($r) => $r->where('name', 'super-admin')))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** Valida "avisar também": só pessoas que podem ver o pedido. */
    public static function escolhidos(Request $request): array
    {
        $ids = $request->validate(['avisar' => 'nullable|array|max:30', 'avisar.*' => 'integer'])['avisar'] ?? [];

        return self::pessoas()->whereIn('id', $ids)->pluck('id')->all();
    }

    /** Quem recebe o aviso deste passo: quem pediu, super-admins, seguidores e os escolhidos agora. Nunca quem o fez. */
    public static function destinatarios(MaterialPurchase $c, ?int $quemFez): array
    {
        $super = User::whereHas('roles', fn ($r) => $r->where('name', 'super-admin'))->pluck('id')->all();
        $ids = array_unique(array_merge([$c->user_id], $super, $c->seguidores()->pluck('users.id')->all()));

        return array_values(array_filter($ids, fn ($id) => $id && $id !== $quemFez));
    }

    public static function podeVer(?User $u, MaterialPurchase $c): bool
    {
        return $u && ($c->user_id === $u->id || self::eCentral($u));
    }

    /** Pedido feito no tablet ou no telemóvel. Devolve [pedido, já existia]. */
    public function criar(Request $request): array
    {
        $d = $request->validate([
            'client_uuid'      => 'nullable|uuid',
            'urgencia'         => 'required|in:Normal,Alta,Crítica',
            'fornecedor'       => 'nullable|string|max:255',
            'description'      => 'nullable|string|max:2000',
            'items'            => 'required|array|min:1|max:50',
            'items.*.name'     => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1|max:1000000',
            'items.*.destino'  => 'required|string|max:255',
        ], [
            'items.required'           => 'Acrescente pelo menos um artigo.',
            'items.*.name.required'    => 'Indique o artigo.',
            'items.*.destino.required' => 'Indique o destino de cada artigo.',
        ]);
        $d['avisar'] = self::escolhidos($request);
        $uuid = isset($d['client_uuid']) ? Str::lower($d['client_uuid']) : null;
        $quem = $request->user();

        if ($uuid && $c = MaterialPurchase::where('client_uuid', $uuid)->where('user_id', $quem->id)->first()) {
            return [$c, true];
        }

        try {
            return [DB::transaction(function () use ($d, $uuid, $quem) {
            $c = MaterialPurchase::create([
                'user_id' => $quem->id, 'urgencia' => $d['urgencia'], 'status' => 'Pendente',
                'fornecedor' => trim($d['fornecedor'] ?? '') ?: null, 'description' => trim($d['description'] ?? '') ?: null,
            ]);
            $c->forceFill(['client_uuid' => $uuid])->save();
            foreach ($d['items'] as $i) {
                $c->items()->create(['item_name' => trim($i['name']), 'quantity' => $i['quantity'], 'destino' => trim($i['destino'])]);
            }
            $c->seguidores()->syncWithoutDetaching($d['avisar']);
            $this->registar($c, 'criado', $quem, null, $this->nomes($d['avisar']));

            return $c;
            }), false];
        } catch (UniqueConstraintViolationException $e) {
            // O mesmo pedido enviado duas vezes ao mesmo tempo (ex.: fila sem rede e botão): o outro ganhou
            $c = $uuid ? MaterialPurchase::where('client_uuid', $uuid)->where('user_id', $quem->id)->first() : null;

            return $c ? [$c, true] : throw $e;
        }
    }

    public function registar(MaterialPurchase $c, string $tipo, ?User $quem, ?string $texto = null, array $dados = []): MaterialPurchaseEvento
    {
        $e = MaterialPurchaseEvento::create([
            'material_purchase_id' => $c->id, 'tipo' => $tipo, 'user_id' => $quem?->id, 'quem' => $quem?->name,
            'do_pedinte' => $quem !== null && $quem->id === $c->user_id, 'texto' => $texto, 'dados' => $dados ?: null,
        ]);
        // Quem trata o pedido na central passa a receber os avisos dele
        if ($quem && ! $e->do_pedinte) {
            $c->seguidores()->syncWithoutDetaching([$quem->id]);
        }
        // O "visto" só avança quando esse lado abre o pedido (viu()): fazer algo na lista não lê mensagens

        return $e;
    }

    /** Mensagem de quem pediu ou da central. */
    public function mensagem(Request $request, MaterialPurchase $c): MaterialPurchaseEvento
    {
        $texto = trim($request->validate(['texto' => 'required|string|max:1000'], ['texto.required' => 'Escreva a mensagem.'])['texto']);
        $avisar = self::escolhidos($request);
        $c->seguidores()->syncWithoutDetaching($avisar);

        return $this->registar($c, 'mensagem', $request->user(), $texto, $this->nomes($avisar));
    }

    private function nomes(array $ids): array
    {
        return $ids ? ['avisados' => User::whereIn('id', $ids)->orderBy('name')->pluck('name')->all()] : [];
    }

    /** Linha do tempo. Pedidos anteriores a este registo mostram o que se sabe deles. */
    public function linha(MaterialPurchase $c, ?User $eu): array
    {
        $eventos = MaterialPurchaseEvento::where('material_purchase_id', $c->id)->orderBy('created_at')->orderBy('id')->get();
        $linha = $eventos->map(fn ($e) => [
            'id' => $e->id, 'tipo' => $e->tipo, 'quem' => $e->quem, 'eu' => $eu && $e->user_id === $eu->id,
            'do_pedinte' => $e->do_pedinte, 'texto' => $e->texto, 'dados' => $e->dados, 'em' => $e->created_at?->toIso8601String(),
        ])->all();

        if (! $eventos->contains('tipo', 'criado')) {
            array_unshift($linha, ['id' => 0, 'tipo' => 'criado', 'quem' => $c->user?->name, 'eu' => $eu && $c->user_id === $eu->id,
                'do_pedinte' => true, 'texto' => null, 'dados' => null, 'em' => $c->created_at?->toIso8601String()]);
            if ($c->status !== 'Pendente' && ! $eventos->contains('tipo', 'estado')) {
                $linha[] = ['id' => -1, 'tipo' => 'estado', 'quem' => $c->status_updated_by, 'eu' => false, 'do_pedinte' => false,
                    'texto' => null, 'dados' => ['para' => $c->status], 'em' => $c->updated_at?->toIso8601String()];
            }
        }

        return $linha;
    }

    /** O outro lado escreveu ou mudou algo desde a última vez que este lado abriu o pedido. */
    public static function novidades(MaterialPurchase $c, bool $paraPedinte): bool
    {
        $visto = $paraPedinte ? $c->visto_pedinte_ate : $c->visto_central_ate;
        $q = MaterialPurchaseEvento::where('material_purchase_id', $c->id)->where('do_pedinte', ! $paraPedinte)
            ->when($paraPedinte, fn ($w) => $w->where('tipo', '!=', 'criado'), fn ($w) => $w->where('tipo', 'mensagem'));

        return $q->when($visto, fn ($w) => $w->where('id', '>', $visto))->exists();
    }

    public function viu(MaterialPurchase $c, User $u): void
    {
        $c->forceFill([$c->user_id === $u->id ? 'visto_pedinte_ate' : 'visto_central_ate' => (int) MaterialPurchaseEvento::where('material_purchase_id', $c->id)->max('id')])->saveQuietly();
    }

    /** O que o tablet mostra. */
    public function payload(MaterialPurchase $c, ?User $eu, bool $completo = false): array
    {
        $c->loadMissing('items', 'user');
        $artigos = $c->items->map(fn ($i) => [
            'id' => $i->id, 'nome' => $i->item_name, 'quantidade' => (int) $i->quantity, 'destino' => $i->destino,
            'estado' => $i->item_status, 'estado_texto' => self::ARTIGO[$i->item_status ?? ''] ?? 'Por tratar',
        ]);
        $ultima = MaterialPurchaseEvento::where('material_purchase_id', $c->id)->where('tipo', 'mensagem')->latest('id')->first();

        return [
            'id' => $c->id, 'estado' => $c->status, 'urgencia' => $c->urgencia, 'fornecedor' => $c->fornecedor, 'descricao' => $c->description,
            'pedido_por' => $c->user?->name, 'criado_em' => $c->created_at?->toIso8601String(), 'actualizado_por' => $c->status_updated_by,
            'artigos' => $artigos->values()->all(),
            'resumo' => ['total' => $artigos->count(), 'comprados' => $artigos->where('estado', 'purchased')->count(), 'recusados' => $artigos->where('estado', 'rejected')->count()],
            'ultima_mensagem' => $ultima ? ['quem' => $ultima->quem, 'texto' => Str::limit($ultima->texto, 90), 'em' => $ultima->created_at?->toIso8601String()] : null,
            'novo' => $eu && $c->user_id === $eu->id ? self::novidades($c, true) : false,
        ] + ($completo ? ['linha' => $this->linha($c, $eu), 'meu' => $eu && $c->user_id === $eu->id] : []);
    }
}
