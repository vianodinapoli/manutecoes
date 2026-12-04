<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['request' => $request]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'password.required'  => 'Escreva a nova palavra-passe.',
            'password.min'       => 'A palavra-passe tem de ter pelo menos :min caracteres.',
            'password.confirmed' => 'A confirmação não é igual à palavra-passe.',
            'email.required'     => 'Escreva o seu email.',
            'email.email'        => 'Escreva um email válido.',
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        // Link do email de boas-vindas (?novo=1): vale 48 h em vez de 60 min
        $status = Password::broker($request->boolean('novo') ? 'boas_vindas' : null)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        $mensagens = [
            Password::PASSWORD_RESET => 'Palavra-passe criada. Já pode entrar.',
            Password::INVALID_TOKEN  => 'Este link já não é válido (expirou ou já foi usado). Peça um novo ao responsável.',
            Password::INVALID_USER   => 'Não existe nenhuma conta com este email.',
        ];

        return $status == Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status', $mensagens[$status])
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => $mensagens[$status] ?? __($status)]);
    }
}
