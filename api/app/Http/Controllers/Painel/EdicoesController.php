<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Edicao;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EdicoesController extends Controller
{
    public function index(): JsonResponse
    {
        $edicoes = Edicao::query()->orderByDesc('ano')->get();

        return response()->json($edicoes->values()->map(fn (Edicao $edicao, int $posicao): array => [
            'ano'   => $edicao->ano,
            'atual' => $posicao === 0,
        ]));
    }

    /** Metas da edição, cadastradas pelo dashboard. Nulo apaga a meta. */
    public function metas(Request $request, Edicao $edicao): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($edicao->editavelPor($usuario), 403, 'Esta edição está encerrada: só leitura.');

        /** @var array<string, int|null> $metas */
        $metas = $request->validate([
            'meta_palestrantes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $edicao->update($metas);

        return response()->json(['meta_palestrantes' => $edicao->meta_palestrantes]);
    }
}
