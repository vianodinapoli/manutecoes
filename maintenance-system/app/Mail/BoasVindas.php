<?php

namespace App\Mail;

use App\Models\User;
use App\Support\Paginas;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Password;

/**
 * Email de boas-vindas a quem acabou de receber uma conta: os dados de entrada,
 * um botão para criar a sua palavra-passe (válido 48 h, a senha nunca vai no email)
 * e o link + QR code para instalar a app no telemóvel ou tablet.
 */
class BoasVindas extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const APP_URL = 'https://app.femoperacoes.com';
    public const HORAS_LINK = 48;

    public function __construct(public User $user, public ?string $quemCriou = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Bem-vindo(a) ao SGO - Grupo FEM: a sua conta está pronta');
    }

    public function content(): Content
    {
        // O token é criado no envio (na fila), para o prazo de 48 h contar a partir daí
        $token = Password::broker('boas_vindas')->createToken($this->user);

        $nomes = ['super-admin' => 'Super Admin', 'admin' => 'Administrador', 'gestor' => 'Gestor', 'visita' => 'Visita (só ver)', 'utilizador' => 'Utilizador'];
        $cargo = $this->user->getRoleNames()->map(fn ($r) => $nomes[$r] ?? ucfirst($r))->implode(', ');

        $paginas = $this->user->hasAnyRole(['super-admin', 'gestor'])
            ? ['Todas as páginas']
            : collect(Paginas::todas())->filter(fn ($p, $perm) => $this->user->hasDirectPermission($perm))->pluck('label')->values()->all();

        return new Content(
            view: 'emails.boas-vindas',
            with: [
                'nome'      => $this->user->name,
                'email'     => $this->user->email,
                'cargo'     => $cargo ?: 'Utilizador',
                'paginas'   => $paginas,
                'quemCriou' => $this->quemCriou,
                'linkSenha' => route('password.reset', ['token' => $token, 'email' => $this->user->email, 'novo' => 1]),
                'horas'     => self::HORAS_LINK,
                'site'      => rtrim(config('app.url'), '/'),
                'app'       => self::APP_URL,
            ],
        );
    }
}
