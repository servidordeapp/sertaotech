<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Tenancy\TenantAtual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Login do painel por sessão (Sanctum em modo SPA): o navegador guarda o
 * cookie, não há token no JavaScript. O cookie é host-only e tem nome por
 * tenant (`st_{slug}_sessao`, ver OrigensPermitidas). O login só enxerga os
 * usuários do tenant do endereço (escopo de `User`).
 */
class SessaoController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // No host da plataforma só entra superadmin; num tenant, só gente do tenant (escopo de `User`).
        $credenciais = $request->only('email', 'password');

        if (app(TenantAtual::class)->obter() === null) {
            $credenciais['superadmin'] = true;
        }

        if (! Auth::attempt($credenciais)) {
            // Mensagem única para e-mail inexistente e senha errada: não conta
            // a quem tentar se aquele e-mail tem conta no painel.
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Troca o ID da sessão depois do login, contra fixation.
        $request->session()->regenerate();

        return self::resposta($this->usuarioDe($request));
    }

    public function me(Request $request): JsonResponse
    {
        return self::resposta($this->usuarioDe($request));
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    public static function resposta(User $usuario): JsonResponse
    {
        $tenant = app(TenantAtual::class)->obter();

        return response()->json([
            'tenant'         => $tenant === null ? null : ['slug' => $tenant->slug, 'nome' => $tenant->nome],
            'marca'          => $tenant?->marca,
            'id'             => $usuario->id,
            'nome'           => $usuario->name,
            'email'          => $usuario->email,
            'perfil'         => $usuario->perfilPrincipal(),
            'admin'          => $usuario->ehAdmin(),
            'superadmin'     => $usuario->superadmin,
            'permissoes'     => $usuario->permissoes(),
            'tipos_visiveis' => $usuario->tiposVisiveis(),
            'foto_url'       => $usuario->fotoUrl(),
        ]);
    }

    private function usuarioDe(Request $request): User
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return $usuario;
    }
}
