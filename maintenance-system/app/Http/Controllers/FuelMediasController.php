<?php

namespace App\Http\Controllers;

use App\Exports\FolhaMediasXlsx;
use App\Exports\MediasCombustivelXlsx;
use App\Models\FuelEquipamento;
use App\Services\MediasCombustivel;
use Illuminate\Http\Request;

/** Médias de consumo: camiões por empresa, viaturas e máquinas. */
class FuelMediasController extends Controller
{
    public const TITULOS = ['camioes' => 'Camiões', 'viaturas' => 'Viaturas', 'maquinas' => 'Máquinas'];

    public function __construct(private MediasCombustivel $medias) {}

    public function index(Request $request, string $grupo)
    {
        $f     = MediasCombustivel::filtros($request->query());
        $sinal = MediasCombustivel::sinal(); // antes dos dados: o que mudar entretanto não se perde

        return view('fuel.medias', $this->medias->grupo($grupo, $f) + [
            'grupo'         => $grupo,
            'titulo'        => self::TITULOS[$grupo],
            'f'             => $f,
            'sinal'         => $sinal,
            'porClassificar' => FuelEquipamento::whereNull('tipo')->orderBy('matricula')->get(),
        ]);
    }

    public function excel(Request $request, string $grupo)
    {
        $f = MediasCombustivel::filtros($request->query());

        return MediasCombustivelXlsx::gerar($this->medias->grupo($grupo, $f), self::TITULOS[$grupo], $f);
    }

    /** Folha do dia, por empresa: ver, imprimir ou Excel. */
    public function folha(Request $request, string $grupo)
    {
        $v = validator($request->query(), ['data' => 'nullable|date_format:Y-m-d', 'empresa' => 'nullable|string|max:100'])->valid();
        $data    = $v['data'] ?? now('Africa/Maputo')->toDateString();
        $empresa = trim($v['empresa'] ?? '');
        $m       = $this->medias->folha($grupo, $data, $empresa);

        return $request->boolean('excel')
            ? FolhaMediasXlsx::gerar($m, self::TITULOS[$grupo], $data)
            : view('fuel.folha', $m + ['grupo' => $grupo, 'titulo' => self::TITULOS[$grupo], 'data' => $data, 'empresa' => $empresa]);
    }

    /** A página pergunta de poucos em poucos segundos se houve algum abastecimento. */
    public function sinal()
    {
        return response()->json(['s' => MediasCombustivel::sinal()])->header('Cache-Control', 'no-store');
    }
}
