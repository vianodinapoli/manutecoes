<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NotificacoesPush;
use App\Support\Paginas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
            'nomesCargos' => ['super-admin' => 'Super Admin', 'admin' => 'Administrador (poderes totais nas páginas marcadas)', 'gestor' => 'Gestor (vê tudo)', 'visita' => 'Visita (só ver)', 'utilizador' => 'Utilizador'],
        ]);
    }

    public function store(Request $request)
{
    $request->validate([
        'name'         => 'required|string|max:255',
        'email'        => 'required|email|unique:users,email',
        'password'     => 'required|string|min:8|confirmed',
        'role'         => 'required|string|exists:roles,name',
        'departamento' => 'nullable|string|max:255',
        'funcao'       => 'nullable|string|max:255',
        'avisos_sempre'   => 'nullable|array',
        'avisos_sempre.*' => 'string|in:' . implode(',', array_keys(NotificacoesPush::TIPOS)),
    ]);

    $user = User::create([
        'name'         => $request->name,
        'email'        => $request->email,
        'password'     => Hash::make($request->password),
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

    return redirect()->route('admin.users.index')
        ->with('success', "Utilizador {$user->name} criado com sucesso.");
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