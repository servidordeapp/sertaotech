<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;

/** O tenant da requisição, do job ou do comando em andamento. Singleton no container. */
class TenantAtual
{
    private ?Tenant $tenant = null;

    private int $semTenant = 0;

    /** Superadmin dentro de um tenant (`X-Tenant` no host da plataforma): tudo que ele fizer sai auditado. */
    private bool $viaPlataforma = false;

    public function definir(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function obter(): ?Tenant
    {
        return $this->tenant;
    }

    public function exigir(): Tenant
    {
        return $this->tenant ?? throw new SemTenant('Nenhum tenant ativo.');
    }

    public function viaPlataforma(): bool
    {
        return $this->viaPlataforma;
    }

    public function marcarViaPlataforma(bool $valor): void
    {
        $this->viaPlataforma = $valor;
    }

    public function limpar(): void
    {
        $this->tenant = null;
    }

    /**
     * Roda com o tenant dado e restaura o anterior, mesmo se lançar.
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public function executarComo(Tenant $tenant, Closure $fn): mixed
    {
        $anterior     = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $fn();
        } finally {
            $this->tenant = $anterior;
        }
    }

    /**
     * O único escape do escopo: enxerga todos os tenants. Rotinas da plataforma
     * (backup) e a validação pública de certificado por código.
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public function semTenant(Closure $fn): mixed
    {
        $this->semTenant++;

        try {
            return $fn();
        } finally {
            $this->semTenant--;
        }
    }

    public function dentroDeSemTenant(): bool
    {
        return $this->semTenant > 0;
    }

    public function escopoAtivo(): bool
    {
        return config()->boolean('tenancy.escopo_ativo');
    }
}
