<nav class="bg-white border-b border-gray-100">
    
    <div class="max-w-8xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            
            {{-- 1. LOGO E NAVEGAÇÃO SUPERIOR ESQUERDA --}}
            <div class="flex items-center">
                <button type="button" id="sbOpenBtn" class="sb-open-btn" aria-label="Abrir menu" aria-controls="sidebar" aria-expanded="false">
                    <i class="fas fa-bars"></i>
                </button>

                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
    <img src="{{ asset('images/bymozelogo.png') }}" 
         class="h-12 w-auto object-contain" 
         alt="{{ config('app.name', 'SGL - Creativ demo') }}">
</a>
                </div>

                </div>

            {{-- 2. SETTINGS DROPDOWN (Direita) --}}
            <div class="flex items-center">
                <x-dropdown align="right" width="48">
                    
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        {{-- Link para Perfil --}}
                        <x-dropdown-link :href="route('profile.edit')">
                            <i class="fas fa-user-circle me-1"></i> {{ __('Profile') }}
                        </x-dropdown-link>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                <i class="fas fa-sign-out-alt me-1"></i> {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>
        </div>
    </div>
</nav>