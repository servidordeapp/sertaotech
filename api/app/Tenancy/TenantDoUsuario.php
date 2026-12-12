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
        $usuarioTenant = $request->user()?->getAttribute('tenant_id');
        $atual         = app(TenantAtual::class)->obter()?->getKey();

        abort_if($usuarioTenant !== $atual, 401, __('app.nao_autenticado'));

        /** @var Response $resposta */
        $resposta = $next($request);

        return $resposta;
    }
}
