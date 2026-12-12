<?php

declare(strict_types=1);

namespace App\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Depois do login: o tenant do usuário MUST ser o da requisição. Sessão de um tenant no endereço de outro é 401. */
class TenantDoUsuario
{
    public function handle(Request $request, Closure $next): Response
    {
        $contexto = app(TenantAtual::class);

        // Pelo host da plataforma, com X-Tenant, só entra quem é superadmin.
        if ($contexto->viaPlataforma()) {
            abort_unless($request->user()?->getAttribute('superadmin') === true, 401, __('app.nao_autenticado'));

            /** @var Response $resposta */
            $resposta = $next($request);

            return $resposta;
        }

        abort_if($request->user()?->getAttribute('tenant_id') !== $contexto->obter()?->getKey(), 401, __('app.nao_autenticado'));

        /** @var Response $resposta */
        $resposta = $next($request);

        return $resposta;
    }
}
