<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use App\Models\Dominio;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A SPA do painel pergunta, antes do login, de quem é o endereço em que está,
 * para pintar a tela de entrada. Só marca pública: nunca contato interno nem a
 * lista de tenants.
 */
class TenantPorHostController extends Controller
{
    private const MARCA = ['logo_url', 'cor_primaria', 'cor_secundaria', 'cor_fundo'];

    public function show(Request $request): JsonResponse
    {
        $host = strtolower($request->string('host')->toString());

        $dominio = $host === '' ? null : Dominio::query()->where('host', $host)->first();

        // Endereço da plataforma (tenant nulo): o painel mostra o login do superadmin, sem marca de produtor.
        if ($dominio !== null && $dominio->tenant_id === null && in_array($dominio->tipo, ['painel', 'plataforma'], true)) {
            return response()->json(['slug' => null, 'nome' => 'Plataforma', 'plataforma' => true, 'marca' => array_fill_keys(self::MARCA, null)]);
        }

        $tenant = $dominio === null || $dominio->tenant_id === null ? null : Tenant::query()->find($dominio->tenant_id);

        abort_if($tenant === null || ! $tenant->estaAtivo(), 404, __('app.nao_encontrado'));

        return response()->json([
            'slug'  => $tenant->slug,
            'nome'  => $tenant->nome,
            'marca' => collect(self::MARCA)->mapWithKeys(fn (string $chave): array => [$chave => $tenant->marca[$chave] ?? null])->all(),
        ]);
    }
}
