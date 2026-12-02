<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BackupBaseDados;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    public function __construct(private BackupBaseDados $backup) {}

    public function index()
    {
        $base = $this->backup->caminho();

        return view('admin.backup.index', [
            'nome'    => basename($base),
            'tamanho' => file_exists($base) ? filesize($base) : null,
            'copias'  => $this->backup->lista(),
            'dias'    => BackupBaseDados::GUARDAR_DIAS,
        ]);
    }

    /** Cópia fiel de agora (mesmo com alguém a gravar). */
    public function download()
    {
        $nome = 'backup_fem_' . now(BackupBaseDados::TZ)->format('Y-m-d_H-i-s') . '.sqlite';
        $f = $this->backup->copiar(sys_get_temp_dir() . '/' . $nome);

        return response()->download($f, $nome, ['Content-Type' => 'application/octet-stream'])->deleteFileAfterSend();
    }

    /** Uma das cópias guardadas no servidor. */
    public function ficheiro(string $nome)
    {
        $f = $this->backup->ficheiro($nome);
        abort_unless($f, 404);

        return response()->download($f, $nome, ['Content-Type' => 'application/octet-stream']);
    }

    public function restore(Request $request)
    {
        $request->validate(['backup_file' => 'required|file|max:204800'], [
            'backup_file.required' => 'Escolha o ficheiro da cópia.',
            'backup_file.max'      => 'O ficheiro não pode passar de 200 MB.',
        ]);

        $antes = $this->backup->repor($request->file('backup_file'));

        // Os utilizadores podem ser outros: entra-se de novo
        auth()->guard('web')->logout();
        $request->session()->invalidate();

        return redirect()->route('login')->with('status', "Base de dados reposta. A anterior ficou guardada como {$antes}. Entre de novo.");
    }
}
