<?php

namespace App\Http\Controllers;

use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use App\Models\Motorista;
use App\Services\DividasCombustivel;
use App\Services\MediasCombustivel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Motoristas registados: dados, passaporte e a média de consumo de cada um.
 * O passaporte fica no disco privado e só se abre por aqui, com sessão e permissão.
 */
class MotoristaController extends Controller
{
    public function __construct(private MediasCombustivel $medias) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $motoristas = Motorista::orderBy('nome')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nome', 'like', "%{$q}%")->orWhere('empresa', 'like', "%{$q}%")->orWhere('passaporte_numero', 'like', "%{$q}%")))
            ->get();

        // Nomes que aparecem nos abastecimentos dos camiões e viaturas e ainda não estão registados
        $registados = Motorista::porChave();
        $porRegistar = FuelLog::whereIn('plate_key', FuelEquipamento::whereIn('tipo', ['camiao', 'viatura'])->select('chave'))
            ->whereNotNull('driver')->whereNotIn('driver', FuelLog::SEM_MOTORISTA)
            ->selectRaw('driver, count(*) as vezes, max(company) as empresa')->groupBy('driver')->get()
            ->groupBy(fn ($l) => DividasCombustivel::chave($l->driver))
            ->reject(fn ($g, $k) => $registados->has($k))
            ->map(fn ($g) => ['nome' => trim($g->sortByDesc('vezes')->first()->driver), 'vezes' => $g->sum('vezes'), 'empresa' => $g->first()->empresa])
            ->sortByDesc('vezes')->values();

        return view('fuel.motoristas', compact('motoristas', 'porRegistar', 'q'));
    }

    public function store(Request $request)
    {
        $m = new Motorista($this->validar($request));
        $m->alterado_por = $request->user()->name;
        $m->save();
        $this->guardarFicheiros($request, $m);

        return redirect()->route('motoristas.show', $m)->with('success', "Motorista {$m->nome} registado.");
    }

    public function update(Request $request, Motorista $motorista)
    {
        $motorista->fill($this->validar($request, $motorista))->forceFill(['alterado_por' => $request->user()->name])->save();
        $this->guardarFicheiros($request, $motorista);

        return redirect()->route('motoristas.show', $motorista)->with('success', 'Dados guardados.');
    }

    public function destroy(Motorista $motorista)
    {
        Storage::disk('local')->deleteDirectory("motoristas/{$motorista->id}");
        $motorista->delete();

        return redirect()->route('motoristas.index')->with('success', "Motorista {$motorista->nome} eliminado. Os abastecimentos não mudam.");
    }

    /** Ficha: dados e passaporte ao lado do gráfico da média. */
    public function show(Request $request, Motorista $motorista)
    {
        $f = MediasCombustivel::filtros($request->query());

        return view('fuel.motorista', ['m' => $motorista, 'f' => $f, 'r' => $this->medias->doMotorista($motorista, $f)]);
    }

    public function passaporte(Motorista $motorista)
    {
        abort_unless($motorista->passaporte_path && Storage::disk('local')->exists($motorista->passaporte_path), 404);

        return Storage::disk('local')->response($motorista->passaporte_path, 'passaporte-' . \Illuminate\Support\Str::slug($motorista->nome), [
            'Cache-Control' => 'private, no-store',
            'Content-Type'  => $motorista->passaporte_mime,
        ]);
    }

    public function foto(Motorista $motorista)
    {
        abort_unless($motorista->foto_path && Storage::disk('local')->exists($motorista->foto_path), 404);

        return Storage::disk('local')->response($motorista->foto_path, 'foto-' . \Illuminate\Support\Str::slug($motorista->nome), [
            'Cache-Control' => 'private, no-store',
            'Content-Type'  => $motorista->foto_mime,
        ]);
    }

    private function validar(Request $request, ?Motorista $m = null): array
    {
        $d = $request->validate([
            'nome'                => ['required', 'string', 'max:120'],
            'outros_nomes'        => 'nullable|string|max:500',
            'empresa'             => 'nullable|string|max:100',
            'telefone'            => 'nullable|string|max:40',
            'nacionalidade'       => 'nullable|string|max:60',
            'passaporte_numero'   => 'nullable|string|max:40',
            'passaporte_validade' => 'nullable|date',
            'carta_conducao'      => 'nullable|string|max:40',
            'carta_validade'      => 'nullable|date',
            'notas'               => 'nullable|string|max:2000',
            'passaporte'          => 'nullable|file|max:8192|mimes:jpg,jpeg,png,webp,pdf',
            'foto'                => 'nullable|file|max:8192|mimes:jpg,jpeg,png,webp',
        ], [
            'foto.mimes'         => 'A foto tem de ser JPG, PNG ou WEBP.',
            'foto.max'           => 'A foto tem de ter até 8 MB.',
            'nome.required'      => 'Indique o nome do motorista.',
            'passaporte.mimes'   => 'O passaporte tem de ser uma foto (JPG, PNG) ou um PDF.',
            'passaporte.max'     => 'O ficheiro do passaporte tem de ter até 8 MB.',
        ]);

        $chave = DividasCombustivel::chave($d['nome']);
        $outros = collect(preg_split('/[,;\n]+/', (string) ($d['outros_nomes'] ?? '')))->map(fn ($n) => trim($n))->filter()
            ->reject(fn ($n) => DividasCombustivel::chave($n) === $chave)->unique(fn ($n) => DividasCombustivel::chave($n))->values()->all();

        // O mesmo nome (ou um "outro nome") não pode ficar em dois motoristas: as médias iriam para os dois
        $usados = Motorista::porChave()->reject(fn ($x) => $m && $x->id === $m->id);
        foreach ([$d['nome'], ...$outros] as $n) {
            if ($dono = $usados->get(DividasCombustivel::chave($n))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['nome' => "“{$n}” já pertence ao motorista {$dono->nome}."]);
            }
        }

        unset($d['passaporte'], $d['foto']);

        return ['outros_nomes' => $outros ?: null] + $d;
    }

    /** Passaporte e foto: trocar, juntar ou remover. Ficam no disco privado, numa pasta por motorista. */
    private function guardarFicheiros(Request $request, Motorista $m): void
    {
        foreach (['passaporte', 'foto'] as $campo) {
            $path = "{$campo}_path";
            if ($request->boolean("remover_{$campo}") && $m->$path) {
                Storage::disk('local')->delete($m->$path);
                $m->forceFill([$path => null, "{$campo}_mime" => null])->save();
            }
            if (! $request->hasFile($campo)) {
                continue;
            }
            $antigo = $m->$path;
            $f = $request->file($campo);
            $m->forceFill([$path => $f->store("motoristas/{$m->id}", 'local'), "{$campo}_mime" => $f->getMimeType()])->save();
            if ($antigo) {
                Storage::disk('local')->delete($antigo);
            }
        }
    }
}
