<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\IdeiaComentarioResource;
use App\Models\Auditoria;
use App\Models\Ideia;
use App\Models\IdeiaComentario;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Comentários da ideia: mesma porta das ideias, o gate `painel-palestrantes`. */
class IdeiaComentariosController extends Controller
{
    public function index(Ideia $ideia): AnonymousResourceCollection
    {
        return IdeiaComentarioResource::collection($ideia->comentarios()->with('autor:id,name,foto_caminho')->get());
    }

    public function store(Request $request, Ideia $ideia): JsonResponse
    {
        $this->garanteEditavel($request, $ideia);

        $comentario = $ideia->comentarios()->create([...$this->valida($request), 'user_id' => $request->user()?->getAuthIdentifier()]);

        return (new IdeiaComentarioResource($comentario->load('autor:id,name,foto_caminho')))->response()->setStatusCode(201);
    }

    /** Só o autor edita o que escreveu. */
    public function update(Request $request, IdeiaComentario $comentario): IdeiaComentarioResource
    {
        $this->garanteEditavel($request, $comentario->ideia);

        abort_unless($comentario->user_id === $request->user()?->getAuthIdentifier(), 403, 'Só quem escreveu pode editar.');

        $comentario->update($this->valida($request));

        return new IdeiaComentarioResource($comentario->load('autor:id,name,foto_caminho'));
    }

    /** O autor apaga o seu; o admin modera qualquer um. */
    public function destroy(Request $request, IdeiaComentario $comentario): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $this->garanteEditavel($request, $comentario->ideia);

        abort_unless($usuario->ehAdmin() || $comentario->user_id === $usuario->id, 403, 'Só quem escreveu pode apagar.');

        $comentario->delete();

        if ($comentario->user_id !== $usuario->id) {
            Auditoria::registra($request, 'ideias.moderou-comentario', '#'.$comentario->id);
        }

        return response()->json(['ok' => true]);
    }

    /** @return array{corpo: string} */
    private function valida(Request $request): array
    {
        /** @var array{corpo: string} */
        return $request->validate(['corpo' => ['required', 'string', 'max:2000']]);
    }

    private function garanteEditavel(Request $request, Ideia $ideia): void
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($ideia->edicao->editavelPor($usuario), 403, 'Esta edição está encerrada: só leitura.');
    }
}
