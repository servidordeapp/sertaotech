<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\User;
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
            // Superadmin dentro do tenant (via plataforma) não tem tenant_id: precisa ser achado para a sessão valer.
            if ($atual->viaPlataforma() && $model instanceof User) {
                $builder->where(fn (Builder $q): Builder => $q->where($coluna, $tenant->getKey())->orWhere($model->qualifyColumn('superadmin'), true));

                return;
            }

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
