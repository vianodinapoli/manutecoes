<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ], [
            'current_password.required'         => 'Escreva a palavra-passe actual.',
            'current_password.current_password' => 'A palavra-passe actual não está certa.',
            'password.required'                 => 'Escreva a nova palavra-passe.',
            'password.min'                      => 'A nova palavra-passe tem de ter pelo menos :min caracteres.',
            'password.confirmed'                => 'A confirmação não é igual à nova palavra-passe.',
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('status', 'password-updated');
    }
}
