<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;

/**
 * Comando que mexe em dados de tenant: `--tenant=<slug>` é obrigatório. Declare
 * `{--tenant= : Slug do produtor}` no `$signature` e chame `entraNoTenant()` no
 * início do `handle()`; falso = erro já impresso, devolva `self::FAILURE`.
 *
 * @mixin \Illuminate\Console\Command
 */
trait ExigeTenant
{
    protected function entraNoTenant(): bool
    {
        $slug = $this->option('tenant');

        if (! is_string($slug) || $slug === '') {
            $this->error('Informe --tenant=<slug> do produtor.');

            return false;
        }

        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null) {
            $this->error("Produtor \"{$slug}\" não encontrado.");

            return false;
        }

        app(TenantAtual::class)->definir($tenant);

        return true;
    }
}
