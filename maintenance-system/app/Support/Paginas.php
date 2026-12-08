<?php

namespace App\Support;

use App\Models\User;

/**
 * Páginas que se atribuem a cada utilizador. A permissão vale no menu, no endereço e na API.
 * rota: para onde vai quem entra (null = só no tablet, ou não é uma página).
 */
class Paginas
{
    public const APROVAR = 'aprovar pedidos combustivel';

    public const GRUPOS = [
        'Geral' => [
            'acesso dashboard' => ['label' => 'Dashboard', 'icon' => 'fa-home', 'rota' => 'dashboard'],
        ],
        'Descarga / Navio' => [
            'acesso discharges'   => ['label' => 'Operações (central e tablet)', 'icon' => 'fa-anchor', 'rota' => 'operations.index'],
            'dashboard descargas' => ['label' => 'Dashboard Descargas', 'icon' => 'fa-chart-line', 'rota' => 'dashboard.descargas'],
            'dashboard saidas'    => ['label' => 'Dashboard Saídas', 'icon' => 'fa-chart-pie', 'rota' => 'dashboard.saidas'],
            'acesso saidas'       => ['label' => 'Saída de carga', 'icon' => 'fa-box-open', 'rota' => 'saidas.index'],
            'acesso contentores'  => ['label' => 'Contentores', 'icon' => 'fa-cubes', 'rota' => 'contentores.index'],
            'acesso arquivo'      => ['label' => 'Arquivo', 'icon' => 'fa-archive', 'rota' => 'operations.archive'],
        ],
        'Combustível' => [
            'acesso combustivel' => ['label' => 'Movimentos e bomba', 'icon' => 'fa-gas-pump', 'rota' => 'fuel.index'],
            'combustivel pedir'  => ['label' => 'Pedir combustível (tablet)', 'icon' => 'fa-inbox', 'rota' => null],
            'combustivel lista'  => ['label' => 'Lista de todos os pedidos (tablet)', 'icon' => 'fa-list', 'rota' => null],
            self::APROVAR        => ['label' => 'Aprovar pedidos (só gestor)', 'icon' => 'fa-check-double', 'rota' => 'fuel.aprovacoes'],
            'combustivel medias' => ['label' => 'Médias de consumo', 'icon' => 'fa-tachometer-alt', 'rota' => 'fuel.medias'],
            'combustivel frota'  => ['label' => 'Frota e proprietários', 'icon' => 'fa-id-card', 'rota' => 'fuel.equipamentos'],
        ],
        'Equipamentos e manutenção' => [
            'acesso equipamentos' => ['label' => 'Equipamentos', 'icon' => 'fa-tools', 'rota' => 'machines.index'],
            'acesso manutencoes'  => ['label' => 'Manutenções', 'icon' => 'fa-wrench', 'rota' => 'maintenances.index'],
            'acesso consumo'      => ['label' => 'Centro de Consumo', 'icon' => 'fa-chart-bar', 'rota' => 'consumption.index'],
            'acesso viaturas'     => ['label' => 'Docs / Viaturas', 'icon' => 'fa-truck-moving', 'rota' => 'viaturas.index'],
        ],
        'Stock / Armazém' => [
            'acesso stock'      => ['label' => 'Stock', 'icon' => 'fa-boxes', 'rota' => 'stock-items.index'],
            'acesso movimentos' => ['label' => 'Movimentos Armazém', 'icon' => 'fa-arrow-right-arrow-left', 'rota' => 'movimentos.index'],
        ],
        'Pedidos / Requisições' => [
            'acesso pedidos'       => ['label' => 'Pedidos Internos (tratar, na central)', 'icon' => 'fa-list-ul', 'rota' => 'compras.index'],
            'pedidos internos tablet' => ['label' => 'Fazer pedidos internos (tablet)', 'icon' => 'fa-mobile-alt', 'rota' => null],
            'acesso fornecedores'  => ['label' => 'Fornecedores', 'icon' => 'fa-truck', 'rota' => 'suppliers.index'],
            'acesso requisicoes'   => ['label' => 'Requisições', 'icon' => 'fa-list', 'rota' => 'requisicoes.index'],
            'emitir requisicoes'   => ['label' => 'Emitir Requisições', 'icon' => 'fa-file-arrow-up', 'rota' => null],
            'requisicoes-material' => ['label' => 'Requisições de Material', 'icon' => 'fa-dolly', 'rota' => 'requisicoes-material.index'],
        ],
        'Presenças' => [
            'acesso presencas' => ['label' => 'Presenças e cartões de acesso (central)', 'icon' => 'fa-id-badge', 'rota' => 'presencas.index'],
            'presencas tablet' => ['label' => 'Ler cartões de acesso (tablet)', 'icon' => 'fa-qrcode', 'rota' => null],
        ],
        'Contabilidade' => [
            'acesso caixa' => ['label' => 'Caixa e Bancos', 'icon' => 'fa-cash-register', 'rota' => 'caixa.index'],
        ],
    ];

    /** [permissão => dados], sem os grupos. */
    public static function todas(): array
    {
        return array_merge(...array_values(self::GRUPOS));
    }

    /** Aprovar exige o cargo de gestor ou administrador e a página atribuída; o super-admin pode sempre. */
    public static function podeAprovar(?User $u): bool
    {
        return $u !== null && ($u->hasRole('super-admin') || ($u->hasAnyRole(['gestor', 'admin']) && $u->can(self::APROVAR)));
    }

    /** Tem alguma página do módulo de combustível. */
    public static function temCombustivel(User $u): bool
    {
        foreach (array_keys(self::GRUPOS['Combustível']) as $p) {
            if (self::podeAbrir($u, $p)) {
                return true;
            }
        }

        return false;
    }

    public static function podeAbrir(User $u, string $permissao): bool
    {
        return $permissao === self::APROVAR ? self::podeAprovar($u) : $u->can($permissao);
    }
}
