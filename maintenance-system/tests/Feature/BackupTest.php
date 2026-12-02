<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BackupBaseDados;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Usa uma base em ficheiro (as outras usam memória): é o que se descarrega e repõe. */
class BackupTest extends TestCase
{
    private string $dir;
    private User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/backup-teste-' . bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->dir);
        touch($base = $this->dir . '/database.sqlite');
        config(['database.connections.sqlite.database' => $base]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);
        app()->useStoragePath($this->dir . '/storage');
        Role::findOrCreate('super-admin', 'web');
        $this->sa = User::factory()->create(['name' => 'Admin'])->assignRole('super-admin');
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function descarregar(): string
    {
        $r = $this->actingAs($this->sa)->get('/admin/backup/download')->assertOk();
        $f = $this->dir . '/descarregado.sqlite';
        copy($r->baseResponse->getFile()->getPathname(), $f);

        return $f;
    }

    private function repor(string $f, string $nome = 'backup.sqlite')
    {
        return $this->actingAs($this->sa)->post('/admin/backup/restore', ['backup_file' => new UploadedFile($f, $nome, null, null, true)]);
    }

    public function test_descarregar_e_repor_uma_copia_feita_pelo_sistema(): void
    {
        $f = $this->descarregar();
        $this->assertSame("SQLite format 3\0", file_get_contents($f, false, null, 0, 16));

        User::factory()->create(['name' => 'Depois da cópia']);
        $this->assertSame(2, User::count());

        $this->repor($f)->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertGuest();
        $this->assertSame(['Admin'], User::pluck('name')->all());   // voltou ao que estava na cópia
        $this->assertCount(1, glob($this->dir . '/storage/app/backups/antes_de_repor_*.sqlite')); // a de antes ficou guardada
        $this->assertSame([], glob($this->dir . '/.repor_*'));
    }

    public function test_copia_antiga_e_actualizada_para_esta_versao(): void
    {
        $f = $this->descarregar();
        $pdo = new \PDO('sqlite:' . $f);
        $pdo->exec('DROP TABLE lembretes');
        $pdo->exec("DELETE FROM migrations WHERE migration LIKE '%create_lembretes_table'");
        $pdo = null;

        $this->repor($f, 'antiga.db')->assertRedirect(route('login'));
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('lembretes'));
    }

    public function test_ficheiros_errados_nao_tocam_na_base(): void
    {
        User::factory()->create(['name' => 'Fica']);
        $texto = $this->dir . '/x.sqlite';
        file_put_contents($texto, 'nada disto');
        $this->repor($texto)->assertSessionHasErrors(['backup_file' => 'Este ficheiro não é uma cópia da base de dados (SQLite).']);

        $outra = $this->dir . '/outra.sqlite';
        (new \PDO('sqlite:' . $outra))->exec('CREATE TABLE coisas (id INTEGER)');
        $this->repor($outra)->assertSessionHasErrors(['backup_file' => 'Esta base de dados não é desta aplicação.']);

        $this->assertSame(['Admin', 'Fica'], User::orderBy('id')->pluck('name')->all());
        $this->assertSame([], glob($this->dir . '/storage/app/backups/antes_de_repor_*.sqlite'));
        $this->actingAs($this->sa)->post('/admin/backup/restore')->assertSessionHasErrors('backup_file');
    }

    public function test_copia_diaria_uma_vez_por_dia_e_lista_na_pagina(): void
    {
        $b = app(BackupBaseDados::class);
        $this->assertNotNull($f = $b->diaria());
        $this->assertNull($b->diaria());
        $nome = basename($f);

        // as de mais de 14 dias apagam-se
        touch($velha = $this->dir . '/storage/app/backups/diario_2020-01-01_080000.sqlite', now()->subDays(20)->getTimestamp());
        $b->limpar();
        $this->assertFileDoesNotExist($velha);

        $this->actingAs($this->sa)->get('/admin/backup')->assertOk()->assertSee($nome)->assertSee('Cópias guardadas no servidor');
        $this->get("/admin/backup/copias/$nome")->assertOk();
        $this->get('/admin/backup/copias/..%2F..%2F.env')->assertNotFound();
        $this->get('/admin/backup/copias/nao-existe.sqlite')->assertNotFound();

        $this->actingAs(User::factory()->create())->get('/admin/backup')->assertForbidden();
        $this->get("/admin/backup/copias/$nome")->assertForbidden();
        $this->get('/admin/backup/download')->assertForbidden();
    }
}
