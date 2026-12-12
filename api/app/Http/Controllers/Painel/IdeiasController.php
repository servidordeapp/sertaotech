<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\IdeiaResource;
use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Ideia;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Backlog de ideias e ações: admin e curadoria, atrás do gate `painel-palestrantes`. */
class IdeiasController extends Controller
{
    public function index(Edicao $edicao): JsonResponse
    {
        $ideias = $edicao->ideias()->with('votos:id')->withCount('comentarios')->latest()->latest('id')->get();

        return response()->json([
            'data'         => IdeiaResource::collection($ideias)->resolve(),
            'responsaveis' => $this->responsaveis(),
        ]);
    }

    /** Uma ideia para a página dela: mais o que o formulário precisa (responsáveis, se esta edição aceita edição). */
    public function show(Request $request, Ideia $ideia): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return response()->json([
            'data'         => (new IdeiaResource($ideia->load('votos:id')->loadCount('comentarios')))->resolve(),
            'ano'          => $ideia->edicao->ano,
            'editavel'     => $ideia->edicao->editavelPor($usuario),
            'responsaveis' => $this->responsaveis(),
        ]);
    }

    public function store(Request $request, Edicao $edicao): JsonResponse
    {
        $this->garanteEditavel($request, $edicao);

        $ideia = $edicao->ideias()->create([
            ...$this->valida($request, 'required'),
            'criado_por_id' => $request->user()?->getAuthIdentifier(),
        ]);

        Auditoria::registra($request, 'ideias.criou', '#'.$ideia->id.' '.$ideia->titulo);

        // refresh: o banco preenche status, tipo etc. que o create não devolve.
        return (new IdeiaResource($ideia->refresh()->load('votos:id')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Ideia $ideia): IdeiaResource
    {
        $this->garanteEditavel($request, $ideia->edicao);

        $ideia->update($this->valida($request, 'sometimes'));

        return new IdeiaResource($ideia->load('votos:id'));
    }

    public function destroy(Request $request, Ideia $ideia): JsonResponse
    {
        $this->garanteEditavel($request, $ideia->edicao);

        $ideia->delete();

        Auditoria::registra($request, 'ideias.apagou', '#'.$ideia->id.' '.$ideia->titulo);

        return response()->json(['ok' => true]);
    }

    /** Liga e desliga o voto de quem pede. */
    public function votar(Request $request, Ideia $ideia): IdeiaResource
    {
        $this->garanteEditavel($request, $ideia->edicao);

        $ideia->votos()->toggle($request->user()?->getAuthIdentifier());

        return new IdeiaResource($ideia->load('votos:id'));
    }

    /** @return Collection<int, array{id: int, nome: string, foto_url: string|null}> */
    private function responsaveis(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name', 'foto_caminho'])
            ->map(fn (User $u): array => ['id' => $u->id, 'nome' => $u->name, 'foto_url' => $u->fotoUrl()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function valida(Request $request, string $presenca): array
    {
        /** @var array<string, mixed> $dados */
        $dados = $request->validate([
            'titulo'                  => [$presenca, 'string', 'max:160'],
            'descricao'               => ['sometimes', 'nullable', 'string', 'max:5000'],
            'tipo'                    => ['sometimes', Rule::in(Ideia::TIPOS)],
            'categoria'               => ['sometimes', Rule::in(Ideia::CATEGORIAS)],
            'status'                  => ['sometimes', Rule::in(Ideia::STATUS)],
            'prioridade'              => ['sometimes', Rule::in(Ideia::PRIORIDADES)],
            'esforco'                 => ['sometimes', 'nullable', Rule::in(Ideia::ESFORCOS)],
            'responsavel_id'          => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', app(\App\Tenancy\TenantAtual::class)->exigir()->id)],
            'prazo'                   => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'custo_estimado_centavos' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2000000000'],
            'referencias'             => ['sometimes', 'array', 'max:20'],
            'referencias.*.rotulo'    => ['nullable', 'string', 'max:120'],
            'referencias.*.url'       => ['required', 'url:http,https', 'max:500'],
            'checklist'               => ['sometimes', 'array', 'max:50'],
            'checklist.*.texto'       => ['required', 'string', 'max:200'],
            'checklist.*.feito'       => ['required', 'boolean'],
        ]);

        // Só o que importa: sem chave solta que o cliente inventou dentro do JSON.
        /** @var list<array{rotulo?: string|null, url: string}> $referencias */
        $referencias = $dados['referencias'] ?? [];
        /** @var list<array{texto: string, feito: bool}> $checklist */
        $checklist = $dados['checklist'] ?? [];

        if (isset($dados['referencias'])) {
            $dados['referencias'] = array_map(fn ($r) => ['rotulo' => $r['rotulo'] ?? null, 'url' => $r['url']], $referencias);
        }

        if (isset($dados['checklist'])) {
            $dados['checklist'] = array_map(fn ($c) => ['texto' => $c['texto'], 'feito' => (bool) $c['feito']], $checklist);
        }

        return $dados;
    }

    private function garanteEditavel(Request $request, Edicao $edicao): void
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($edicao->editavelPor($usuario), 403, 'Esta edição está encerrada: só leitura.');
    }
}
