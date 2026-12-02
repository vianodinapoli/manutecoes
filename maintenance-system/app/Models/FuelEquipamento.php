<?php

namespace App\Models;

use App\Services\DividasCombustivel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Camião, viatura ou máquina que abastece. Cria-se sozinho no primeiro abastecimento. */
class FuelEquipamento extends Model
{
    public const TIPOS = ['camiao' => 'Camião', 'viatura' => 'Viatura', 'maquina' => 'Máquina'];

    protected $table = 'fuel_equipamentos';

    protected $fillable = ['chave', 'matricula', 'tipo', 'empresa', 'proprietario', 'leitura_inicial', 'alterado_por'];

    protected $casts = ['leitura_inicial' => 'float'];

    /** "AAB 006 TT", "aab-006-tt" e "AAB006TT" são o mesmo equipamento. */
    public static function chave(?string $matricula): string
    {
        $k = preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii((string) $matricula)));

        return $k !== '' ? $k : mb_strtoupper(trim((string) $matricula));
    }

    /** Máquinas medem-se em horas; o resto em km. */
    public function emHoras(): bool
    {
        return $this->tipo === 'maquina';
    }

    /**
     * Equipamento deste abastecimento. Só preenche o que ainda não se sabe: mudar o tipo
     * ou a empresa de um que já existe faz-se na página das médias.
     */
    public static function garantir(FuelLog $log, ?string $tipo = null): self
    {
        $chave   = self::chave($log->plate);
        $empresa = in_array(DividasCombustivel::chave($log->company), ['', 'n/a'], true) ? null : trim($log->company);
        $e       = self::createOrFirst(['chave' => $chave], ['matricula' => mb_strtoupper(trim($log->plate))]);

        $e->tipo    ??= $tipo;
        $e->empresa ??= $empresa;
        if ($e->tipo === null) {
            $e->fill(self::sugerir($chave, $log->horimetro !== null, $e->empresa));
        }
        if ($e->isDirty()) {
            $e->save();
        }

        return $e;
    }

    /** O que os outros módulos sabem desta matrícula. */
    private static function sugerir(string $chave, bool $horimetro, ?string $empresa): array
    {
        $existe = fn (string $tabela, string $coluna) => Schema::hasTable($tabela)
            ? DB::table($tabela)->whereRaw("REPLACE(REPLACE(REPLACE(UPPER($coluna), ' ', ''), '-', ''), '.', '') = ?", [$chave])
            : null;

        if ($existe('viaturas', 'matricula')?->exists()) {
            return ['tipo' => 'viatura'];
        }
        if ($existe('machines', 'matricula')?->exists() || $existe('machines', 'numero_interno')?->exists()) {
            return ['tipo' => 'maquina'];
        }
        if ($camiao = $existe('descargas', 'matricula')?->latest('id')->first(['transportadora'])) {
            return ['tipo' => 'camiao', 'empresa' => $empresa ?? (trim((string) $camiao->transportadora) ?: null)];
        }

        return $horimetro ? ['tipo' => 'maquina'] : [];
    }

    /** Para os formulários: ao escrever a matrícula, preenche-se o resto com o que se sabe dela. */
    public static function paraFormularios(): Collection
    {
        // De cada coisa, o valor do abastecimento mais recente que a tenha (na leitura, não a maior: pode ser um engano).
        // Uma consulta por coisa, só com a última linha de cada matrícula: não se lê o histórico todo.
        $ultimo = function (string $coluna, ?callable $filtro = null) {
            $q = DB::table('fuel_logs')->whereNotNull('plate_key')->whereNotNull($coluna)
                ->selectRaw("plate_key, $coluna AS v, ROW_NUMBER() OVER (PARTITION BY plate_key ORDER BY date DESC, id DESC) AS n");
            if ($filtro) {
                $filtro($q);
            }

            return DB::query()->fromSub($q, 'u')->where('n', 1)->pluck('v', 'plate_key');
        };
        $km        = $ultimo('km');
        $horimetro = $ultimo('horimetro');
        $destino   = $ultimo('destino', fn ($q) => $q->where('destino', '!=', ''));
        $motorista = $ultimo('driver', fn ($q) => $q->whereNotIn('driver', FuelLog::SEM_MOTORISTA));
        $empresa   = $ultimo('company', fn ($q) => $q->whereRaw("LOWER(TRIM(company)) NOT IN ('', 'n/a')"));
        $ultimos = [];
        foreach ([$km, $horimetro, $destino, $motorista, $empresa] as $i => $valores) {
            foreach ($valores as $chave => $v) {
                $ultimos[$chave][['km', 'horimetro', 'destino', 'motorista', 'empresa'][$i]] = is_string($v) ? trim($v) : $v;
            }
        }

        return self::orderBy('matricula')->get()->map(function ($e) use ($ultimos) {
            $u = $ultimos[$e->chave] ?? [];

            return [
                'chave'     => $e->chave,
                'matricula' => $e->matricula,
                'tipo'      => $e->tipo,
                // Quem levou o combustível da última vez; se ainda não abasteceu, a empresa dona
                'empresa'   => $u['empresa'] ?? $e->empresa,
                'motorista' => $u['motorista'] ?? null,
                'destino'   => $u['destino'] ?? null,
                'km'        => isset($u['km']) ? (float) $u['km'] : ($e->emHoras() ? null : $e->leitura_inicial),
                'horimetro' => isset($u['horimetro']) ? (float) $u['horimetro'] : ($e->emHoras() ? $e->leitura_inicial : null),
            ];
        });
    }
}
