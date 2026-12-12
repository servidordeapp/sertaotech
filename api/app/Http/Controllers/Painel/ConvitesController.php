<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Convite;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Aceite de convite (rota pública, token de uso único): define a senha e cria a conta no
 * tenant do convite. Token desconhecido, de outro tenant, usado ou vencido dá o mesmo 410.
 */
class ConvitesController extends Controller
{
    public function aceitar(Request $request, string $token): JsonResponse
    {
        $convite = Convite::query()->where('token_hash', hash('sha256', $token))->whereNull('aceito_em')->where('expira_em', '>', now())->first()
            ?? abort(410, __('app.convite_invalido'));

        /** @var array{name?: string|null, senha: string} $dados */
        $dados = $request->validate([
            'name'  => [Rule::requiredIf($convite->nome === null), 'nullable', 'string', 'max:120'],
            'senha' => ['required', 'string', 'confirmed', Password::min(12)],
        ]);

        if (User::query()->where('email', $convite->email)->exists()) {
            return response()->json(['message' => __('app.convite_email_em_uso'), 'errors' => ['email' => [__('app.convite_email_em_uso')]]], 422);
        }

        $usuario = DB::transaction(function () use ($convite, $dados): User {
            $usuario = User::query()->create(['name' => $dados['name'] ?? $convite->nome, 'email' => $convite->email, 'password' => $dados['senha']]);
            $usuario->sincronizaPerfis([$convite->perfil_id]);
            $convite->update(['aceito_em' => now()]);

            return $usuario;
        });

        Auditoria::registra($request, 'convites.aceitou', $usuario->email, $usuario->id);

        return response()->json(['ok' => true], 201);
    }
}
