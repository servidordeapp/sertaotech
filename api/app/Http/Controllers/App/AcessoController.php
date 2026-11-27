<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticaParticipante;
use App\Jobs\EnviaCodigoDeAcesso;
use App\Models\CodigoDeAcesso;
use App\Models\SessaoParticipante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Entrada e saída do participante no app. Sem cookie: sessão por token. */
class AcessoController extends Controller
{
    /** Sempre 202, exista ou não certificado: o app não revela quem participou. */
    public function acesso(Request $request): Response
    {
        $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);

        EnviaCodigoDeAcesso::dispatch(self::normaliza($request->string('email')->toString()));

        return response()->noContent(202);
    }

    public function verificar(Request $request): JsonResponse
    {
        /** @var array{email: string, codigo: string, aceite_versao: string, aparelho?: string|null} $dados */
        $dados = $request->validate([
            'email'         => ['required', 'email:rfc', 'max:254'],
            'codigo'        => ['required', 'string', 'max:10'],
            'aceite_versao' => ['required', 'string', 'max:30'],
            'aparelho'      => ['nullable', 'string', 'max:80'],
        ]);

        $email = self::normaliza($dados['email']);

        if (! CodigoDeAcesso::consome($email, trim($dados['codigo']))) {
            throw ValidationException::withMessages(['codigo' => __('app.codigo_invalido')]);
        }

        [$sessao, $token] = SessaoParticipante::abre($email, $dados['aceite_versao'], $dados['aparelho'] ?? null);

        return response()->json(['data' => [
            'token'     => $token,
            'email'     => $email,
            'expira_em' => $sessao->ultimo_uso_em->addDays(SessaoParticipante::INATIVIDADE_EM_DIAS)->toIso8601String(),
        ]]);
    }

    public function sair(Request $request): Response
    {
        /** @var SessaoParticipante $sessao */
        $sessao = $request->attributes->get(AutenticaParticipante::ATRIBUTO);

        $sessao->update(['revogada_em' => now()]);

        return response()->noContent();
    }

    private static function normaliza(string $email): string
    {
        return Str::lower(trim($email));
    }
}
