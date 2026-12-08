<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pessoa com cartão de acesso (motorista ou trabalhador) de uma empresa. */
class PresencaPessoa extends Model
{
    protected $table = 'presenca_pessoas';

    public const TIPOS = ['trabalhador' => 'Trabalhador', 'motorista' => 'Motorista'];

    protected $fillable = [
        'empresa_id', 'tipo', 'nome', 'funcao', 'telefone', 'foto_path', 'motorista_id', 'viatura_id',
        'hora_entrada', 'hora_saida', 'cartao_codigo', 'cartao_token', 'activo', 'notas',
    ];

    protected $casts = ['activo' => 'boolean'];

    public static function novoToken(): string
    {
        do {
            $t = Str::random(32);
        } while (self::where('cartao_token', $t)->exists());

        return $t;
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(PresencaEmpresa::class, 'empresa_id');
    }

    public function motorista(): BelongsTo
    {
        return $this->belongsTo(Motorista::class);
    }

    public function viatura(): BelongsTo
    {
        return $this->belongsTo(FuelEquipamento::class, 'viatura_id');
    }

    public function registos(): HasMany
    {
        return $this->hasMany(PresencaRegisto::class, 'pessoa_id');
    }

    public function ausencias(): HasMany
    {
        return $this->hasMany(PresencaAusencia::class, 'pessoa_id');
    }

    public function bafometros(): HasMany
    {
        return $this->hasMany(PresencaBafometro::class, 'pessoa_id');
    }

    /** Hora de entrada que vale para esta pessoa ("07:30"). */
    public function horaEntrada(): string
    {
        return $this->hora_entrada ?: ($this->empresa->hora_entrada ?? '07:30');
    }

    public function horaSaida(?Carbon $dia = null): ?string
    {
        if ($dia && $dia->isSaturday()) {
            return $this->empresa->sabado_saida;
        }

        return $this->hora_saida ?: ($this->empresa->hora_saida ?? '17:00');
    }

    /** Dia de trabalho? Domingo não; sábado só se a empresa tiver hora de saída ao sábado. */
    public function trabalhaEm(Carbon $dia): bool
    {
        if ($dia->isSunday()) {
            return false;
        }

        return ! $dia->isSaturday() || (bool) ($this->empresa->sabado_saida ?? null);
    }

    public function fotoUrl(): ?string
    {
        return $this->foto_path ? route('presencas.pessoas.foto', $this) . '?v=' . substr(md5($this->foto_path), 0, 6) : null;
    }

    /** Foto em data-URI (JPEG pequeno) para o PDF; null sem foto. */
    public function fotoDataUri(int $lado = 240): ?string
    {
        $disco = Storage::disk('local');
        if (! $this->foto_path || ! $disco->exists($this->foto_path) || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring($disco->get($this->foto_path));
        if (! $img) {
            return null;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $k  = min(1, $lado / max($w, $h));
        $pq = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagefill($pq, 0, 0, imagecolorallocate($pq, 255, 255, 255));
        imagecopyresampled($pq, $img, 0, 0, 0, 0, imagesx($pq), imagesy($pq), $w, $h);
        ob_start();
        imagejpeg($pq, null, 82);

        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }
}
