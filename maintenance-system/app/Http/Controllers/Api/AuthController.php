<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Paginas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        if (!Auth::attempt($credentials)) {
            return response()->json(['message' => 'Credenciais inválidas'], 401);
        }

        $user  = Auth::user();
        $token = $user->createToken('flutter-app')->plainTextToken;

        return response()->json([
            'token' => $token,
            // O tablet usa isto só para mostrar os menus certos; quem decide o acesso é sempre o servidor
            'user'  => $user->toArray() + $this->acessos($user),
        ]);
    }

    /** O tablet confirma de vez em quando o que esta pessoa pode ver, sem ter de voltar a entrar. */
    public function eu(Request $request)
    {
        return response()->json(['name' => $request->user()->name] + $this->acessos($request->user()))->header('Cache-Control', 'no-store');
    }

    private function acessos($user): array
    {
        return [
            'roles'       => $user->getRoleNames(),
            // O super-admin vê todas as páginas, também as que se criarem depois; o gestor vê todas as páginas
            'permissions' => match (true) {
                $user->hasRole('super-admin') => \Spatie\Permission\Models\Permission::where('guard_name', 'web')->pluck('name'),
                $user->eGestor()              => collect(array_keys(Paginas::todas())),
                default                       => $user->getAllPermissions()->pluck('name'),
            },
            // Conta de visita: o tablet mostra que só pode ver
            'visita'      => $user->eVisita(),
            'paginas'     => true, // este servidor já tem permissões por página
            'aprova_combustivel' => Paginas::podeAprovar($user),
        ];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Sessão terminada']);
    }
}
