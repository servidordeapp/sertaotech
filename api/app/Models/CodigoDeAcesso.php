<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Database\Factories\CodigoDeAcessoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Código de 6 dígitos para entrar no app do participante: vale 10 minutos, uma
 * vez, e 5 erros o bloqueiam. Só o hash fica guardado.
 *
 * @property int $id
 * @property string $email
 * @property string $codigo_hash
 * @property Carbon $expira_em
 * @property int $tentativas
 * @property Carbon|null $usado_em
 */
class CodigoDeAcesso extends Model
{
    use PertenceAoTenant;
    /** @use HasFactory<CodigoDeAcessoFactory> */
    use HasFactory;

    public const VALIDADE_EM_MINUTOS = 10;

    public const MAXIMO_DE_TENTATIVAS = 5;

    protected $table = 'codigos_acesso';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expira_em' => 'datetime', 'usado_em' => 'datetime'];
    }

    /** Apaga os códigos abertos do e-mail e cria um novo; devolve o código em claro. */
    public static function emite(string $email): string
    {
        self::query()->where('email', $email)->delete();

        $codigo = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        self::create([
            'email'       => $email,
            'codigo_hash' => Hash::make($codigo),
            'expira_em'   => now()->addMinutes(self::VALIDADE_EM_MINUTOS),
        ]);

        return $codigo;
    }

    /**
     * Confere e consome o código. Errado conta tentativa; usado, vencido ou
     * bloqueado falham sem dizer o motivo. O UPDATE condicional impede que dois
     * pedidos simultâneos usem o mesmo código.
     */
    public static function consome(string $email, string $codigo): bool
    {
        $registro = self::query()
            ->where('email', $email)
            ->whereNull('usado_em')
            ->where('expira_em', '>', now())
            ->where('tentativas', '<', self::MAXIMO_DE_TENTATIVAS)
            ->latest('id')
            ->first();

        if ($registro === null) {
            return false;
        }

        if (! Hash::check($codigo, $registro->codigo_hash)) {
            $registro->increment('tentativas');

            return false;
        }

        return self::query()->whereKey($registro->id)->whereNull('usado_em')->update(['usado_em' => now()]) === 1;
    }
}
