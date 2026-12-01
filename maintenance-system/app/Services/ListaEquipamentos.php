<?php

namespace App\Services;

use App\Models\FuelEquipamento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

/**
 * Lista de camiões, viaturas e máquinas em Excel: de quem é cada um.
 * Primeiro compara-se com o que existe; só depois de confirmar é que se grava.
 * Uma célula vazia não apaga o que já se sabe.
 */
class ListaEquipamentos
{
    public const MAX_LINHAS = 5000;

    private const COLUNAS = [
        'matricula'    => ['matricula', 'matriculaid', 'matriculaouid', 'placa', 'id', 'camiao', 'viatura', 'equipamento', 'numerointerno'],
        'tipo'         => ['tipo', 'tipodeequipamento'],
        'empresa'      => ['empresa', 'empresadona', 'transportadora', 'companhia'],
        // "Motorista" só serve se não houver coluna de proprietário
        'proprietario' => ['proprietario', 'proprietariodocamiao', 'nomedoproprietario', 'dono', 'responsavel', 'motorista', 'nomedomotorista', 'driver'],
        // Km ou horímetro antes do primeiro abastecimento
        'leitura_inicial' => ['leiturainicial', 'kminicial', 'kmsinicial', 'kmanterior', 'kmsanterior', 'horimetroinicial', 'horimetroanterior'],
    ];

    private const LIMITES = ['matricula' => 50, 'empresa' => 100, 'proprietario' => 100];

    /** Lê o ficheiro e diz o que mudaria. Não grava nada. */
    public function comparar(string $ficheiro, ?string $tipoPorOmissao): array
    {
        $linhas = $this->ler($ficheiro);
        $actuais = FuelEquipamento::all()->keyBy('chave');
        $r = ['novos' => [], 'mudam' => [], 'iguais' => 0, 'erros' => []];
        $vistos = [];

        foreach ($linhas as $n => $d) {
            if (($erro = $this->erro($d)) !== null) {
                $r['erros'][] = ['linha' => $n, 'matricula' => $d['matricula'] ?? '', 'erro' => $erro];
                continue;
            }
            $chave = FuelEquipamento::chave($d['matricula']);
            $tipo  = $this->tipo($d['tipo'] ?? '');
            if (isset($vistos[$chave])) {
                $r['erros'][] = ['linha' => $n, 'matricula' => $d['matricula'], 'erro' => "Repetida: já está na linha {$vistos[$chave]}."];
                continue;
            }
            $vistos[$chave] = $n;

            $novo = array_filter(['tipo' => $tipo, 'empresa' => $d['empresa'] ?? '', 'proprietario' => $d['proprietario'] ?? '', 'leitura_inicial' => $this->numero($d['leitura_inicial'] ?? '')], fn ($v) => $v !== null && $v !== '');
            $e = $actuais->get($chave);

            if (! $e) {
                $r['novos'][] = ['chave' => $chave, 'matricula' => mb_strtoupper($d['matricula']), 'dados' => $novo + array_filter(['tipo' => $tipoPorOmissao])];
                continue;
            }
            // O tipo escolhido no ecrã só serve para quem ainda não tem nenhum
            $novo += $e->tipo === null ? array_filter(['tipo' => $tipoPorOmissao]) : [];
            $muda = array_filter($novo, fn ($v, $c) => $c === 'leitura_inicial' ? $v !== $e->$c : $v !== (string) $e->$c, ARRAY_FILTER_USE_BOTH);
            if ($muda) {
                $r['mudam'][] = ['chave' => $chave, 'matricula' => $e->matricula, 'dados' => $muda, 'antes' => $e->only(array_keys($muda))];
            } else {
                $r['iguais']++;
            }
        }

        return $r;
    }

    /** Grava o que foi mostrado. */
    public function gravar(array $comparacao, string $quem): int
    {
        return DB::transaction(function () use ($comparacao, $quem) {
            foreach ([...$comparacao['novos'], ...$comparacao['mudam']] as $l) {
                FuelEquipamento::createOrFirst(['chave' => $l['chave']], ['matricula' => $l['matricula']])
                    ->fill($l['dados'] + ['alterado_por' => $quem])->save();
            }

            return count($comparacao['novos']) + count($comparacao['mudam']);
        });
    }

    /* ── leitura do ficheiro ── */

    /** [nº da linha => ['matricula' => …, 'tipo' => …, 'empresa' => …, 'proprietario' => …]] */
    private function ler(string $ficheiro): array
    {
        try {
            $tipo  = IOFactory::identify($ficheiro, [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_CSV]);
            $leitor = IOFactory::createReader($tipo);
            $leitor->setReadDataOnly(true);
            $folha = $leitor->load($ficheiro)->getSheet(0);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['ficheiro' => 'Não foi possível ler o ficheiro. Guarde-o como Excel (.xlsx) e tente de novo.']);
        }

        $ultima = $folha->getHighestDataRow();
        if ($ultima > self::MAX_LINHAS + 10) {
            throw ValidationException::withMessages(['ficheiro' => 'A lista tem linhas a mais (máximo ' . number_format(self::MAX_LINHAS, 0, ',', '.') . ').']);
        }

        $colunas = null;
        $linhas = [];
        foreach ($folha->getRowIterator(1, max(1, $ultima)) as $n => $linha) {
            $valores = [];
            foreach ($linha->getCellIterator('A', 'Z') as $col => $celula) {
                $valores[$col] = $this->texto($celula);
            }
            if ($colunas === null) {
                $colunas = $n <= 10 ? $this->cabecalho($valores) : null;
                continue;
            }
            $d = array_map(fn ($col) => $valores[$col] ?? '', $colunas);
            if (implode('', $d) !== '') {
                $linhas[$n] = $d;
            }
        }

        if ($colunas === null) {
            throw ValidationException::withMessages(['ficheiro' => 'Não encontrei a coluna “Matrícula”. A primeira linha deve ter os títulos: Matrícula, Tipo, Empresa, Proprietário, Leitura inicial.']);
        }
        if (! array_diff_key($colunas, ['matricula' => 1])) {
            throw ValidationException::withMessages(['ficheiro' => 'A lista só tem matrículas. Junte pelo menos uma destas colunas: Empresa, Proprietário, Tipo ou Leitura inicial.']);
        }
        if (! $linhas) {
            throw ValidationException::withMessages(['ficheiro' => 'A lista não tem nenhuma matrícula.']);
        }

        return $linhas;
    }

    private function cabecalho(array $valores): ?array
    {
        $titulos = array_map(fn ($v) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($v))), $valores);
        $colunas = [];
        foreach (self::COLUNAS as $campo => $nomes) {
            foreach ($nomes as $nome) {
                if (($col = array_search($nome, $titulos, true)) !== false && ! in_array($col, $colunas, true)) {
                    $colunas[$campo] = $col;
                    break;
                }
            }
        }

        return isset($colunas['matricula']) ? $colunas : null;
    }

    private function texto(Cell $c): string
    {
        // Fórmulas: o valor que o Excel guardou, sem as voltar a calcular aqui
        $v = $c->isFormula() ? $c->getOldCalculatedValue() : $c->getValue();
        $v = $v instanceof RichText ? $v->getPlainText() : $v;

        return trim(preg_replace('/\s+/u', ' ', (string) (is_float($v) && floor($v) === $v ? (int) $v : $v)));
    }

    private function erro(array $d): ?string
    {
        if (($d['matricula'] ?? '') === '') {
            return 'Falta a matrícula.';
        }
        foreach (self::LIMITES as $campo => $max) {
            if (mb_strlen($d[$campo] ?? '') > $max) {
                return "Texto demasiado comprido em “{$campo}” (máximo $max letras).";
            }
        }

        if (($d['leitura_inicial'] ?? '') !== '' && $this->numero($d['leitura_inicial']) === null) {
            return "Leitura inicial inválida: “{$d['leitura_inicial']}”.";
        }

        return ($d['tipo'] ?? '') !== '' && $this->tipo($d['tipo']) === null ? "Tipo desconhecido: “{$d['tipo']}”. Use Camião, Viatura ou Máquina." : null;
    }

    /** "39 157", "39.157" e "39157,5" são números válidos. */
    private function numero(string $v): ?float
    {
        $v = str_replace(' ', '', $v);
        $v = preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v) ? str_replace('.', '', $v) : $v;
        $v = str_replace(',', '.', $v);

        return is_numeric($v) && $v >= 0 && $v < 1e8 ? round((float) $v, 1) : null;
    }

    private function tipo(string $texto): ?string
    {
        $t = Str::lower(Str::ascii(trim($texto)));

        return match (true) {
            in_array($t, ['camiao', 'camioes', 'caminhao', 'truck'], true) => 'camiao',
            in_array($t, ['viatura', 'viaturas', 'carro', 'carrinha'], true) => 'viatura',
            in_array($t, ['maquina', 'maquinas', 'equipamento'], true) => 'maquina',
            default => null,
        };
    }
}
