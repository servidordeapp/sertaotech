<?php

declare(strict_types=1);

return [
    /*
     * `transicao`: o código novo convive com dados ainda sem dono (job sem
     * tenant roda como o tenant legado, com aviso). `normal`: sem tenant, falha.
     */
    'modo' => env('TENANCY_MODO', 'transicao'),

    /*
     * Liga o escopo global por tenant. Desligado, o sistema se comporta como
     * antes (passo "expandir" da migração); ligar é o passo 3 da implantação.
     */
    'escopo_ativo' => (bool) env('TENANCY_ESCOPO', false),

    // Slug do primeiro tenant (Sertão Tech), o que os hosts e jobs legados resolvem.
    'tenant_legado' => 'sertaotech',

    // Base dos endereços dos tenants novos: {slug}.<base>.
    'dominio_base' => env('TENANCY_DOMINIO_BASE'),

    // Host do painel da plataforma (superadmin).
    'host_plataforma' => env('TENANCY_HOST_PLATAFORMA'),
];
