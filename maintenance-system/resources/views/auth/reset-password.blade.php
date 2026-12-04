<x-guest-layout>
    <form method="POST" action="{{ route('password.store') }}">
        @csrf

        <!-- Token do link -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        @if($request->boolean('novo'))<input type="hidden" name="novo" value="1">@endif

        <h2 style="font-size:1.25rem;font-weight:700;margin-bottom:4px;">
            {{ $request->boolean('novo') ? 'Criar a sua palavra-passe' : 'Nova palavra-passe' }}
        </h2>
        <p style="font-size:.85rem;color:#64748b;margin-bottom:16px;">Use pelo menos 8 caracteres, difícil de adivinhar.</p>

        <!-- Email -->
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Palavra-passe -->
        <div class="mt-4">
            <x-input-label for="password" value="Palavra-passe" />
            <x-campo-senha id="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirmar -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Confirmar a palavra-passe" />
            <x-campo-senha id="password_confirmation" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                {{ $request->boolean('novo') ? 'Criar palavra-passe' : 'Guardar palavra-passe' }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
