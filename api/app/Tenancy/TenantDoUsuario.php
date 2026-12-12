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

        // Comparação por texto: conforme o driver do MySQL, o tenant_id volta como int ou como "1".
        $doUsuario = $request->user()?->getAttribute('tenant_id');
        $doRequest = $contexto->obter()?->getKey();

        // Host da plataforma: sem tenant no request, só entra quem também não tem tenant.
        $igual = is_scalar($doUsuario) && is_scalar($doRequest)
            ? (string) $doUsuario === (string) $doRequest
            : $doUsuario === null && $doRequest === null;

        abort_unless($igual, 401, __('app.nao_autenticado'));

        /** @var Response $resposta */
        $resposta = $next($request);

        return $resposta;
    }
}
