<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PDO;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Cópias da base de dados (SQLite): descarregar, repor e uma cópia automática por dia.
 * As cópias são fiéis mesmo com alguém a gravar (VACUUM INTO) e ficam em storage/app/backups.
 */
class BackupBaseDados
{
    public const GUARDAR_DIAS = 14;
    public const TZ = 'Africa/Maputo';

    /** Tabelas que uma base desta aplicação tem de ter. */
    private const TABELAS = ['users', 'migrations', 'permissions'];

    public function caminho(): string
    {
        $p = (string) config('database.connections.sqlite.database');

        return file_exists($p) ? $p : database_path(basename($p));
    }

    public function pasta(): string
    {
        File::ensureDirectoryExists($d = storage_path('app/backups'));

        return $d;
    }

    /** Cópia fiel da base, neste momento. */
    public function copiar(string $destino): string
    {
        if (file_exists($destino)) {
            unlink($destino);
        }
        DB::connection('sqlite')->statement('VACUUM INTO ' . DB::connection('sqlite')->getPdo()->quote($destino));

        return $destino;
    }

    /** Uma por dia, na primeira utilização do sistema; guardam-se as dos últimos 14 dias. */
    public function diaria(): ?string
    {
        $hoje = now(self::TZ);
        if (DB::table('lembretes')->insertOrIgnore(['chave' => 'backup:' . $hoje->toDateString(), 'enviado_em' => now()]) === 0) {
            return null;
        }
        $f = $this->copiar($this->pasta() . '/diario_' . $hoje->format('Y-m-d_His') . '.sqlite');
        $this->limpar();

        return $f;
    }

    /** Apaga as cópias com mais de 14 dias (as de antes de repor ficam até alguém as apagar). */
    public function limpar(): void
    {
        foreach (glob($this->pasta() . '/diario_*.sqlite') ?: [] as $f) {
            if (filemtime($f) < now()->subDays(self::GUARDAR_DIAS)->getTimestamp()) {
                @unlink($f);
            }
        }
    }

    /** [['nome', 'tamanho', 'em']], as mais recentes primeiro. */
    public function lista(): array
    {
        $l = array_map(fn ($f) => ['nome' => basename($f), 'tamanho' => filesize($f), 'em' => filemtime($f)], glob($this->pasta() . '/*.sqlite') ?: []);
        usort($l, fn ($a, $b) => $b['em'] <=> $a['em']);

        return $l;
    }

    /** Caminho de uma cópia guardada, só se o nome for de uma delas (nada de "../"). */
    public function ficheiro(string $nome): ?string
    {
        $f = $this->pasta() . '/' . basename($nome);

        return preg_match('/^[\w.-]+\.sqlite$/', $nome) && is_file($f) ? $f : null;
    }

    /** Confirma que o ficheiro é uma base SQLite sã desta aplicação. Não mexe em nada. */
    public function validar(string $ficheiro): void
    {
        $erro = fn ($m) => throw ValidationException::withMessages(['backup_file' => $m]);
        $cabeca = (string) @file_get_contents($ficheiro, false, null, 0, 16);
        if ($cabeca !== "SQLite format 3\0") {
            $erro('Este ficheiro não é uma cópia da base de dados (SQLite).');
        }
        try {
            $pdo = new PDO('sqlite:' . $ficheiro, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                $erro('A cópia está danificada.');
            }
            $tabelas = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff(self::TABELAS, $tabelas)) {
                $erro('Esta base de dados não é desta aplicação.');
            }
            if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
                $erro('A cópia não tem utilizadores: ninguém conseguiria entrar.');
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            $erro('Não foi possível abrir a cópia.');
        } finally {
            $pdo = null;
        }
    }

    /**
     * Substitui a base pela cópia. Guarda antes a actual; se algo falhar, volta a ela.
     * No fim actualiza a cópia para esta versão (migrate), para não faltarem tabelas novas.
     */
    public function repor(UploadedFile $copia): string
    {
        $base = $this->caminho();
        $temp = dirname($base) . '/.repor_' . bin2hex(random_bytes(4)) . '.sqlite';
        $copia->move(dirname($temp), basename($temp));

        try {
            $this->validar($temp);
            $antes = $this->copiar($this->pasta() . '/antes_de_repor_' . now(self::TZ)->format('Y-m-d_His') . '.sqlite');
        } catch (Throwable $e) {
            @unlink($temp);
            throw $e;
        }

        // A base tem de estar fechada para se trocar o ficheiro (no Windows é obrigatório)
        DB::purge('sqlite');
        try {
            $this->trocar($temp, $base);
            DB::reconnect('sqlite');
            Artisan::call('migrate', ['--force' => true]);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (Throwable $e) {
            DB::purge('sqlite');
            @copy($antes, $base);
            DB::reconnect('sqlite');
            report($e);
            throw ValidationException::withMessages(['backup_file' => 'Não foi possível repor: a base anterior foi mantida. (' . mb_substr($e->getMessage(), 0, 150) . ')']);
        } finally {
            @unlink($temp);
        }

        return basename($antes);
    }

    private function trocar(string $de, string $para): void
    {
        // Em modo WAL, passa para o ficheiro principal o que ainda está no -wal da base antiga
        try {
            $pdo = new PDO('sqlite:' . $para);
            $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (Throwable) {
        } finally {
            $pdo = null;
        }
        if (! @rename($de, $para) && ! @copy($de, $para)) {
            throw new \RuntimeException('o ficheiro da base de dados está em uso.');
        }
        // Registos pendentes da base antiga estragariam a nova
        foreach (['-journal', '-wal', '-shm'] as $sufixo) {
            @unlink($para . $sufixo);
        }
    }
}
