<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Cadastro de quem entra no painel e vínculo com perfis. Só admin (rota).
 *
 * Ninguém altera os próprios perfis nem se apaga: como só admin chega aqui, isso
 * garante que sempre sobra um admin.
 */
class UsuariosController extends Controller
{
    public function index(): JsonResponse
    {
        $usuarios = User::query()->where('superadmin', false)->with('perfis:perfis.id,perfis.nome')->orderBy('name')->get();

        return response()->json(['data' => $usuarios->map(fn (User $usuario): array => $this->formata($usuario))]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $this->valida($request);

        $usuario = User::create(['name' => $dados['name'], 'email' => $dados['email'], 'password' => $dados['password'] ?? '']);
        $usuario->sincronizaPerfis($dados['perfis']);

        Auditoria::registra($request, 'usuarios.criou', $usuario->email);

        return response()->json($this->formata($usuario->load('perfis')), 201);
    }

    public function update(Request $request, User $usuario): JsonResponse
    {
        $dados = $this->valida($request, $usuario);

        if ($request->user()?->is($usuario)) {
            $atuais = $usuario->perfis()->pluck('perfis.id')->sort()->values()->all();
            $novos  = collect($dados['perfis'])->sort()->values()->all();

            if ($atuais !== $novos) {
                throw ValidationException::withMessages(['perfis' => 'Você não pode alterar os próprios perfis.']);
            }
        }

        $usuario->fill(['name' => $dados['name'], 'email' => $dados['email']]);

        if (isset($dados['password'])) {
            $usuario->password = $dados['password'];
        }

        $usuario->save();
        $usuario->sincronizaPerfis($dados['perfis']);

        Auditoria::registra($request, 'usuarios.editou', $usuario->email);

        return response()->json($this->formata($usuario->load('perfis')));
    }

    public function destroy(Request $request, User $usuario): JsonResponse
    {
        abort_if($request->user()?->is($usuario) === true, 403, 'Você não pode apagar a própria conta.');
        // A auditoria restringe a exclusão: quem já agiu no painel deixa rastro e fica.
        abort_if(Auditoria::query()->where('user_id', $usuario->id)->exists(), 409, 'Este usuário tem histórico no painel e não pode ser apagado.');

        $usuario->delete();

        Auditoria::registra($request, 'usuarios.apagou', $usuario->email);

        return response()->json(['ok' => true]);
    }

    /** @return array{name: string, email: string, password?: string, perfis: list<int>} */
    private function valida(Request $request, ?User $usuario = null): array
    {
        /** @var array{name: string, email: string, password?: string, perfis: list<int>} */
        return $request->validate([
            'name'     => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190', Rule::unique('users', 'email')->where('tenant_id', app(\App\Tenancy\TenantAtual::class)->exigir()->id)->ignore($usuario)],
            'password' => [$usuario === null ? 'required' : 'nullable', Password::min(12)],
            'perfis'   => ['required', 'array', 'min:1'],
            'perfis.*' => ['integer', Rule::exists('perfis', 'id')->where('tenant_id', app(\App\Tenancy\TenantAtual::class)->exigir()->id)],
        ]);
    }

    /** @return array<string, mixed> */
    private function formata(User $usuario): array
    {
        return [
            'id'       => $usuario->id,
            'nome'     => $usuario->name,
            'email'    => $usuario->email,
            'foto_url' => $usuario->fotoUrl(),
            'perfis'   => $usuario->perfis->map(fn ($perfil): array => ['id' => $perfil->id, 'nome' => $perfil->nome])->sortBy('id')->values(),
        ];
    }
}
