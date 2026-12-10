<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Permissao;
use Illuminate\Http\JsonResponse;

/** As permissões vêm do código (config/permissoes.php): aqui só se lê. */
class PermissoesController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Permissao::query()->orderBy('id')->get(['chave', 'modulo', 'descricao'])]);
    }
}
