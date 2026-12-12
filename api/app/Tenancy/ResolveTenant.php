<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Dominio;
use App\Models\Tenant;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descobre o tenant da requisição e o deixa ativo até a resposta sair (contrato
 * `resolucao-de-tenant.md`). Precedência: prefixo `/api/p/{tenant}` e `X-Tenant`
 * do app (que não tem origem de navegador) mandam onde existem; no resto, host
 * em `dominios`, depois o host da `Origin`. Host da plataforma (`tenant_id`
 * nulo) deixa o contexto vazio; só `/api/plataforma/*` e o superadmin vivem lá.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->descobrir($request);

        $atual    = app(TenantAtual::class);
        $anterior = $atual->obter();

        if ($tenant !== null) {
            if (! $tenant->estaAtivo()) {
                throw new HttpResponseException(response()->json(['message' => __('app.tenant_indisponivel'), 'codigo' => 'tenant_indisponivel'], 423));
            }

            $atual->definir($tenant);
        } else {
            $atual->limpar();

            abort_if($this->exigeTenant($request), 400, __('app.tenant_ausente'));
        }

        try {
            /** @var Response $resposta */
            $resposta = $next($request);
        } finally {
            $anterior === null ? $atual->limpar() : $atual->definir($anterior);
        }

        return $resposta;
    }

    /** Host de tenant, ou nulo (plataforma). Host desconhecido sem outra pista é 404. */
    private function descobrir(Request $request): ?Tenant
    {
        $slug = $request->route('tenant');

        if (is_string($slug) && $request->is('api/p/*')) {
            // O controller recebe só os parâmetros dele, por posição: o do prefixo sai da frente.
            $request->route()?->forgetParameter('tenant');

            return Tenant::query()->where('slug', $slug)->first() ?? abort(404, __('app.nao_encontrado'));
        }

        $cabecalho = $request->header('X-Tenant');

        if ($request->is('api/app/*') && is_string($cabecalho) && $cabecalho !== '') {
            return Tenant::query()->where('slug', $cabecalho)->first() ?? abort(404, __('app.nao_encontrado'));
        }

        $doHost = Dominio::query()->where('host', $request->getHost())->first();

        if ($doHost?->tenant_id !== null) {
            $this->registraDivergencia($request, $doHost->tenant_id, $cabecalho);

            return Tenant::query()->find($doHost->tenant_id);
        }

        $daOrigem = self::dominioDaOrigem($request);

        if ($daOrigem?->tenant_id !== null) {
            return Tenant::query()->find($daOrigem->tenant_id);
        }

        // Host da plataforma (registrado com tenant nulo) é válido sem tenant; desconhecido não.
        abort_if($doHost === null && $daOrigem === null, 404, __('app.nao_encontrado'));

        return null;
    }

    /** Dono da `Origin` do navegador (painel ou site), se estiver registrada. */
    public static function dominioDaOrigem(Request $request): ?Dominio
    {
        $origem = $request->headers->get('Origin');
        $host   = is_string($origem) ? parse_url($origem, PHP_URL_HOST) : null;

        return is_string($host)
            ? Dominio::query()->where('host', $host)->whereIn('tipo', ['painel', 'site'])->first()
            : null;
    }

    private function registraDivergencia(Request $request, int $tenantId, mixed $cabecalho): void
    {
        if (! is_string($cabecalho) || $cabecalho === '') {
            return;
        }

        $slug = Tenant::query()->whereKey($tenantId)->value('slug');

        if ($slug !== $cabecalho) {
            Log::warning('X-Tenant diverge do host; o host vence.', ['host' => $request->getHost(), 'cabecalho' => $cabecalho]);
        }
    }

    /** Painel e app só fazem sentido dentro de um tenant. */
    private function exigeTenant(Request $request): bool
    {
        return $request->is('api/painel/*', 'api/app/*', 'api/p/*');
    }
}
