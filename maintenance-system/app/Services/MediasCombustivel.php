<?php

namespace App\Services;

use App\Models\FuelEquipamento;
use App\Models\FuelLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Médias de consumo. Não se guardam: calculam-se sempre a partir dos abastecimentos, por isso
 * registar, corrigir ou eliminar um abastecimento actualiza-as logo.
 *
 * Entre duas leituras seguidas gastou-se o que se abasteceu na segunda (e nos abastecimentos
 * sem leitura pelo meio). O primeiro abastecimento com leitura serve só de ponto de partida.
 */
class MediasCombustivel
{
    public const GRUPOS = ['camioes' => 'camiao', 'viaturas' => 'viatura', 'maquinas' => 'maquina'];

    /** Gasto acima da própria média que dá alerta. */
    private const DESVIO = 1.2;

    /** Mais do que isto por dia não é possível: a leitura está errada. */
    private const MAX_KM_DIA = 1500;
    private const MAX_HORAS_DIA = 24;

    /** O mesmo, da leitura inicial até ao primeiro abastecimento. */
    private const MAX_INICIAL_KM = 10000;
    private const MAX_INICIAL_H = 1000;

    /* ── leitura pedida em cada abastecimento ── */

    /** Valida a saída e a leitura juntas: os erros aparecem todos de uma vez. Devolve [dados, leitura, tipo]. */
    public static function validarSaida(Request $request, array $regras, array $mensagens = []): array
    {
        $erros = [];
        try {
            $dados = $request->validate($regras, $mensagens);
        } catch (ValidationException $e) {
            $erros = $e->errors();
        }
        try {
            [$leitura, $tipo] = self::leitura($request);
        } catch (ValidationException $e) {
            $erros += $e->errors();
        }
        if ($erros) {
            throw ValidationException::withMessages($erros);
        }

        return [$dados, $leitura, $tipo];
    }

    /** Valida a leitura da saída. Aceita também o campo "km" sozinho (versões anteriores do tablet). */
    public static function leitura(Request $request): array
    {
        $d = $request->validate([
            'tipo'         => 'nullable|in:' . implode(',', array_keys(FuelEquipamento::TIPOS)),
            'leitura_tipo' => 'nullable|in:km,horimetro,nenhuma',
            'leitura'      => 'nullable|numeric|min:0|max:99999999',
            'km'           => 'nullable|integer|min:0|max:99999999',
            'sem_leitura'  => 'nullable|string|max:150',
        ], ['leitura.numeric' => 'A leitura tem de ser um número.']);

        $tipo  = $d['leitura_tipo'] ?? (isset($d['km']) ? 'km' : null);
        $valor = $d['leitura'] ?? ($tipo === 'km' ? ($d['km'] ?? null) : null);
        $porque = trim($d['sem_leitura'] ?? '');

        if ($tipo === 'nenhuma') {
            if (mb_strlen($porque) < 5) {
                throw ValidationException::withMessages(['sem_leitura' => 'Diga porque não há leitura (mínimo 5 caracteres).']);
            }
        } elseif ($valor === null) {
            throw ValidationException::withMessages(['leitura' => 'Indique os km ou o horímetro. Se não for possível, escolha “Sem leitura” e diga porquê.']);
        }

        return [[
            'km'          => $tipo === 'km' ? (int) round($valor) : null,
            'horimetro'   => $tipo === 'horimetro' ? round((float) $valor, 1) : null,
            'sem_leitura' => $tipo === 'nenhuma' ? $porque : null,
        ], $d['tipo'] ?? null];
    }

    /* ── cálculo ── */

    /** Médias de um equipamento, a partir de todos os seus abastecimentos. */
    public function calcular(Collection $logs, bool $emHoras, ?string $de = null, ?string $ate = null, ?float $inicial = null): array
    {
        $campo = $emHoras ? 'horimetro' : 'km';
        $max   = $emHoras ? self::MAX_HORAS_DIA : self::MAX_KM_DIA;
        $base  = $inicial;
        $baseDia = null; // a leitura inicial não tem data
        $litros = 0.0;
        $todos = $avisos = [];

        foreach ($logs->sortBy([fn ($a, $b) => [$this->dia($a->date), $a->id] <=> [$this->dia($b->date), $b->id]]) as $log) {
            if ($base !== null) {
                $litros += (float) $log->quantity;
            }
            if ($log->$campo === null) {
                continue;
            }
            $atual = (float) $log->$campo;

            if ($base === null) {
                [$base, $baseDia, $litros] = [$atual, $this->dia($log->date), 0.0];
                continue;
            }

            $feito = round($atual - $base, 1);
            $limite = $baseDia === null
                ? ($emHoras ? self::MAX_INICIAL_H : self::MAX_INICIAL_KM)
                : $max * max(1, (int) round((strtotime($this->dia($log->date)) - strtotime($baseDia)) / 86400) + 1);

            if ($feito == 0.0) {
                continue; // dois abastecimentos seguidos no mesmo sítio: os litros passam para a leitura seguinte
            }
            if ($feito < 0 || $feito > $limite) {
                $avisos[] = ['log_id' => $log->id, 'data' => $this->dia($log->date), 'leitura' => $atual, 'anterior' => $base,
                    'erro' => $feito < 0 ? 'menor do que a anterior' : 'salto demasiado grande'];
            } else {
                $todos[] = ['log_id' => $log->id, 'data' => $this->dia($log->date), 'de' => $base, 'ate' => $atual, 'litros' => $litros,
                    'motorista' => $this->motorista($log), 'destino' => $log->destino, 'feito' => $feito, 'media' => $this->media($litros, $feito, $emHoras)];
            }
            [$base, $baseDia, $litros] = [$atual, $this->dia($log->date), 0.0];
        }

        $noPeriodo = fn ($x) => (! $de || $x['data'] >= $de) && (! $ate || $x['data'] <= $ate);
        $intervalos = array_values(array_filter($todos, $noPeriodo));
        $lt = array_sum(array_column($intervalos, 'litros'));
        $ft = round(array_sum(array_column($intervalos, 'feito')), 1);

        return [
            'intervalos' => $intervalos,
            'avisos'     => array_values(array_filter($avisos, $noPeriodo)),
            'litros'     => $lt,
            'feito'      => $ft,
            'media'      => $this->media($lt, $ft, $emHoras),
            'ultima'     => $intervalos ? end($intervalos)['media'] : null,
            'leitura'    => $base,
            'alerta'     => $this->acimaDoNormal($todos, $emHoras),
        ];
    }

    /** L/100 km, ou L/h nas máquinas. */
    public function media(float $litros, float $feito, bool $emHoras): ?float
    {
        return $feito > 0 ? round($litros / $feito * ($emHoras ? 1 : 100), 2) : null;
    }

    /** Percentagem a mais do último intervalo face aos anteriores do mesmo equipamento (null = normal). */
    private function acimaDoNormal(array $intervalos, bool $emHoras): ?int
    {
        if (count($intervalos) < 3) {
            return null; // com menos, ainda não se sabe o que é normal
        }
        $ultimo = array_pop($intervalos);
        $normal = $this->media(array_sum(array_column($intervalos, 'litros')), array_sum(array_column($intervalos, 'feito')), $emHoras);

        return $normal > 0 && $ultimo['media'] > $normal * self::DESVIO ? (int) round(($ultimo['media'] / $normal - 1) * 100) : null;
    }

    /* ── páginas ── */

    public static function filtros(array $dados): array
    {
        $v = validator($dados, [
            'de'      => 'nullable|date_format:Y-m-d',
            'ate'     => 'nullable|date_format:Y-m-d',
            'empresa' => 'nullable|string|max:100',
            'q'       => 'nullable|string|max:100',
        ])->valid();

        return ['de' => $v['de'] ?? null, 'ate' => $v['ate'] ?? null, 'empresa' => trim($v['empresa'] ?? ''), 'q' => trim($v['q'] ?? '')];
    }

    /** Equipamentos de um grupo, com as médias, e o resumo por empresa dona. */
    public function grupo(string $grupo, array $f): array
    {
        $tipo    = self::GRUPOS[$grupo];
        $emHoras = $tipo === 'maquina';
        $todos   = FuelEquipamento::where('tipo', $tipo)->addSelect(['motorista' => FuelLog::ultimoMotorista()])->orderBy('matricula')->get();

        $equipamentos = $todos
            ->when($f['empresa'] !== '', fn ($c) => $c->filter(fn ($e) => DividasCombustivel::chave($e->empresa) === DividasCombustivel::chave($f['empresa'])))
            ->when($f['q'] !== '', fn ($c) => $c->filter(fn ($e) => str_contains($e->chave, FuelEquipamento::chave($f['q']))
                || collect([$e->empresa, $e->proprietario, $e->motorista])->contains(fn ($t) => str_contains(DividasCombustivel::chave($t), DividasCombustivel::chave($f['q'])))));

        $logs = FuelLog::whereIn('plate_key', FuelEquipamento::where('tipo', $tipo)->select('chave'))
            ->get(['id', 'date', 'plate_key', 'quantity', 'km', 'horimetro', 'sem_leitura', 'driver', 'destino'])->groupBy('plate_key');

        $linhas = $equipamentos->map(function ($e) use ($logs, $emHoras, $f) {
            $meus = $logs->get($e->chave, collect());
            $periodo = $meus->filter(fn ($l) => (! $f['de'] || $this->dia($l->date) >= $f['de']) && (! $f['ate'] || $this->dia($l->date) <= $f['ate']));

            return ['equipamento' => $e, 'abastecimentos' => $periodo->count(), 'abastecido' => (float) $periodo->sum('quantity'),
                'destinos' => $periodo->sortByDesc(fn ($l) => [$this->dia($l->date), $l->id])->pluck('destino')->filter()->unique(fn ($n) => DividasCombustivel::chave($n))->values()->all(),
                'motoristas' => $periodo->sortByDesc(fn ($l) => [$this->dia($l->date), $l->id])->map(fn ($l) => $this->motorista($l))->filter()->unique(fn ($n) => DividasCombustivel::chave($n))->values()->all(),
                'sem_leitura' => $periodo->whereNull($emHoras ? 'horimetro' : 'km')->count()]
                + $this->calcular($meus, $emHoras, $f['de'], $f['ate'], $e->leitura_inicial);
        })->filter(fn ($l) => $l['abastecimentos'] > 0)->values();

        // Média da empresa: total de litros ÷ total feito (não é a média das médias)
        $empresas = $linhas->groupBy(fn ($l) => DividasCombustivel::chave($l['equipamento']->empresa))->map(fn ($g) => [
            'nome'         => $g->first()['equipamento']->empresa ?: 'Sem empresa',
            'equipamentos' => $g->count(),
            'abastecido'   => $g->sum('abastecido'),
            'litros'       => $g->sum('litros'),
            'feito'        => $g->sum('feito'),
            'media'        => $this->media($g->sum('litros'), $g->sum('feito'), $emHoras),
        ])->sortBy(fn ($e) => [$e['nome'] === 'Sem empresa', -$e['abastecido']])->values();

        // Cada intervalo conta para quem abasteceu e para o destino desse abastecimento
        $intervalos = $linhas->flatMap(fn ($l) => array_map(fn ($i) => $i + ['matricula' => $l['equipamento']->matricula], $l['intervalos']));
        $por = fn (string $campo) => $intervalos->filter(fn ($i) => (string) $i[$campo] !== '')->groupBy(fn ($i) => DividasCombustivel::chave($i[$campo]))
            ->map(fn ($g) => [
                'nome'   => $g->last()[$campo],
                'vezes'  => $g->count(),
                'equipamentos' => $g->pluck('matricula')->unique()->count(),
                'litros' => $g->sum('litros'),
                'feito'  => $g->sum('feito'),
                'media'  => $this->media($g->sum('litros'), $g->sum('feito'), $emHoras),
            ])->sortByDesc('media')->values();

        // Nome escrito no abastecimento → motorista registado (com os dados e o passaporte)
        $registados = \App\Models\Motorista::porChave();
        $linhas = $linhas->map(fn ($l) => $l + ['registados' => collect($l['motoristas'])->map(fn ($n) => $registados->get(DividasCombustivel::chave($n)))->all()]);

        return [
            'porMotorista' => $por('motorista')->map(fn ($g) => $g + ['registado' => $registados->get(DividasCombustivel::chave($g['nome']))]),
            'porDestino'   => $por('destino'),
            'linhas'    => $linhas->sortBy([fn ($a, $b) => [$b['alerta'] ?? 0, $b['media'] ?? -1] <=> [$a['alerta'] ?? 0, $a['media'] ?? -1]])->values(),
            'empresas'  => $empresas,
            'total'     => ['litros' => $linhas->sum('litros'), 'feito' => $linhas->sum('feito'), 'abastecido' => $linhas->sum('abastecido'),
                'media' => $this->media($linhas->sum('litros'), $linhas->sum('feito'), $emHoras)],
            'nomes'     => $todos->pluck('empresa')->filter()->unique(fn ($n) => DividasCombustivel::chave($n))->sort()->values(),
            'emHoras'   => $emHoras,
        ];
    }

    /**
     * Médias de um motorista registado, em todos os camiões e viaturas que conduziu (todos em L/100 km).
     * Cada intervalo conta para quem abasteceu nesse dia, como na tabela "Por motorista".
     */
    public function doMotorista(\App\Models\Motorista $m, array $f): array
    {
        $chaves = $m->chaves();
        $sem = ['empresa' => '', 'q' => ''] + $f;
        $frota = collect(['camioes', 'viaturas'])->map(fn ($g) => $this->grupo($g, $sem));
        $intervalos = $frota->flatMap(fn ($g) => $g['linhas']->flatMap(fn ($l) => array_map(
            fn ($i) => $i + ['matricula' => $l['equipamento']->matricula, 'empresa' => $l['equipamento']->empresa],
            $l['intervalos'],
        )))->filter(fn ($i) => in_array(DividasCombustivel::chave($i['motorista']), $chaves, true))->sortBy('data')->values();

        $resumo = fn (Collection $g) => ['vezes' => $g->count(), 'litros' => $g->sum('litros'), 'feito' => $g->sum('feito'),
            'media' => $this->media($g->sum('litros'), $g->sum('feito'), false)];

        return $resumo($intervalos) + [
            'intervalos' => $intervalos,
            // Média de cada mês, para o gráfico (litros do mês ÷ km do mês)
            'porMes'     => $intervalos->groupBy(fn ($i) => substr($i['data'], 0, 7))->map($resumo),
            'porCamiao'  => $intervalos->groupBy('matricula')->map(fn ($g, $mat) => ['matricula' => $mat, 'empresa' => $g->first()['empresa']] + $resumo($g))
                ->sortByDesc('feito')->values(),
            // Para comparar: a média de toda a frota no mesmo período
            'frota'      => $this->media($frota->sum(fn ($g) => $g['total']['litros']), $frota->sum(fn ($g) => $g['total']['feito']), false),
        ];
    }

    /**
     * Folha do dia: cada abastecimento com a leitura anterior, a actual, o que se fez e a média, por empresa.
     * "Litros" são os do intervalo: incluem os abastecimentos sem leitura que ficaram para trás.
     */
    public function folha(string $grupo, string $data, string $empresa = ''): array
    {
        $tipo    = self::GRUPOS[$grupo];
        $emHoras = $tipo === 'maquina';
        $campo   = $emHoras ? 'horimetro' : 'km';
        $doDia   = FuelLog::whereDate('date', $data)->whereIn('plate_key', FuelEquipamento::where('tipo', $tipo)->select('chave'))->pluck('plate_key')->unique();
        $equip   = FuelEquipamento::whereIn('chave', $doDia)->get();
        $logs    = FuelLog::whereIn('plate_key', $doDia)->whereDate('date', '<=', $data)->get()->groupBy('plate_key');

        $linhas = $equip->flatMap(function ($e) use ($logs, $emHoras, $campo, $data) {
            $meus = $logs[$e->chave];
            $m    = $this->calcular($meus, $emHoras, null, null, $e->leitura_inicial);
            $int  = collect($m['intervalos'])->keyBy('log_id');
            $av   = collect($m['avisos'])->keyBy('log_id');

            return $meus->filter(fn ($l) => $this->dia($l->date) === $data)->sortBy('id')->map(function ($l) use ($e, $int, $av, $campo) {
                $i = $int->get($l->id);
                $a = $av->get($l->id);

                return [
                    'equipamento' => $e, 'log' => $l, 'destino' => $l->destino, 'motorista' => $this->motorista($l),
                    'anterior' => $i['de'] ?? $a['anterior'] ?? null, 'actual' => $l->$campo === null ? null : (float) $l->$campo,
                    'feito' => $i['feito'] ?? null, 'abastecido' => (float) $l->quantity, 'litros' => $i['litros'] ?? null, 'media' => $i['media'] ?? null,
                    'nota' => match (true) {
                        $i !== null      => abs($i['litros'] - (float) $l->quantity) > 0.01 ? 'Inclui ' . self::num($i['litros'] - (float) $l->quantity) . ' L de abastecimentos anteriores' : null,
                        $a !== null      => 'Leitura: ' . $a['erro'],
                        $l->$campo === null => 'Sem leitura' . ($l->sem_leitura ? ": {$l->sem_leitura}" : ''),
                        default          => 'Sem leitura anterior para comparar',
                    },
                ];
            });
        });

        $empresas = $linhas->groupBy(fn ($l) => DividasCombustivel::chave($l['equipamento']->empresa))
            ->when($empresa !== '', fn ($c) => $c->filter(fn ($g, $k) => $k === DividasCombustivel::chave($empresa)))
            ->map(fn ($g) => [
                'nome'       => $g->first()['equipamento']->empresa ?: 'Sem empresa',
                'linhas'     => $g->sortBy(fn ($l) => [$l['equipamento']->matricula, $l['log']->id])->values(),
                'feito'      => $g->sum('feito'),
                'abastecido' => $g->sum('abastecido'),
                'litros'     => $g->sum('litros'),
                'media'      => $this->media((float) $g->sum('litros'), (float) $g->sum('feito'), $emHoras),
            ])->sortBy('nome')->values();

        return ['empresas' => $empresas, 'emHoras' => $emHoras,
            'nomes' => FuelEquipamento::where('tipo', $tipo)->whereNotNull('empresa')->pluck('empresa')->unique(fn ($n) => DividasCombustivel::chave($n))->sort()->values()];
    }

    /** Muda quando há um abastecimento novo, corrigido ou eliminado, ou um equipamento reclassificado. */
    public static function sinal(): string
    {
        return md5(json_encode([
            // updated_at só tem segundos: as somas apanham duas mudanças no mesmo segundo
            FuelLog::selectRaw('COUNT(*) n, MAX(id) i, MAX(updated_at) u, SUM(quantity) q, SUM(km) k, SUM(horimetro) h, COUNT(destino) d')->toBase()->first(),
            FuelEquipamento::orderBy('id')->toBase()->get(['id', 'tipo', 'empresa', 'proprietario', 'leitura_inicial']),
        ]));
    }

    /* ── logo a seguir ao abastecimento ── */

    /** Frase com a média já actualizada, para quem acabou de abastecer. */
    public function depoisDe(FuelLog $log, FuelEquipamento $e): string
    {
        if ($e->tipo === null) {
            return "{$e->matricula} está por classificar (camião, viatura ou máquina): ainda não conta para as médias.";
        }
        $horas = $e->emHoras();
        $m     = $this->calcular(FuelLog::where('plate_key', $e->chave)->get(['id', 'date', 'quantity', 'km', 'horimetro']), $horas, null, null, $e->leitura_inicial);

        foreach ($m['avisos'] as $a) {
            if ($a['log_id'] === $log->id) {
                return "Atenção: a leitura de {$e->matricula} é " . ($a['erro'] === 'salto demasiado grande' ? 'um ' : '') . $a['erro']
                    . ' (antes ' . self::num($a['anterior']) . ', agora ' . self::num($a['leitura']) . '). Confirme e corrija: este intervalo não conta para a média.';
            }
        }
        if ($m['media'] === null) {
            return "{$e->matricula}: ainda sem média. É preciso outra leitura de " . ($horas ? 'horímetro' : 'km') . '.';
        }

        $un   = self::unidade($horas);
        $este = collect($m['intervalos'])->firstWhere('log_id', $log->id);

        return "Média de {$e->matricula}: " . self::med($m['media']) . " $un"
            . ($este ? ' (este abastecimento: ' . self::med($este['media']) . " $un)" : '') . '.'
            . ($este && $m['alerta'] && end($m['intervalos'])['log_id'] === $log->id ? " Gastou mais {$m['alerta']}% do que o normal." : '');
    }

    public static function unidade(bool $emHoras): string
    {
        return $emHoras ? 'L/h' : 'L/100 km';
    }

    /** Médias: sempre duas casas. */
    public static function med(?float $n): string
    {
        return $n === null ? '—' : number_format($n, 2, ',', '.');
    }

    public static function num(?float $n, int $casas = 1): string
    {
        return $n === null ? '—' : number_format($n, abs($n - round($n)) < 0.05 ? 0 : $casas, ',', '.');
    }

    private function motorista(FuelLog $log): ?string
    {
        $nome = trim((string) $log->driver);

        return in_array($nome, FuelLog::SEM_MOTORISTA, true) ? null : $nome;
    }

    private function dia($data): string
    {
        return substr((string) $data, 0, 10);
    }
}
