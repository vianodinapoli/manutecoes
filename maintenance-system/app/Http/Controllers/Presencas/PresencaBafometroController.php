<?php

namespace App\Http\Controllers\Presencas;

use App\Http\Controllers\Api\PresencaApiController;
use App\Http\Controllers\Controller;
use App\Models\PresencaBafometro;
use App\Services\Presencas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Bafómetro na central: registar, imprimir o auto para assinar e anexar o auto assinado. */
class PresencaBafometroController extends Controller
{
    public function index()
    {
        $testes = PresencaBafometro::with('pessoa.empresa', 'feitoPor')->latest('em')->paginate(30);
        $pessoasLista = \App\Models\PresencaPessoa::with('empresa')->where('activo', true)->orderBy('nome')->get();

        return view('presencas.bafometro', compact('testes', 'pessoasLista'));
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'pessoa_id'     => 'required|exists:presenca_pessoas,id',
            'valor'         => 'required|numeric|min:0|max:9.99',
            'observacoes'   => 'nullable|string|max:1000',
            'testemunhas'   => 'nullable|array|max:4',
            'testemunhas.*' => 'nullable|string|max:120',
        ], ['valor.required' => 'Escreva o valor que o bafómetro mostrou.']);

        $t = PresencaApiController::registarBafometro($d, auth()->id());

        return back()->with($t->positivo ? 'error' : 'success', $t->positivo
            ? "Teste POSITIVO ({$this->valor($t)} g/L) registado. Todos foram avisados. Imprima o auto para assinar."
            : "Teste negativo ({$this->valor($t)} g/L) registado.")
            ->with('auto_bafometro', $t->positivo ? $t->id : null);
    }

    /** Auto de ocorrência para imprimir e assinar (pessoa + testemunhas). */
    public function auto(PresencaBafometro $teste)
    {
        $teste->load('pessoa.empresa', 'pessoa.viatura', 'feitoPor');
        $registo = $teste->registo_id ? \App\Models\PresencaRegisto::with('viatura')->find($teste->registo_id) : null;
        $logo = public_path('images/bymozelogo.png');

        return Pdf::loadView('presencas.auto-bafometro-pdf', [
            't' => $teste, 'p' => $teste->pessoa, 'registo' => $registo,
            'em' => $teste->em->copy()->setTimezone(Presencas::TZ),
            'logo' => file_exists($logo) ? $logo : null,
        ])->setPaper('a4')->stream('auto-bafometro-' . Str::slug($teste->pessoa->nome) . '.pdf');
    }

    /** Anexa o auto assinado (scan em PDF ou foto) à ficha da pessoa. */
    public function documento(Request $request, PresencaBafometro $teste)
    {
        $request->validate(['documento' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,heic|max:12288'],
            ['documento.required' => 'Escolha o ficheiro do auto assinado.']);

        $antigo = $teste->documento_path;
        $f = $request->file('documento');
        $teste->update([
            'documento_path' => $f->store('presencas/bafometro', 'local'),
            'documento_mime' => $f->getMimeType(),
        ]);
        if ($antigo) {
            Storage::disk('local')->delete($antigo);
        }

        return back()->with('success', 'Auto assinado anexado à ficha de ' . $teste->pessoa->nome . '.');
    }

    public function verDocumento(PresencaBafometro $teste)
    {
        abort_unless($teste->documento_path && Storage::disk('local')->exists($teste->documento_path), 404);

        return Storage::disk('local')->response($teste->documento_path, 'auto-bafometro-' . Str::slug($teste->pessoa->nome), [
            'Content-Type' => $teste->documento_mime ?: 'application/octet-stream',
        ]);
    }

    private function valor(PresencaBafometro $t): string
    {
        return number_format($t->valor, 2, ',', '');
    }
}
