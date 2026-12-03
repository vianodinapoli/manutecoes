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

    /** Só os equipamentos marcados na página, por empresa: PDF ou Excel. */
    public function selecionados(Request $request, string $grupo)
    {
        $v = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'formato' => 'required|in:pdf,excel'],
            ['ids.required' => 'Marque pelo menos um ' . ['camioes' => 'camião', 'viaturas' => 'viatura', 'maquinas' => 'máquina'][$grupo] . '.']);
        $f = MediasCombustivel::filtros($request->query() + $request->all());
        $m = $this->medias->grupo($grupo, $f);
        $m['linhas'] = $m['linhas']->filter(fn ($l) => in_array($l['equipamento']->id, $v['ids']))->values();
        abort_if($m['linhas']->isEmpty(), 422, 'Nenhum dos selecionados tem abastecimentos no período.');

        // Por empresa, com a média de cada uma calculada só com os selecionados
        $porEmpresa = $m['linhas']->groupBy(fn ($l) => \App\Services\DividasCombustivel::chave($l['equipamento']->empresa))
            ->map(fn ($g) => ['nome' => $g->first()['equipamento']->empresa ?: 'Sem empresa', 'linhas' => $g->sortBy(fn ($l) => $l['equipamento']->matricula)->values(),
                'abastecido' => $g->sum('abastecido'), 'feito' => $g->sum('feito'),
                'media' => $this->medias->media($g->sum('litros'), $g->sum('feito'), $m['emHoras'])])
            ->sortBy(fn ($e) => [$e['nome'] === 'Sem empresa', $e['nome']])->values();
        $dados = ['porEmpresa' => $porEmpresa, 'emHoras' => $m['emHoras'], 'titulo' => self::TITULOS[$grupo], 'f' => $f,
            'total' => $this->medias->media($m['linhas']->sum('litros'), $m['linhas']->sum('feito'), $m['emHoras'])];
        $nome = 'Medias_' . \Illuminate\Support\Str::ascii(self::TITULOS[$grupo]) . '_selecionados_' . now('Africa/Maputo')->format('Ymd');

        if ($v['formato'] === 'excel') {
            return \App\Exports\MediasSelecionadosXlsx::gerar($dados, "{$nome}.xlsx");
        }
        $dados['paginas'] = $this->paginasPorCamiao($porEmpresa, $m, $f);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('fuel.medias_pdf', $dados)->setPaper('a4', 'landscape')->download("{$nome}.pdf");
    }

    /**
     * PDF: depois do resumo, uma página por camião com o motorista ao lado (foto e dados),
     * o gráfico da média por mês e as notas por baixo.
     */
    private function paginasPorCamiao(\Illuminate\Support\Collection $porEmpresa, array $m, array $f): \Illuminate\Support\Collection
    {
        $un    = MediasCombustivel::unidade($m['emHoras']);
        $frota = $m['total']['media'];
        $doMotorista = [];
        $mes   = fn (string $ym) => \Carbon\Carbon::createFromFormat('Y-m-d', "{$ym}-01")->locale('pt')->translatedFormat('M y');
        $porMes = fn ($intervalos) => collect($intervalos)->groupBy(fn ($i) => substr($i['data'], 0, 7))
            ->map(fn ($g) => $this->medias->media($g->sum('litros'), $g->sum('feito'), $m['emHoras']));

        return $porEmpresa->flatMap(fn ($e) => $e['linhas']->map(function ($l) use ($e, $m, $f, $un, $frota, &$doMotorista, $mes, $porMes) {
            // O motorista da página: o registado mais recente neste camião; senão o último nome escrito
            $i   = collect($l['registados'] ?? [])->search(fn ($x) => $x !== null);
            $mot = $i === false ? null : $l['registados'][$i];
            $r   = $mot && ! $m['emHoras'] ? ($doMotorista[$mot->id] ??= $this->medias->doMotorista($mot, $f)) : null;

            $doCamiao = $porMes($l['intervalos']);
            $dele     = $r ? $r['porMes']->map(fn ($x) => $x['media']) : collect();
            $meses    = $doCamiao->keys()->merge($dele->keys())->unique()->sort()->values()->take(-12);
            $series   = [['nome' => 'Este ' . ($m['emHoras'] ? 'equipamento' : 'camião'), 'cor' => '#2563eb', 'valores' => $meses->map(fn ($k) => $doCamiao->get($k))->all()]];
            if ($r) {
                $series[] = ['nome' => $mot->nome . ' (todos os camiões)', 'cor' => '#16a34a', 'valores' => $meses->map(fn ($k) => $dele->get($k))->all()];
            }

            return [
                'empresa'    => $e['nome'],
                'linha'      => $l,
                'motorista'  => $mot,
                'nome'       => $mot?->nome ?? ($l['motoristas'][0] ?? null),
                'foto'       => $mot?->fotoParaPdf(),
                'mediaDele'  => $r['media'] ?? null,
                'frota'      => $frota,
                'acima'      => $l['media'] !== null && $frota ? round(($l['media'] / $frota - 1) * 100) : null,
                'grafico'    => $meses->isEmpty() ? null : \App\Support\GraficoSvg::linhas($meses->map($mes)->all(), $series, $frota, 'Média da frota', $un),
                'ultimos'    => collect($l['intervalos'])->sortByDesc('data')->take(6)->values(),
            ];
        }))->values();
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
