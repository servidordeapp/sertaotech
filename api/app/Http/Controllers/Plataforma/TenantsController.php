<?php

declare(strict_types=1);

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\DocumentoDoTipo;
use App\Tenancy\CriaTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Gestão de produtores pela plataforma (Gate `plataforma`: superadmin no host da plataforma). */
class TenantsController extends Controller
{
    /** Endereços que um produtor não pode tomar. */
    private const RESERVADOS = ['api', 'www', 'painel', 'plataforma', 'admin', 'app', 'site', 'mail'];

    public function index(): JsonResponse
    {
        // A plataforma não tem tenant: conta de todos, de propósito.
        /** @var Collection<int, int> $usuarios */
        $usuarios = User::semTenant(fn () => User::query()->whereNotNull('tenant_id')->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id'));
        /** @var Collection<int, int> $edicoes */
        $edicoes = Edicao::semTenant(fn () => Edicao::query()->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id'));

        $linhas = Tenant::query()->orderBy('nome')->get()->map(fn (Tenant $tenant): array => [
            ...$this->formata($tenant),
            'usuarios' => $usuarios->get($tenant->id, 0),
            'edicoes'  => $edicoes->get($tenant->id, 0),
        ]);

        return response()->json(['data' => $linhas]);
    }

    public function store(Request $request, CriaTenant $cria): JsonResponse
    {
        $tipo = $request->input('tipo_pessoa');

        /** @var array{nome: string, slug: string, tipo_pessoa: string, razao_social?: string|null, documento?: string|null, admin_nome: string, admin_email: string} $dados */
        $dados = $request->validate([
            'nome'         => ['required', 'string', 'max:120'],
            'slug'         => ['required', 'string', 'max:40', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', Rule::unique('tenants', 'slug'), Rule::notIn(self::RESERVADOS)],
            'tipo_pessoa'  => ['required', Rule::in([Tenant::PESSOA_FISICA, Tenant::PESSOA_JURIDICA])],
            'razao_social' => ['nullable', 'string', 'max:255'],
            'documento'    => ['nullable', 'string', new DocumentoDoTipo(is_string($tipo) ? $tipo : Tenant::PESSOA_JURIDICA)],
            'admin_nome'   => ['required', 'string', 'max:120'],
            'admin_email'  => ['required', 'email', 'max:190'],
        ]);

        $tenant = $cria($dados);

        Auditoria::registra($request, 'tenants.criou', $tenant->slug);

        return response()->json($this->formata($tenant), 201);
    }

    public function update(Request $request, Tenant $tenant): JsonResponse
    {
        // O slug não muda: é o endereço, o prefixo do app e o nome do cookie.
        /** @var array<string, mixed> $dados */
        $dados = $request->validate([
            'nome'              => ['sometimes', 'required', 'string', 'max:120'],
            'tipo_pessoa'       => ['sometimes', Rule::in([Tenant::PESSOA_FISICA, Tenant::PESSOA_JURIDICA])],
            'razao_social'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'documento'         => ['sometimes', 'nullable', 'string', new DocumentoDoTipo($request->string('tipo_pessoa', $tenant->tipo_pessoa)->toString())],
            'responsavel_nome'  => ['sometimes', 'nullable', 'string', 'max:255'],
            'encarregado_nome'  => ['sometimes', 'nullable', 'string', 'max:255'],
            'encarregado_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'situacao'          => ['sometimes', Rule::in([Tenant::ATIVO, Tenant::SUSPENSO, Tenant::ENCERRADO])],
        ]);

        if (is_string($dados['documento'] ?? null)) {
            $dados['documento'] = preg_replace('/\D/', '', $dados['documento']);
        }

        $situacao = is_string($dados['situacao'] ?? null) ? $dados['situacao'] : $tenant->situacao;

        // Encerrado é terminal: os dados ficam retidos pelo prazo contratual e depois saem.
        if ($tenant->situacao === Tenant::ENCERRADO && $situacao !== Tenant::ENCERRADO) {
            throw ValidationException::withMessages(['situacao' => 'Produtor encerrado não volta a ser reativado.']);
        }

        if ($situacao === Tenant::ENCERRADO && $tenant->situacao !== Tenant::ENCERRADO) {
            $dados['encerrado_em'] = now();
        }

        $tenant->update($dados);

        Auditoria::registra($request, isset($dados['situacao']) ? "tenants.{$situacao}" : 'tenants.editou', $tenant->slug);

        return response()->json($this->formata($tenant->refresh()));
    }

    /** @return array<string, mixed> */
    private function formata(Tenant $tenant): array
    {
        return [
            'id'           => $tenant->id,
            'slug'         => $tenant->slug,
            'nome'         => $tenant->nome,
            'tipo_pessoa'  => $tenant->tipo_pessoa,
            'razao_social' => $tenant->razao_social,
            'situacao'     => $tenant->situacao,
            'painel_url'   => $tenant->urlDoPainel(),
            'criado_em'    => $tenant->created_at?->toIso8601String(),
        ];
    }
}
