<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\EmailEnviado;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

/**
 * O que saiu de e-mail. Só admin: é o evento inteiro, não o recorte de um
 * tipo de inscrição.
 */
class EmailsController extends Controller
{
    /** @return LengthAwarePaginator<int, object> */
    public function index(Request $request): LengthAwarePaginator
    {
        $request->validate([
            'busca'      => ['sometimes', 'string', 'max:120'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        // toBase: linhas cruas como antes, já com o escopo do tenant aplicado.
        $consulta = EmailEnviado::query()->toBase()->orderByDesc('enviado_em');

        $busca = trim($request->string('busca')->toString());
        if ($busca !== '') {
            $consulta->where(function (Builder $filtro) use ($busca): void {
                $filtro->where('para', 'like', '%'.$busca.'%')
                    ->orWhere('assunto', 'like', '%'.$busca.'%');
            });
        }

        return $consulta->paginate($request->integer('por_pagina') ?: 25)->withQueryString();
    }
}
