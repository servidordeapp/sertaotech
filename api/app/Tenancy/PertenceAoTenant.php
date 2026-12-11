<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo com `tenant_id`: escopo global, dono preenchido na criação e recusa de
 * gravar em outro tenant. `User` e `Auditoria` aceitam o contexto "plataforma".
 *
 * @mixin Model
 */
trait PertenceAoTenant
{
    public static function bootPertenceAoTenant(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (Model $modelo): void {
            $atual = app(TenantAtual::class);
            $ativo = $atual->obter()?->id;
            $bruto = $modelo->getAttribute('tenant_id');
            $dono  = is_numeric($bruto) ? (int) $bruto : null;

            if ($dono === null) {
                if ($ativo !== null) {
                    $modelo->setAttribute('tenant_id', $ativo);
                } elseif ($atual->escopoAtivo() && ! $atual->dentroDeSemTenant() && ! $modelo instanceof AceitaContextoDePlataforma) {
                    throw new SemTenant($modelo::class.' criado sem tenant ativo.');
                }

                return;
            }

            if ($atual->escopoAtivo() && ! $atual->dentroDeSemTenant() && $ativo !== null && $dono !== $ativo) {
                throw new SemTenant($modelo::class.' criado em outro tenant que o ativo.');
            }
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function semTenant(Closure $fn): mixed
    {
        return app(TenantAtual::class)->semTenant($fn);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
