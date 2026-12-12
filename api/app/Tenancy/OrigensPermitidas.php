<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Roda antes do CORS e da sessão. A `Origin` só recebe cabeçalhos CORS e sessão
 * com cookie se for painel ou site registrado em `dominios`; o cookie ganha nome
 * por tenant (`st_{slug}_sessao`) e fica host-only, para dois tenants no mesmo
 * navegador não sobrescreverem a sessão um do outro.
 */
class OrigensPermitidas
{
    public function handle(Request $request, Closure $next): Response
    {
        $dominio = ResolveTenant::dominioDaOrigem($request);
        $origem  = $request->headers->get('Origin');

        if ($dominio !== null && is_string($origem)) {
            config([
                'cors.allowed_origins' => [$origem],
                'sanctum.stateful'     => [preg_replace('#^https?://#', '', $origem)],
                'session.domain'       => null,
            ]);

            $slug = Tenant::query()->find($dominio->tenant_id)->slug ?? 'plataforma';
            $nome = "st_{$slug}_sessao";
            config(['session.cookie' => $nome]);
            // Processo que atende mais de uma requisição (testes, Octane) já tem o store criado.
            app('session.store')->setName($nome);
        } else {
            config(['cors.allowed_origins' => [], 'sanctum.stateful' => []]);
        }

        /** @var Response $resposta */
        $resposta = $next($request);

        return $resposta;
    }
}
