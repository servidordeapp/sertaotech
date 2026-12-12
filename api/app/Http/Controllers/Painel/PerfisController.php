<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Perfil;
use App\Models\Permissao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRUD de perfis. Só admin (rota); o perfil `admin` em si é intocável. */
class PerfisController extends Controller
{
    public function index(): JsonResponse
    {
        $perfis = Perfil::query()->withCount('users')->with('permissoes:permissoes.id,permissoes.chave')->orderBy('id')->get();

        return response()->json(['data' => $perfis->map(fn (Perfil $perfil): array => $this->formata($perfil))]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $this->valida($request);

        $perfil = Perfil::create(['nome' => $dados['nome'], 'descricao' => $dados['descricao'] ?? null]);
        $perfil->permissoes()->sync($this->idsDas($dados['permissoes'] ?? []));

        Auditoria::registra($request, 'perfis.criou', $perfil->nome);

        return response()->json($this->formata($perfil->loadCount('users')->load('permissoes')), 201);
    }

    public function update(Request $request, Perfil $perfil): JsonResponse
    {
        $this->garanteEditavel($perfil);
        $dados = $this->valida($request, $perfil);

        $perfil->update(['nome' => $dados['nome'], 'descricao' => $dados['descricao'] ?? null]);
        $perfil->permissoes()->sync($this->idsDas($dados['permissoes'] ?? []));

        Auditoria::registra($request, 'perfis.editou', $perfil->nome);

        return response()->json($this->formata($perfil->loadCount('users')->load('permissoes')));
    }

    public function destroy(Request $request, Perfil $perfil): JsonResponse
    {
        $this->garanteEditavel($perfil);
        abort_if($perfil->users()->exists(), 409, 'Este perfil ainda tem usuários. Troque o perfil deles antes de apagar.');

        $perfil->delete();

        Auditoria::registra($request, 'perfis.apagou', $perfil->nome);

        return response()->json(['ok' => true]);
    }

    private function garanteEditavel(Perfil $perfil): void
    {
        abort_if($perfil->ehAdmin(), 403, 'O perfil admin é protegido.');
    }

    /** @return array{nome: string, descricao?: string|null, permissoes?: list<string>} */
    private function valida(Request $request, ?Perfil $perfil = null): array
    {
        /** @var array{nome: string, descricao?: string|null, permissoes?: list<string>} */
        return $request->validate([
            'nome'         => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_-]*$/', Rule::unique('perfis', 'nome')->where('tenant_id', app(\App\Tenancy\TenantAtual::class)->exigir()->id)->ignore($perfil)],
            'descricao'    => ['nullable', 'string', 'max:200'],
            'permissoes'   => ['sometimes', 'array'],
            'permissoes.*' => ['string', Rule::exists('permissoes', 'chave')],
        ]);
    }

    /**
     * @param  list<string>  $chaves
     * @return list<int>
     */
    private function idsDas(array $chaves): array
    {
        /** @var list<int> */
        return Permissao::query()->whereIn('chave', $chaves)->pluck('id')->all();
    }

    /** @return array<string, mixed> */
    private function formata(Perfil $perfil): array
    {
        return [
            'id'         => $perfil->id,
            'nome'       => $perfil->nome,
            'descricao'  => $perfil->descricao,
            'protegido'  => $perfil->ehAdmin(),
            'usuarios'   => $perfil->users_count ?? 0,
            'permissoes' => $perfil->permissoes->pluck('chave')->sort()->values(),
        ];
    }
}
