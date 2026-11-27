<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\SessaoParticipante;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sessão do app do participante: token opaco no `Authorization: Bearer`, sem
 * cookie. Guard próprio, de propósito fora do Sanctum: o token daqui não abre
 * rota do painel, e o cookie do painel não abre rota daqui.
 */
class AutenticaParticipante
{
    public const ATRIBUTO = 'sessao_participante';

    public function handle(Request $request, Closure $next): Response
    {
        $token  = $request->bearerToken();
        $sessao = $token === null || $token === '' ? null : SessaoParticipante::doToken($token);

        abort_if($sessao === null, 401, __('app.nao_autenticado'));

        // Renova no máximo a cada hora: evita uma escrita por requisição.
        if ($sessao->ultimo_uso_em->lt(now()->subHour())) {
            $sessao->update(['ultimo_uso_em' => now()]);
        }

        $request->attributes->set(self::ATRIBUTO, $sessao);

        /** @var Response $resposta */
        $resposta = $next($request);

        return $resposta;
    }
}
