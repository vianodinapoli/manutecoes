<?php

namespace App\Http\Controllers\Presencas;

use App\Http\Controllers\Controller;
use App\Models\FuelEquipamento;
use App\Models\Motorista;
use App\Models\PresencaAusencia;
use App\Models\PresencaEmpresa;
use App\Models\PresencaPessoa;
use App\Models\PresencaRegisto;
use App\Services\Presencas;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Central do módulo Presenças: dia de hoje, pessoas, empresas, cartões e ficha. */
class PresencaController extends Controller
{
    public function __construct(private Presencas $presencas) {}

    /** Hoje: quem está presente, quem já saiu, quem chegou atrasado e quem ainda não chegou. */
    public function index(Request $request)
    {
        $hoje    = now(Presencas::TZ);
        $empresaId = $request->integer('empresa') ?: null;
        $empresas = PresencaEmpresa::orderBy('nome')->get();

        $pessoas = PresencaPessoa::with('empresa', 'viatura')
            ->where('activo', true)
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->orderBy('nome')->get();

        $registos = PresencaRegisto::with('viatura')
            ->whereIn('pessoa_id', $pessoas->pluck('id'))
            ->whereDate('data', $hoje->toDateString())->get()->keyBy('pessoa_id');

        $ausentes = PresencaAusencia::whereIn('pessoa_id', $pessoas->pluck('id'))
            ->whereDate('de', '<=', $hoje->toDateString())->whereDate('ate', '>=', $hoje->toDateString())
            ->get()->keyBy('pessoa_id');

        $linhas = $pessoas->map(function ($p) use ($registos, $ausentes, $hoje) {
            $r = $registos[$p->id] ?? null;
            $a = $ausentes[$p->id] ?? null;
            $estado = match (true) {
                $r && ! $r->saida_em => 'presente',
                (bool) $r            => 'saiu',
                (bool) $a            => 'ausente',
                ! $p->trabalhaEm($hoje->copy()->startOfDay()) => 'folga',
                default              => 'por_chegar',
            };

            return ['p' => $p, 'r' => $r, 'a' => $a, 'estado' => $estado,
                    'atrasado' => $r && $this->presencas->atrasado($p, $r->atraso_min)];
        });

        return view('presencas.index', compact('linhas', 'empresas', 'empresaId', 'hoje'));
    }

    /* ───────────── Pessoas ───────────── */

    public function pessoas(Request $request)
    {
        $pessoas = PresencaPessoa::with('empresa', 'viatura', 'motorista')
            ->withCount(['bafometros as positivos_count' => fn ($q) => $q->where('positivo', true)])
            ->orderBy('nome')->get();

        return view('presencas.pessoas', [
            'pessoas'    => $pessoas,
            'empresas'   => PresencaEmpresa::orderBy('nome')->get(),
            'motoristas' => Motorista::orderBy('nome')->get(['id', 'nome', 'telefone', 'empresa']),
            'viaturas'   => FuelEquipamento::orderBy('matricula')->get(['id', 'matricula', 'empresa', 'tipo']),
        ]);
    }

    public function storePessoa(Request $request)
    {
        $dados = $this->validarPessoa($request);
        $empresa = PresencaEmpresa::findOrFail($dados['empresa_id']);

        $p = PresencaPessoa::create($dados + [
            'cartao_codigo' => $empresa->proximoCodigo(),
            'cartao_token'  => PresencaPessoa::novoToken(),
        ]);
        $this->guardarFoto($request, $p);

        return back()->with('success', "Cartão {$p->cartao_codigo} criado para {$p->nome}.");
    }

    public function updatePessoa(Request $request, PresencaPessoa $pessoa)
    {
        $dados = $this->validarPessoa($request);

        // Mudou de empresa: o cartão passa a ter o código da nova empresa
        if ((int) $dados['empresa_id'] !== (int) $pessoa->empresa_id) {
            $dados['cartao_codigo'] = PresencaEmpresa::findOrFail($dados['empresa_id'])->proximoCodigo();
        }
        $pessoa->update($dados);
        $this->guardarFoto($request, $pessoa);

        return back()->with('success', "Dados de {$pessoa->nome} gravados.");
    }

    /** Activa / desactiva o cartão (um cartão desactivado é recusado no tablet). */
    public function toggle(PresencaPessoa $pessoa)
    {
        $pessoa->update(['activo' => ! $pessoa->activo]);

        return back()->with('success', $pessoa->activo ? "Cartão de {$pessoa->nome} activado." : "Cartão de {$pessoa->nome} desactivado.");
    }

    /** Cartão perdido: o QR antigo deixa de valer e é preciso imprimir um novo. */
    public function novoCartao(PresencaPessoa $pessoa)
    {
        $pessoa->update(['cartao_token' => PresencaPessoa::novoToken()]);

        return back()->with('success', "Novo cartão para {$pessoa->nome}: o anterior deixou de valer. Imprima o novo.");
    }

    public function foto(PresencaPessoa $pessoa)
    {
        abort_unless($pessoa->foto_path && Storage::disk('local')->exists($pessoa->foto_path), 404);

        return Storage::disk('local')->response($pessoa->foto_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    private function validarPessoa(Request $request): array
    {
        $hora = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $dados = $request->validate([
            'empresa_id'   => 'required|exists:presenca_empresas,id',
            'tipo'         => ['required', Rule::in(array_keys(PresencaPessoa::TIPOS))],
            'nome'         => 'required|string|max:150',
            'funcao'       => 'nullable|string|max:100',
            'telefone'     => 'nullable|string|max:30',
            'motorista_id' => 'nullable|exists:motoristas,id',
            'viatura_id'   => 'nullable|exists:fuel_equipamentos,id',
            'hora_entrada' => $hora,
            'hora_saida'   => $hora,
            'notas'        => 'nullable|string|max:1000',
            'foto'         => 'nullable|image|max:6144',
        ], [], ['empresa_id' => 'empresa', 'viatura_id' => 'viatura', 'hora_entrada' => 'hora de entrada', 'hora_saida' => 'hora de saída']);

        unset($dados['foto']);
        if ($dados['tipo'] !== 'motorista') {
            $dados['motorista_id'] = null;
        }

        return $dados;
    }

    private function guardarFoto(Request $request, PresencaPessoa $p): void
    {
        if (! $request->hasFile('foto')) {
            return;
        }
        $antiga = $p->foto_path;
        $p->update(['foto_path' => $request->file('foto')->store('presencas/fotos', 'local')]);
        if ($antiga) {
            Storage::disk('local')->delete($antiga);
        }
    }

    /* ───────────── Empresas ───────────── */

    public function empresas()
    {
        return view('presencas.empresas', ['empresas' => PresencaEmpresa::withCount('pessoas')->orderBy('nome')->get()]);
    }

    public function storeEmpresa(Request $request)
    {
        $e = PresencaEmpresa::create($this->validarEmpresa($request));

        return back()->with('success', "Empresa {$e->nome} criada (código {$e->codigo}).");
    }

    public function updateEmpresa(Request $request, PresencaEmpresa $empresa)
    {
        $empresa->update($this->validarEmpresa($request, $empresa));

        return back()->with('success', "Empresa {$empresa->nome} gravada.");
    }

    private function validarEmpresa(Request $request, ?PresencaEmpresa $e = null): array
    {
        $hora = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';
        $request->merge(['codigo' => mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('codigo')))]);

        $dados = $request->validate([
            'nome'           => 'required|string|max:120',
            'codigo'         => ['required', 'string', 'min:2', 'max:10', Rule::unique('presenca_empresas', 'codigo')->ignore($e?->id)],
            'hora_entrada'   => ['required', $hora],
            'hora_saida'     => ['required', $hora],
            'sabado_saida'   => ['nullable', $hora],
            'tolerancia_min' => 'required|integer|min:0|max:120',
        ], ['codigo.unique' => 'Já existe uma empresa com este código.']);

        // O código está nos cartões já impressos: não muda depois de haver pessoas
        if ($e && $e->codigo !== $dados['codigo'] && $e->pessoas()->exists()) {
            $dados['codigo'] = $e->codigo;
        }

        return $dados;
    }

    /* ───────────── Cartões em PDF ───────────── */

    public function cartoes(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->filter()->map(fn ($i) => (int) $i);
        $pessoas = PresencaPessoa::with('empresa')
            ->where('activo', true)
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->when($request->integer('empresa'), fn ($q) => $q->where('empresa_id', $request->integer('empresa')))
            ->orderBy('empresa_id')->orderBy('nome')->get();

        abort_if($pessoas->isEmpty(), 404, 'Sem cartões para imprimir.');

        $qr = new QRCode(new QROptions(['outputType' => QRCode::OUTPUT_IMAGE_PNG, 'scale' => 6, 'margin' => 1, 'eccLevel' => QRCode::ECC_M]));
        $cartoes = $pessoas->map(fn ($p) => [
            'p'    => $p,
            'qr'   => $qr->render('FEMP:' . $p->cartao_token),
            'foto' => $p->fotoDataUri(220),
        ]);

        $logo = file_exists(public_path('images/bymozelogo.png')) ? 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/bymozelogo.png'))) : null;

        return Pdf::loadView('presencas.cartoes-pdf', compact('cartoes', 'logo'))
            ->setPaper('a4')
            ->stream('cartoes-presencas.pdf');
    }

    /* ───────────── Ficha da pessoa ───────────── */

    public function ficha(Request $request, PresencaPessoa $pessoa)
    {
        $pessoa->load('empresa', 'viatura', 'motorista', 'ausencias.criadoPor', 'bafometros.feitoPor');
        $mes = $this->mesPedido($request);
        $mapa = $this->presencas->mapaMensal(collect([$pessoa]), $mes->year, $mes->month);
        $registos = $pessoa->registos()->with('viatura', 'entradaPor', 'saidaPor')->latest('data')->limit(40)->get();

        return view('presencas.ficha', [
            'p' => $pessoa, 'mapa' => $mapa, 'linha' => $mapa['linhas'][0], 'mes' => $mes, 'registos' => $registos,
            'viaturas' => FuelEquipamento::orderBy('matricula')->get(['id', 'matricula']),
        ]);
    }

    /** Entrada / saída marcada na central (a pessoa esqueceu-se do cartão). */
    public function registarManual(Request $request, PresencaPessoa $pessoa)
    {
        $res = $this->presencas->lerCartao($pessoa, null, auth()->id());
        if ($res['accao'] === 'repetida') {
            return back()->with('error', "{$pessoa->nome} acabou de ser registado. Tente daqui a 2 minutos.");
        }
        if ($res['accao'] === 'entrada' && $res['atrasado']) {
            app(\App\Http\Controllers\Api\PresencaApiController::class)->avisarAtraso($pessoa, $res['registo']);
        }

        return back()->with('success', ($res['accao'] === 'entrada' ? 'Entrada' : 'Saída') . " de {$pessoa->nome} registada às " . now(Presencas::TZ)->format('H:i') . '.');
    }

    /** Corrigir as horas de um dia (fica a nota de quem corrigiu). */
    public function corrigirRegisto(Request $request, PresencaRegisto $registo)
    {
        $hora = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $d = $request->validate(['entrada' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'saida' => $hora, 'viatura_id' => 'nullable|exists:fuel_equipamentos,id', 'nota' => 'nullable|string|max:500']);

        $dia = $registo->data->toDateString();
        $entrada = Carbon::parse("$dia {$d['entrada']}", Presencas::TZ);
        $saida = $d['saida'] ? Carbon::parse("$dia {$d['saida']}", Presencas::TZ) : null;
        if ($saida && $saida->lte($entrada)) {
            return back()->with('error', 'A saída tem de ser depois da entrada.');
        }

        $pessoa = $registo->pessoa;
        $atraso = $this->presencas->minutosDeAtraso($pessoa, $entrada);
        $nota = trim(($d['nota'] ?? '') . ' (corrigido por ' . auth()->user()->name . ' em ' . now(Presencas::TZ)->format('d/m H:i') . ')');

        $registo->update([
            'entrada_em' => $entrada->utc(), 'saida_em' => $saida?->utc(),
            'atraso_min' => $atraso, 'meio_dia' => $atraso >= Presencas::MEIO_DIA_MIN,
            'viatura_id' => $d['viatura_id'] ?? $registo->viatura_id,
            'outra_viatura' => ($d['viatura_id'] ?? null) ? (int) $d['viatura_id'] !== (int) $pessoa->viatura_id : $registo->outra_viatura,
            'nota' => mb_substr($nota, 0, 500),
        ]);

        return back()->with('success', 'Horas corrigidas.');
    }

    public static function mesPedido(Request $request): Carbon
    {
        $m = (string) $request->query('mes');

        return preg_match('/^\d{4}-\d{2}$/', $m)
            ? Carbon::createFromFormat('Y-m-d', "$m-01", Presencas::TZ)->startOfDay()
            : now(Presencas::TZ)->startOfMonth();
    }
}
