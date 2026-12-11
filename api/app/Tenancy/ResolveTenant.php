<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Dominio;
use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descobre o tenant pelo host (tabela `dominios`) e o deixa ativo. Em modo
 * transição, host desconhecido cai no tenant legado, se ele já existir; sem
 * ele, o contexto fica vazio e nada lança (escopo desligado). Host da plataforma
 * (`tenant_id` nulo) também deixa o contexto vazio. Em modo normal, host
 * desconhecido é 404.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $transicao = config()->string('tenancy.modo') === 'transicao';

        // Em transição o código pode subir antes da migration "expandir": sem tabela, sem tenant.
        $resolver = fn (): ?Dominio => Dominio::query()->where('host', $request->getHost())->first();
        $dominio  = $transicao ? rescue($resolver, null, false) : $resolver();

        if ($dominio === null) {
            $tenant = $transicao ? $this->legado() : abort(404);
        } else {
            $tenant = $dominio->tenant_id === null ? null : Tenant::query()->find($dominio->tenant_id);
        }

        if ($tenant !== null) {
            app(TenantAtual::class)->definir($tenant);
        }

        /** @var Response $resposta */
        $resposta = $next($request);

        return $resposta;
    }

    private function legado(): ?Tenant
    {
        return rescue(
            fn (): ?Tenant => Tenant::query()->where('slug', config()->string('tenancy.tenant_legado'))->first(),
            null,
            false,
        );
    }
}
