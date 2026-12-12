<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TemFoto;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Tenancy\AceitaContextoDePlataforma;
use App\Tenancy\PertenceAoTenant;
use App\Tenancy\TenantAtual;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password', 'foto_caminho'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements AceitaContextoDePlataforma
{
    use PertenceAoTenant;
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use TemFoto;
    use Notifiable;

    /**
     * Perfis e permissões, carregados uma vez por instância (uma query) e
     * reaproveitados por todos os Gates da request. Sem cache entre requests:
     * mudar perfil vale na hora.
     *
     * @var array{admin: bool, perfis: list<string>, permissoes: list<string>}|null
     */
    private ?array $acesso = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'superadmin'        => 'boolean',
        ];
    }

    /** @return BelongsToMany<Perfil, $this> */
    public function perfis(): BelongsToMany
    {
        return $this->belongsToMany(Perfil::class, 'perfil_user', 'user_id', 'perfil_id');
    }

    /** @param list<int> $ids */
    public function sincronizaPerfis(array $ids): void
    {
        $this->perfis()->sync($ids);
        $this->acesso = null;
    }

    public function refresh(): static
    {
        $this->acesso = null;

        return parent::refresh();
    }

    /** Admin tem acesso total: passa por qualquer permissão, inclusive as futuras. */
    public function ehAdmin(): bool
    {
        return $this->acesso()['admin'];
    }

    public function temPermissao(string $chave): bool
    {
        $acesso = $this->acesso();

        return $acesso['admin'] || in_array($chave, $acesso['permissoes'], true);
    }

    /** @return list<string> */
    public function permissoes(): array
    {
        return $this->acesso()['permissoes'];
    }

    /** Primeiro perfil, o que o painel mostra e usa para escolher o dashboard. */
    public function perfilPrincipal(): ?string
    {
        return $this->acesso()['perfis'][0] ?? null;
    }

    /** @return list<string> */
    public function tiposVisiveis(): array
    {
        return array_values(array_filter(
            WaitlistEntry::TIPOS,
            fn (string $tipo): bool => $this->temPermissao('inscricoes.tipo.'.$tipo),
        ));
    }

    /**
     * Quem tem a permissão por algum perfil (ou é admin).
     *
     * @param Builder<User> $consulta
     */
    #[Scope]
    protected function comPermissao(Builder $consulta, string $chave): void
    {
        $consulta->whereHas('perfis', fn (Builder $perfil): Builder => $perfil
            ->where('eh_admin', true)
            ->orWhereHas('permissoes', fn (Builder $permissao): Builder => $permissao->where('chave', $chave)));
    }

    /** @return array{admin: bool, perfis: list<string>, permissoes: list<string>} */
    private function acesso(): array
    {
        return $this->acesso ??= $this->carregaAcesso();
    }

    /** @return array{admin: bool, perfis: list<string>, permissoes: list<string>} */
    private function carregaAcesso(): array
    {
        $perfis     = [];
        $permissoes = [];

        $linhas = DB::table('perfil_user as pu')
            ->join('perfis as p', 'p.id', '=', 'pu.perfil_id')
            ->leftJoin('perfil_permissao as pp', 'pp.perfil_id', '=', 'p.id')
            ->leftJoin('permissoes as pm', 'pm.id', '=', 'pp.permissao_id')
            ->where('pu.user_id', $this->getKey())
            ->orderBy('p.id')
            ->get(['p.nome as perfil', 'p.eh_admin', 'pm.chave']);

        $admin = false;

        foreach ($linhas as $linha) {
            if (is_string($linha->perfil)) {
                $perfis[$linha->perfil] = $linha->perfil;
                $admin                  = $admin || (bool) $linha->eh_admin;
            }

            if (is_string($linha->chave)) {
                $permissoes[$linha->chave] = $linha->chave;
            }
        }

        // Superadmin dentro de um tenant (X-Tenant) age como o administrador dele.
        $admin = $admin || ($this->superadmin && app(TenantAtual::class)->viaPlataforma());

        return [
            'admin'      => $admin,
            'perfis'     => array_values($perfis),
            'permissoes' => $admin ? array_map('strval', array_keys(config()->array('permissoes.permissoes'))) : array_values($permissoes),
        ];
    }
}
