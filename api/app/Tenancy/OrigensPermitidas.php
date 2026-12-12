<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Roda antes do CORS e da sessão. A `Origin` só recebe cabeçalhos CORS e sessão
 * com cookie se for painel ou site registrado em `dominios`; o cookie de sessão ganha
 * nome por tenant (`st_{slug}_sessao`), para dois tenants no mesmo navegador não
 * sobrescreverem a sessão um do outro.
 *
 * `session.domain` NÃO é mexido: a SPA do painel (outro subdomínio) lê o cookie
 * XSRF-TOKEN por `document.cookie`, e só o vê se o domínio dele for o registrável
 * (`SESSION_DOMAIN=.osertaotech.com.br`). Host-only quebrava o login com 419.
 * ponytail: o XSRF-TOKEN tem nome fixo; dois painéis de tenants no mesmo domínio
 * registrável e no mesmo navegador se sobrescrevem. Quando houver, dar a ele nome
 * por tenant também (e a SPA ler esse nome).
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
