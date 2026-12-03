<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;
class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;
    use HasRoles; 
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
         'departamento',
    'funcao',
        'avisos_sempre',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'avisos_sempre' => 'array',
        ];
    }

    /** Gestor: vê todas as páginas e recebe sempre os avisos escolhidos. */
    public function eGestor(): bool
    {
        return $this->hasRole('gestor');
    }

    /** Visita: só vê as páginas atribuídas; não cria, não edita, não apaga. */
    public function eVisita(): bool
    {
        return $this->hasRole('visita');
    }

    /** Gestor que escolheu receber sempre este tipo de aviso (ver NotificacoesPush::TIPOS). */
    public function recebeSempre(string $tipo): bool
    {
        return $this->eGestor() && in_array($tipo, $this->avisos_sempre ?? [], true);
    }
}
