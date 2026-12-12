<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Mail\RedefinirSenha;
use App\Models\Auditoria;
use App\Models\RedefinicaoSenha;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantAtual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Recuperação de senha (rotas públicas). A conta é procurada só no tenant do endereço (ou entre
 * os superadmins, no host da plataforma), e a resposta do pedido é a mesma exista ou não a conta.
 */
class SenhaController extends Controller
{
    public function esqueci(Request $request): JsonResponse
    {
        /** @var array{email: string} $validado */
        $validado = $request->validate(['email' => ['required', 'email']]);
        $email    = Str::lower($validado['email']);

        $tenant  = app(TenantAtual::class)->obter();
        $usuario = $tenant === null
            ? User::query()->where('superadmin', true)->where('email', $email)->first()
            : User::query()->where('email', $email)->first();

        if ($usuario !== null) {
            $token = Str::random(48);

            RedefinicaoSenha::query()->create([
                'email'      => $usuario->email,
                'token_hash' => hash('sha256', $token),
                'expira_em'  => now()->addMinutes(RedefinicaoSenha::VALIDADE_EM_MINUTOS),
            ]);

            $base = $tenant === null ? Tenant::urlDaPlataforma() : $tenant->urlDoPainel();

            Mail::to($usuario->email)->queue(new RedefinirSenha($tenant === null ? 'Plataforma' : $tenant->nome, "{$base}/redefinir-senha?token={$token}"));
        }

        return response()->json(['message' => __('app.senha_pedido_recebido')], 202);
    }

    public function redefinir(Request $request): JsonResponse
    {
        /** @var array{token: string, senha: string} $dados */
        $dados = $request->validate([
            'token' => ['required', 'string'],
            'senha' => ['required', 'string', 'confirmed', Password::min(12)],
        ]);

        $pedido = RedefinicaoSenha::query()->where('token_hash', hash('sha256', $dados['token']))->whereNull('usada_em')->where('expira_em', '>', now())->first()
            ?? abort(410, __('app.senha_token_invalido'));

        $usuario = User::query()->where('email', $pedido->email)->first() ?? abort(410, __('app.senha_token_invalido'));

        DB::transaction(function () use ($pedido, $usuario, $dados): void {
            // O cast `hashed` do modelo faz o hash; trocar o remember_token derruba o "lembrar de mim".
            $usuario->forceFill(['password' => $dados['senha'], 'remember_token' => Str::random(60)])->save();
            $pedido->update(['usada_em' => now()]);
            DB::table('sessions')->where('user_id', $usuario->id)->delete();
        });

        Auditoria::registra($request, 'senha.redefiniu', $usuario->email, $usuario->id);

        return response()->json(['ok' => true]);
    }
}
