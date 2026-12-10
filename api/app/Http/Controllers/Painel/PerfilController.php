<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\Password;

/** O próprio usuário do painel mexendo na própria conta: nome, senha e foto. */
class PerfilController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $request->validate(['nome' => ['required', 'string', 'max:120']]);

        $this->usuario($request)->update(['name' => $request->string('nome')->toString()]);

        Auditoria::registra($request, 'perfil.alterou', '#'.$this->usuario($request)->id);

        return SessaoController::resposta($this->usuario($request));
    }

    public function senha(Request $request): JsonResponse
    {
        $request->validate([
            'senha_atual' => ['required', 'string', 'current_password:web'],
            'senha'       => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        // O cast `hashed` do modelo faz o hash.
        $this->usuario($request)->update(['password' => $request->string('senha')->toString()]);

        Auditoria::registra($request, 'perfil.trocou-senha', '#'.$this->usuario($request)->id);

        return response()->json(['ok' => true]);
    }

    /** Sem SVG: é imagem que o navegador abre. */
    public function anexarFoto(Request $request): JsonResponse
    {
        $request->validate(['arquivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        /** @var UploadedFile $arquivo */
        $arquivo = $request->file('arquivo');

        $usuario = $this->usuario($request);
        $usuario->guardaFoto($arquivo);

        Auditoria::registra($request, 'perfil.foto', '#'.$usuario->id);

        return SessaoController::resposta($usuario);
    }

    public function removerFoto(Request $request): JsonResponse
    {
        $usuario = $this->usuario($request);
        $usuario->apagaFoto();

        Auditoria::registra($request, 'perfil.removeu-foto', '#'.$usuario->id);

        return SessaoController::resposta($usuario);
    }

    private function usuario(Request $request): User
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return $usuario;
    }
}
