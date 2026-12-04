<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'  => 'Escreva o seu nome.',
            'name.max'       => 'O nome é demasiado longo.',
            'email.required' => 'Escreva o seu email.',
            'email.email'    => 'Escreva um email válido.',
            'email.lowercase'=> 'Escreva o email em letras minúsculas.',
            'email.max'      => 'O email é demasiado longo.',
            'email.unique'   => 'Este email já está a ser usado por outra conta.',
        ];
    }
}
