<?php

namespace App\Http\Controllers\Presencas;

use App\Http\Controllers\Controller;
use App\Models\PresencaVisita;
use App\Models\PresencaVisitanteCartao;
use App\Services\Presencas;
use App\Services\Visitantes;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Central de visitantes: a sequência de cartões, quem está no recinto e o histórico. */
class PresencaVisitanteController extends Controller
{
    public function __construct(private Visitantes $visitantes) {}

    public function index(Request $request)
    {
        $dia = $request->filled('dia') ? Carbon::parse($request->string('dia'), Presencas::TZ) : now(Presencas::TZ);
        $inicio = $dia->copy()->startOfDay()->utc();

        $noRecinto = PresencaVisita::with('visitado', 'entradaPor')->whereNull('saida_em')->orderBy('entrada_em')->get();
        $doDia = PresencaVisita::with('visitado', 'entradaPor', 'saidaPor')
            ->whereBetween('entrada_em', [$inicio, $inicio->copy()->addDay()])
            ->orderByDesc('entrada_em')->get();

        $cartoes = PresencaVisitanteCartao::with('visitaActual')->orderBy('numero')->get();

        return view('presencas.visitantes', compact('noRecinto', 'doDia', 'cartoes', 'dia'));
    }

    public function gerar(Request $request)
    {
        $n = $request->validate(['quantidade' => 'required|integer|min:1|max:200'])['quantidade'];
        $novos = $this->visitantes->gerarCartoes($n);

        return redirect()->route('presencas.visitantes')
            ->with('success', "Criados {$n} cartões: {$novos->first()->codigo} a {$novos->last()->codigo}.");
    }

    /** PDF para imprimir: todos, ou de ?de=1&ate=20. */
    public function pdf(Request $request)
    {
        $cartoes = PresencaVisitanteCartao::orderBy('numero')
            ->when($request->integer('de'), fn ($q, $de) => $q->where('numero', '>=', $de))
            ->when($request->integer('ate'), fn ($q, $ate) => $q->where('numero', '<=', $ate))
            ->get();
        abort_if($cartoes->isEmpty(), 404, 'Sem cartões de visitante para imprimir.');

        $qr = new QRCode(new QROptions(['outputType' => QRCode::OUTPUT_IMAGE_PNG, 'scale' => 6, 'margin' => 1, 'eccLevel' => QRCode::ECC_M]));
        $cartoes = $cartoes->map(fn ($c) => ['c' => $c, 'qr' => $qr->render(PresencaVisitanteCartao::PREFIXO_QR . $c->token)]);
        $logo = file_exists(public_path('images/bymozelogo.png')) ? 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/bymozelogo.png'))) : null;

        return Pdf::loadView('presencas.visitantes-pdf', compact('cartoes', 'logo'))->setPaper('a4')->stream('cartoes-visitantes.pdf');
    }

    /** O visitante foi embora sem passar o cartão no tablet. */
    public function saida(Request $request, PresencaVisita $visita)
    {
        $this->visitantes->fecharVisita($visita, $request->user()->id);

        return back()->with('success', "Saída de {$visita->nome} registada. O cartão {$visita->cartao_codigo} ficou livre.");
    }

    public function foto(PresencaVisita $visita)
    {
        abort_unless($visita->foto_viatura_path && Storage::disk('local')->exists($visita->foto_viatura_path), 404);

        return Storage::disk('local')->response($visita->foto_viatura_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
