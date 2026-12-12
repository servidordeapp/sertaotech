<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um produtor de eventos. É o dono, não pertence a ninguém: sem escopo.
 *
 * @property int $id
 * @property string $slug
 * @property string $nome
 * @property string $situacao
 * @property string $tipo_pessoa
 * @property string|null $documento
 * @property string $fuso
 * @property string $prefixo_certificado
 * @property array<string, string|null>|null $marca
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    public const PESSOA_FISICA = 'pf';

    public const PESSOA_JURIDICA = 'pj';

    public const ATIVO = 'ativo';

    public const SUSPENSO = 'suspenso';

    public const ENCERRADO = 'encerrado';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            // CPF é dado pessoal (LGPD): cifrado em repouso, não se busca por ele.
            'documento'    => 'encrypted',
            'emails_aviso' => 'array',
            'modulos'      => 'array',
            'marca'        => 'array',
            'encerrado_em' => 'datetime',
        ];
    }

    /** @return HasMany<Dominio, $this> */
    public function dominios(): HasMany
    {
        return $this->hasMany(Dominio::class);
    }

    /** @return HasMany<Evento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(Evento::class);
    }

    public function ehPessoaFisica(): bool
    {
        return $this->tipo_pessoa === self::PESSOA_FISICA;
    }

    /** Endereço do painel (`https://host`), pelo domínio principal; nulo se o tenant não tem. */
    public function urlDoPainel(): ?string
    {
        $host = $this->dominios()->where('tipo', 'painel')->orderByDesc('principal')->value('host');

        return is_string($host) ? self::esquema().'://'.$host : null;
    }

    /** Endereço do painel da plataforma (superadmin). */
    public static function urlDaPlataforma(): string
    {
        return self::esquema().'://'.config()->string('tenancy.host_plataforma', '');
    }

    private static function esquema(): string
    {
        return parse_url(config()->string('app.url'), PHP_URL_SCHEME) ?: 'https';
    }

    public function estaAtivo(): bool
    {
        return $this->situacao === self::ATIVO;
    }
}
