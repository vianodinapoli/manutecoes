<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

/** Não há registo público: as contas criam-se em Administração → Utilizadores. */
class RegistrationTest extends TestCase
{
    public function test_registo_publico_esta_fechado(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@x.test', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee('Criar conta');
    }
}
