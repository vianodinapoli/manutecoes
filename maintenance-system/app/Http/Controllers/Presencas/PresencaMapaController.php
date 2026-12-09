<?php

namespace App\Http\Controllers\Presencas;

use App\Http\Controllers\Controller;
use App\Models\PresencaAusencia;
use App\Models\PresencaEmpresa;
use App\Models\PresencaNotaDia;
use App\Models\PresencaPessoa;
use App\Services\Presencas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Mapa mensal (presente / falta por dia), notas do administrador, férias e rankings de atrasos. */
class PresencaMapaController extends Controller
{
    public function __construct(private Presencas $presencas) {}

    public function mapa(Request $request)
    {
        return view('presencas.mapa', $this->dados($request) + ['empresas' => PresencaEmpresa::orderBy('nome')->get()]);
    }

    public function pdf(Request $request)
    {
        $d = $this->dados($request);
        $logo = public_path('images/bymozelogo.png');

        return Pdf::loadView('presencas.mapa-pdf', $d + ['logo' => file_exists($logo) ? $logo : null])
            ->setPaper('a4', 'landscape')
            ->stream('presencas-' . $d['mes']->format('Y-m') . '.pdf');
    }

    public function excel(Request $request)
    {
        $d = $this->dados($request);
        $xls = new Spreadsheet();
        $folha = $xls->getActiveSheet()->setTitle($d['mes']->format('m-Y'));

        $cab = ['Pessoa', 'Empresa', 'Tipo'];
        foreach ($d['mapa']['dias'] as $dia) {
            $cab[] = $dia->format('d');
        }
        array_push($cab, 'Presenças', 'Atrasos', 'Min. atraso', 'Faltas', 'Ausências', 'Meio dia');
        $folha->fromArray($cab, null, 'A1');
        $folha->getStyle('1:1')->getFont()->setBold(true);

        $cores = ['ok' => 'C6F6D5', 'atraso' => 'FDE68A', 'meio_dia' => 'BFDBFE', 'falta' => 'FECACA', 'ausencia' => 'E9D5FF'];
        $linha = 2;
        foreach ($d['mapa']['linhas'] as $l) {
            $vals = [$l['pessoa']->nome, $l['pessoa']->empresa->nome, PresencaPessoa::TIPOS[$l['pessoa']->tipo] ?? ''];
            foreach ($l['dias'] as $c) {
                $vals[] = $this->simbolo($c);
            }
            array_push($vals, $l['tot']['presentes'], $l['tot']['atrasos'], $l['tot']['min_atraso'], $l['tot']['faltas'], $l['tot']['ausencias'], $l['tot']['meio_dia']);
            $folha->fromArray($vals, null, "A{$linha}");

            $col = 4;
            foreach ($l['dias'] as $c) {
                if (isset($cores[$c['estado']])) {
                    $folha->getCell([$col, $linha])->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($cores[$c['estado']]);
                }
                $col++;
            }
            $linha++;
        }
        $folha->getColumnDimension('A')->setWidth(30);
        $folha->getColumnDimension('B')->setWidth(18);

        $nome = 'presencas-' . $d['mes']->format('Y-m') . '.xlsx';

        return response()->streamDownload(fn () => (new Xlsx($xls))->save('php://output'), $nome, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Nota do administrador num dia (vazia apaga). */
    public function nota(Request $request)
    {
        $d = $request->validate([
            'pessoa_id' => 'required|exists:presenca_pessoas,id',
            'data'      => 'required|date',
            'nota'      => 'nullable|string|max:500',
        ]);

        if (trim((string) ($d['nota'] ?? '')) === '') {
            PresencaNotaDia::where('pessoa_id', $d['pessoa_id'])->whereDate('data', $d['data'])->delete();
        } else {
            PresencaNotaDia::updateOrCreate(
                ['pessoa_id' => $d['pessoa_id'], 'data' => \Carbon\Carbon::parse($d['data'])->toDateString()],
                ['nota' => trim($d['nota']), 'criado_por' => auth()->id()],
            );
        }

        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('success', 'Nota gravada.');
    }

    public function storeAusencia(Request $request)
    {
        $d = $request->validate([
            'pessoa_id' => 'required|exists:presenca_pessoas,id',
            'tipo'      => ['required', Rule::in(array_keys(PresencaAusencia::TIPOS))],
            'de'        => 'required|date',
            'ate'       => 'required|date|after_or_equal:de',
            'nota'      => 'nullable|string|max:500',
        ], ['ate.after_or_equal' => 'A data final tem de ser igual ou depois da inicial.']);

        $a = PresencaAusencia::create($d + ['criado_por' => auth()->id()]);

        return back()->with('success', PresencaAusencia::TIPOS[$a->tipo] . ' de ' . $a->pessoa->nome . ' gravadas: ' . $a->de->format('d/m') . ' a ' . $a->ate->format('d/m/Y') . '.');
    }

    public function destroyAusencia(PresencaAusencia $ausencia)
    {
        $ausencia->delete();

        return back()->with('success', 'Ausência apagada.');
    }

    public static function simbolo(array $c): string
    {
        return match ($c['estado']) {
            'ok'       => 'P',
            'atraso'   => 'P' . ($c['atraso'] ? " +{$c['atraso']}" : ''),
            'meio_dia' => '½ ' . $c['entrada'],
            'falta'    => 'X',
            'ausencia' => $c['letra'] ?? 'F',
            default    => '',
        };
    }

    private function dados(Request $request): array
    {
        $mes = PresencaController::mesPedido($request);
        $empresaId = $request->integer('empresa') ?: null;
        $tipo = in_array($request->query('tipo'), array_keys(PresencaPessoa::TIPOS), true) ? $request->query('tipo') : null;

        $pessoas = PresencaPessoa::with('empresa')
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->when($tipo, fn ($q) => $q->where('tipo', $tipo))
            ->where(fn ($q) => $q->where('activo', true)->orWhereHas('registos', fn ($r) => $r->whereDate('data', '>=', $mes->toDateString())))
            ->orderBy('nome')->get();

        $mapa = $this->presencas->mapaMensal($pessoas, $mes->year, $mes->month);
        $linhas = collect($mapa['linhas']);

        // Rankings: quem mais atrasa e quem chega sempre cedo
        $atrasam = $linhas->filter(fn ($l) => $l['tot']['atrasos'] > 0)
            ->sortByDesc(fn ($l) => [$l['tot']['atrasos'], $l['tot']['min_atraso']])->take(10)->values();
        $cedo = $linhas->filter(fn ($l) => $l['tot']['dias_cedo'] >= 3 && $l['tot']['atrasos'] === 0 && $l['tot']['meio_dia'] === 0)
            ->sortByDesc(fn ($l) => $l['tot']['media_cedo'])->take(10)->values();

        return [
            'mes' => $mes, 'mapa' => $mapa, 'empresaId' => $empresaId, 'tipo' => $tipo,
            'empresa' => $empresaId ? PresencaEmpresa::find($empresaId) : null,
            'atrasam' => $atrasam, 'cedo' => $cedo,
        ];
    }
}
