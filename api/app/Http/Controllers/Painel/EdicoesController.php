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

    /**
     * Cada meta é de um módulo: quem não gerencia o módulo não mexe na meta dele.
     * Ingressos ainda não têm permissão de gerir (só de ver, por tipo de inscrição): ficam com o admin.
     */
    private const PERMISSAO_DA_META = [
        'meta_palestrantes'     => 'palestrantes.gerir',
        'meta_receita_centavos' => 'receitas.gerir',
        'meta_inscritos'        => 'painel-admin',
        'metas_ingressos'       => 'painel-admin',
    ];

    /**
     * Metas da edição, cadastradas pelo dashboard. Nulo apaga a meta, e a lista
     * vazia de metas por ingresso também. Devolve só o que foi enviado.
     */
    public function metas(Request $request, Edicao $edicao): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        abort_unless($edicao->editavelPor($usuario), 403, 'Esta edição está encerrada: só leitura.');

        abort_unless($request->hasAny(array_keys(self::PERMISSAO_DA_META)), 422, 'Informe ao menos uma meta.');

        foreach (self::PERMISSAO_DA_META as $campo => $permissao) {
            abort_if($request->has($campo) && $usuario->cannot($permissao), 403);
        }

        /** @var array<string, mixed> $metas */
        $metas = $request->validate([
            'meta_palestrantes'      => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'meta_receita_centavos'  => ['sometimes', 'nullable', 'integer', 'min:1', 'max:2000000000'],
            'meta_inscritos'         => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'metas_ingressos'        => ['sometimes', 'nullable', 'array', 'max:20'],
            'metas_ingressos.*.tipo' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'metas_ingressos.*.meta' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        if (array_key_exists('metas_ingressos', $metas)) {
            $metas['metas_ingressos'] = $metas['metas_ingressos'] ?: null;
        }

        $edicao->update($metas);

        return response()->json($edicao->only(array_keys($metas)));
    }
}
