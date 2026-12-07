{{-- Campo de palavra-passe com o "olhinho" para mostrar/esconder o que se escreveu. --}}
@props(['id', 'name'])
<div x-data="{ ver: false }" class="relative mt-1">
    <input id="{{ $id }}" name="{{ $name }}" data-olho="componente" :type="ver ? 'text' : 'password'" type="password"
        {{ $attributes->merge(['class' => 'block w-full pe-11 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm']) }}>
    <button type="button" x-on:click="ver = !ver" tabindex="-1"
        class="absolute inset-y-0 end-0 flex items-center px-3 text-gray-500 hover:text-gray-800"
        :aria-label="ver ? 'Esconder a palavra-passe' : 'Mostrar a palavra-passe'"
        :title="ver ? 'Esconder' : 'Mostrar'">
        <i class="fa-solid" :class="ver ? 'fa-eye-slash' : 'fa-eye'"></i>
    </button>
</div>
