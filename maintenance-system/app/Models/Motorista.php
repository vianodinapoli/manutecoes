<?php

namespace App\Models;

use App\Services\DividasCombustivel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Motorista registado. Liga-se às médias pelo nome escrito em cada abastecimento:
 * "João Mavie", "joão  mavie" e qualquer dos "outros nomes" contam como ele.
 */
class Motorista extends Model
{
    protected $fillable = [
        'nome', 'chave', 'outros_nomes', 'empresa', 'telefone', 'nacionalidade', 'passaporte_numero',
        'passaporte_validade', 'carta_conducao', 'carta_validade', 'passaporte_path', 'passaporte_mime', 'notas', 'alterado_por',
    ];

    protected $casts = ['outros_nomes' => 'array', 'passaporte_validade' => 'date', 'carta_validade' => 'date'];

    protected static function booted(): void
    {
        static::saving(fn (self $m) => $m->chave = DividasCombustivel::chave($m->nome));
    }

    /** Todas as formas do nome, já normalizadas. */
    public function chaves(): array
    {
        return collect([$this->nome, ...($this->outros_nomes ?? [])])
            ->map(fn ($n) => DividasCombustivel::chave($n))->filter()->unique()->values()->all();
    }

    /** Nome escrito no abastecimento (normalizado) → motorista registado. */
    public static function porChave(): Collection
    {
        return self::orderBy('nome')->get()->flatMap(fn (self $m) => collect($m->chaves())->mapWithKeys(fn ($k) => [$k => $m]));
    }

    public function passaporteExpirado(): bool
    {
        return $this->passaporte_validade !== null && $this->passaporte_validade->isPast();
    }

    /** Foto pequena (JPEG em base64) para pôr no PDF; null sem foto ou se não der para ler. */
    public function fotoParaPdf(int $lado = 260): ?string
    {
        $disco = \Illuminate\Support\Facades\Storage::disk('local');
        if (! $this->foto_path || ! $disco->exists($this->foto_path) || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring($disco->get($this->foto_path));
        if (! $img) {
            return null;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $k   = min(1, $lado / max($w, $h));
        $pq  = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagefill($pq, 0, 0, imagecolorallocate($pq, 255, 255, 255));
        imagecopyresampled($pq, $img, 0, 0, 0, 0, imagesx($pq), imagesy($pq), $w, $h);
        ob_start();
        imagejpeg($pq, null, 82);

        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }

    /** "João Mavie" → "JM": no lugar da foto, quando não há. */
    public function iniciais(): string
    {
        return self::iniciaisDe($this->nome);
    }

    public static function iniciaisDe(?string $nome): string
    {
        $p = preg_split('/\s+/u', trim((string) $nome), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return mb_strtoupper(mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    }

    /** Cor do círculo das iniciais: sempre a mesma para o mesmo nome (igual à da janela de registo). */
    public const CORES = ['#1a56db', '#0e9f6e', '#d97706', '#7c3aed', '#db2777', '#0891b2', '#475569', '#dc2626'];

    public static function corDe(?string $nome): string
    {
        $h = 0;
        foreach (mb_str_split(mb_strtolower((string) $nome)) as $c) {
            $h = ($h * 31 + mb_ord($c)) % 4294967296;
        }

        return self::CORES[$h % count(self::CORES)];
    }

    public function cor(): string
    {
        return self::corDe($this->nome);
    }

    public function cartaExpirada(): bool
    {
        return $this->carta_validade !== null && $this->carta_validade->isPast();
    }

    public function passaporteImagem(): bool
    {
        return str_starts_with((string) $this->passaporte_mime, 'image/');
    }
}
