<?php

namespace App\Http\Controllers;

use App\Exports\XlsxHelper;
use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use App\Services\ListaEquipamentos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Frota que abastece: o que é cada um, de que empresa e de quem. */
class FuelEquipamentoController extends Controller
{
    public function __construct(private ListaEquipamentos $lista) {}

    public function index(Request $request)
    {
        $f = validator($request->query(), [
            'q'       => 'nullable|string|max:100',
            'tipo'    => ['nullable', Rule::in([...array_keys(FuelEquipamento::TIPOS), 'nenhum'])],
            'falta'   => 'nullable|in:proprietario,empresa',
        ])->valid();
        $q = trim($f['q'] ?? '');

        return view('fuel.equipamentos', [
            'equipamentos' => FuelEquipamento::query()
                ->when($f['tipo'] ?? null, fn ($w, $t) => $t === 'nenhum' ? $w->whereNull('tipo') : $w->where('tipo', $t))
                ->when($f['falta'] ?? null, fn ($w, $c) => $w->where(fn ($x) => $x->whereNull($c)->orWhere($c, '')))
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('chave', 'LIKE', '%' . FuelEquipamento::chave($q) . '%')
                    ->orWhere('empresa', 'LIKE', "%{$q}%")->orWhere('proprietario', 'LIKE', "%{$q}%")))
                ->addSelect(['motorista' => FuelLog::ultimoMotorista()])
                ->orderBy('matricula')->paginate(50)->withQueryString(),
            'f'        => $f + ['q' => '', 'tipo' => '', 'falta' => ''],
            'nomes'    => FuelEquipamento::whereNotNull('empresa')->distinct()->orderBy('empresa')->pluck('empresa'),
            'previsao' => ($t = $request->query('lista')) ? $this->guardada($request, $t) : null,
            'token'    => $t,
        ]);
    }

    public function update(Request $request, FuelEquipamento $equipamento)
    {
        $dados = $request->validate([
            'tipo'         => ['required', Rule::in(array_keys(FuelEquipamento::TIPOS))],
            'empresa'      => 'nullable|string|max:100',
            'proprietario' => 'nullable|string|max:100',
            'leitura_inicial' => 'nullable|numeric|min:0|max:99999999',
        ], ['tipo.required' => 'Escolha o tipo.']);

        $limpo = fn ($c) => trim($dados[$c] ?? '') ?: null;
        $equipamento->update(['tipo' => $dados['tipo'], 'empresa' => $limpo('empresa'), 'proprietario' => $limpo('proprietario'), 'leitura_inicial' => $dados['leitura_inicial'] ?? null, 'alterado_por' => $request->user()->name]);

        return back()->with('success', implode(' · ', array_filter([$equipamento->matricula, FuelEquipamento::TIPOS[$equipamento->tipo], $equipamento->empresa, $equipamento->proprietario])) . '.');
    }

    /** A lista actual em Excel: serve de modelo para preencher e voltar a subir. */
    public function modelo()
    {
        $x = XlsxHelper::nova();
        $s = XlsxHelper::folha($x, 'Frota', true);
        $cab = ['Matrícula', 'Tipo', 'Empresa', 'Proprietário', 'Leitura inicial'];
        XlsxHelper::cabecalho($s, 1, $cab);
        $l = 2;
        foreach (FuelEquipamento::orderBy('empresa')->orderBy('matricula')->get() as $e) {
            XlsxHelper::escrever($s, $l++, [$e->matricula, FuelEquipamento::TIPOS[$e->tipo] ?? '', $e->empresa, $e->proprietario, $e->leitura_inicial]);
        }
        XlsxHelper::larguras($s, [20, 14, 28, 32, 18]);

        return XlsxHelper::descarregar($x, 'Frota_' . now(XlsxHelper::TZ)->format('Ymd') . '.xlsx');
    }

    /** Lê a lista e mostra o que muda. Ainda não grava. */
    public function ler(Request $request)
    {
        $d = $request->validate([
            'ficheiro' => 'required|file|max:3072|mimes:xlsx,xls,csv,txt',
            'tipo'     => ['nullable', Rule::in(array_keys(FuelEquipamento::TIPOS))],
        ], [
            'ficheiro.required' => 'Escolha o ficheiro.',
            'ficheiro.mimes'    => 'O ficheiro tem de ser Excel (.xlsx ou .xls) ou CSV.',
            'ficheiro.max'      => 'O ficheiro não pode passar de 3 MB.',
        ]);

        $token = Str::random(32);
        Cache::put($this->chave($request, $token), $this->lista->comparar($d['ficheiro']->getRealPath(), $d['tipo'] ?? null), now()->addMinutes(30));

        return redirect()->route('fuel.equipamentos', ['lista' => $token]);
    }

    public function confirmar(Request $request)
    {
        $token = $request->validate(['lista' => 'required|string|max:64'])['lista'];
        $r = Cache::pull($this->chave($request, $token)); // pull: a mesma lista não se grava duas vezes
        if (! $r) {
            return redirect()->route('fuel.equipamentos')->withErrors(['ficheiro' => 'A lista já foi gravada ou expirou. Suba-a de novo.']);
        }
        $n = $this->lista->gravar($r, $request->user()->name);

        return redirect()->route('fuel.equipamentos')->with('success', $n . ($n === 1 ? ' equipamento gravado.' : ' equipamentos gravados.'));
    }

    private function guardada(Request $request, $token): ?array
    {
        return is_string($token) ? Cache::get($this->chave($request, $token)) : null;
    }

    /** Cada pessoa só vê e confirma a lista que subiu. */
    private function chave(Request $request, string $token): string
    {
        return "frota:{$request->user()->id}:{$token}";
    }
}
