<?php

declare(strict_types=1);

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtra pelo tenant ativo. Sem tenant lança, para nunca devolver dado de todos
 * por esquecimento. Com o escopo desligado (fase "expandir") não faz nada.
 */
/** @implements Scope<Model> */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $atual = app(TenantAtual::class);

        if (! $atual->escopoAtivo() || $atual->dentroDeSemTenant()) {
            return;
        }

        $coluna = $model->qualifyColumn('tenant_id');
        $tenant = $atual->obter();

        if ($tenant !== null) {
            $builder->where($coluna, $tenant->getKey());

            return;
        }

        // Contexto "plataforma": só quem declara aceita, e vê apenas as linhas sem tenant.
        if ($model instanceof AceitaContextoDePlataforma) {
            $builder->whereNull($coluna);

            return;
        }

        throw new SemTenant($model::class.' consultado sem tenant ativo.');
    }
}
