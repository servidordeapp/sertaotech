<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Database\Factories\SessaoParticipanteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Um aparelho autenticado no app do participante, por e-mail. Separada do
 * cookie do painel: nenhuma rota do painel aceita este token.
 *
 * @property int $id
 * @property string $email
 * @property string $token_hash
 * @property string $aceite_versao
 * @property Carbon $aceite_em
 * @property string|null $aparelho
 * @property Carbon $ultimo_uso_em
 * @property Carbon|null $revogada_em
 */
class SessaoParticipante extends Model
{
    use PertenceAoTenant;
    /** @use HasFactory<SessaoParticipanteFactory> */
    use HasFactory;

    public const INATIVIDADE_EM_DIAS = 90;

    protected $table = 'sessoes_participante';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aceite_em' => 'datetime', 'ultimo_uso_em' => 'datetime', 'revogada_em' => 'datetime'];
    }

    /** @return array{0: self, 1: string} a sessão e o token em claro, que só existe agora */
    public static function abre(string $email, string $aceiteVersao, ?string $aparelho): array
    {
        $token = Str::random(40);

        $sessao = self::create([
            'email'         => $email,
            'token_hash'    => self::hash($token),
            'aceite_versao' => $aceiteVersao,
            'aceite_em'     => now(),
            'aparelho'      => $aparelho,
            'ultimo_uso_em' => now(),
        ]);

        return [$sessao, $token];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** A sessão viva do token: não revogada e usada nos últimos 90 dias. */
    public static function doToken(string $token): ?self
    {
        return self::query()->vivas()->where('token_hash', self::hash($token))->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVivas(Builder $query): Builder
    {
        return $query->whereNull('revogada_em')
            ->where('ultimo_uso_em', '>', now()->subDays(self::INATIVIDADE_EM_DIAS));
    }
}
