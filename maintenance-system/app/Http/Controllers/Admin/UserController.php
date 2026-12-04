<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\BoasVindas;
use App\Models\User;
use App\Services\NotificacoesPush;
use App\Support\Paginas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class UserController extends Controller
{
    /** Cargos que vêem todas as páginas: as páginas marcadas não contam. */
    private const VEEM_TUDO = ['super-admin', 'gestor'];

    /** Avisos fixos: só para o gestor. */
    private function avisos(Request $request): ?array
    {
        return $request->role === 'gestor' ? array_values(array_unique($request->input('avisos_sempre', []))) : null;
    }

    public function index()
    {
        $users = User::with('roles', 'permissions')->orderBy('name')->get();
        $roles = Role::orderBy('name')->get();

        return view('admin.users.index', [
            'users'   => $users,
            'roles'   => $roles,
            'modulos' => Paginas::todas(),
            'grupos'  => Paginas::GRUPOS,
            'tiposAvisos' => NotificacoesPush::TIPOS,
            'emailActivo' => self::emailActivo(),
            'nomesCargos' => ['super-admin' => 'Super Admin', 'admin' => 'Administrador (poderes totais nas páginas marcadas)', 'gestor' => 'Gestor (vê tudo)', 'visita' => 'Visita (só ver)', 'utilizador' => 'Utilizador'],
        ]);
    }

    public function store(Request $request)
{
    $request->validate([
        'name'         => 'required|string|max:255',
        'email'        => 'required|email|unique:users,email',
        // Com o email de boas-vindas a pessoa cria a sua própria palavra-passe: aqui é opcional
        'password'     => ($request->boolean('enviar_email') ? 'nullable' : 'required') . '|string|min:8|confirmed',
        'role'         => 'required|string|exists:roles,name',
        'departamento' => 'nullable|string|max:255',
        'funcao'       => 'nullable|string|max:255',
        'avisos_sempre'   => 'nullable|array',
        'avisos_sempre.*' => 'string|in:' . implode(',', array_keys(NotificacoesPush::TIPOS)),
    ], [
        'password.required'  => 'Escreva uma palavra-passe, ou marque "Enviar email de boas-vindas" para a pessoa criar a sua.',
        'password.min'       => 'A palavra-passe tem de ter pelo menos 8 caracteres.',
        'password.confirmed' => 'A confirmação não é igual à palavra-passe.',
        'email.unique'       => 'Já existe um utilizador com este email.',
    ]);

    $user = User::create([
        'name'         => $request->name,
        'email'        => $request->email,
        // Sem palavra-passe escrita: uma aleatória que ninguém sabe, até a pessoa criar a sua
        'password'     => Hash::make($request->filled('password') ? $request->password : Str::random(40)),
        'departamento' => $request->departamento,
        'funcao'       => $request->funcao,
        'avisos_sempre' => $this->avisos($request),
    ]);

    $user->syncRoles([$request->role]);

    if (! in_array($request->role, self::VEEM_TUDO, true)) {
        $perms = array_intersect(
            $request->input('permissoes', []),
            array_keys(Paginas::todas())
        );
        $user->syncPermissions($perms);
    }

    $msg = "Utilizador {$user->name} criado com sucesso.";
    if ($request->boolean('enviar_email')) {
        $msg .= $this->enviarBoasVindas($user) ? " Email de boas-vindas enviado para {$user->email}." : (self::emailActivo() ? ' O email de boas-vindas não foi enviado; tente de novo no botão do envelope.' : ' O email não foi enviado: o servidor ainda não está configurado para enviar emails.');
    }

    return redirect()->route('admin.users.index')->with('success', $msg);
}

public function update(Request $request, User $user)
{
    $request->validate([
        'name'         => 'required|string|max:255',
        'email'        => 'required|email|unique:users,email,' . $user->id,
        'password'     => 'nullable|string|min:8|confirmed',
        'role'         => 'required|string|exists:roles,name',
        'departamento' => 'nullable|string|max:255',
        'funcao'       => 'nullable|string|max:255',
        'avisos_sempre'   => 'nullable|array',
        'avisos_sempre.*' => 'string|in:' . implode(',', array_keys(NotificacoesPush::TIPOS)),
    ]);

    $user->update([
        'name'         => $request->name,
        'email'        => $request->email,
        'departamento' => $request->departamento,
        'funcao'       => $request->funcao,
        'avisos_sempre' => $this->avisos($request),
        ...($request->filled('password')
            ? ['password' => Hash::make($request->password)]
            : []),
    ]);

    $user->syncRoles([$request->role]);

    if (! in_array($request->role, self::VEEM_TUDO, true)) {
        $perms = array_intersect(
            $request->input('permissoes', []),
            array_keys(Paginas::todas())
        );
        $user->syncPermissions($perms);
    } else {
        $user->syncPermissions([]);
    }

    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    return redirect()->route('admin.users.index')
        ->with('success', "Utilizador {$user->name} actualizado.");
}

    /** Volta a enviar o email de boas-vindas (link novo de 48 h para criar a palavra-passe). */
    public function reenviarEmail(User $user)
    {
        return redirect()->route('admin.users.index')->with(...($this->enviarBoasVindas($user)
            ? ['success', "Email de boas-vindas enviado para {$user->email}."]
            : ['error', self::emailActivo() ? 'Não foi possível enviar o email. Tente de novo daqui a pouco.' : 'O servidor ainda não está configurado para enviar emails.']));
    }

    /** O servidor envia mesmo emails? Em "log" ficam só num ficheiro. */
    public static function emailActivo(): bool
    {
        return ! in_array(config('mail.default'), ['log', null], true);
    }

    /** Põe o email na fila (o envio não atrasa nem estraga a criação do utilizador). */
    private function enviarBoasVindas(User $user): bool
    {
        if (! self::emailActivo()) {
            return false;
        }

        try {
            Mail::to($user->email)->queue(new BoasVindas($user, auth()->user()?->name));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Email de boas-vindas falhou', ['user' => $user->id, 'erro' => $e->getMessage()]);

            return false;
        }
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Não podes eliminar a tua própria conta.');
        }

        $nome = $user->name;
        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('success', "Utilizador {$nome} eliminado.");
    }

    public function toggleAdmin(User $user)
    {
        if ($user->hasRole('super-admin')) {
            $user->removeRole('super-admin');
            $user->assignRole('utilizador');
        } else {
            $user->syncRoles(['super-admin']);
            $user->syncPermissions([]);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        return redirect()->route('admin.users.index')
            ->with('success', "Role de {$user->name} actualizado.");
    }
}