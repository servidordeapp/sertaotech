<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\AceitaContextoDePlataforma;
use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * Uma linha por ato sobre dado pessoal (export da lista, consulta de LGPD,
 * anonimização) ou sobre dinheiro (`orcamento.*`). Não tem update nem delete de
 * propósito.
 */
class Auditoria extends Model implements AceitaContextoDePlataforma
{
    use PertenceAoTenant;
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['via_plataforma' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** `$userId`: quem agiu quando não há sessão (aceitar convite, redefinir senha). */
    public static function registra(Request $request, string $acao, ?string $alvo = null, ?int $userId = null): void
    {
        self::create([
            'user_id' => $userId ?? $request->user()?->getAuthIdentifier(),
            'acao'    => $acao,
            'alvo'    => $alvo,
            'ip'      => $request->ip(),
            // Conta da plataforma agindo (criar tenant, entrar num tenant com X-Tenant).
            'via_plataforma' => $request->user()?->getAttribute('superadmin') === true,
        ]);
    }
}
