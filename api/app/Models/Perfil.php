<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Conjunto de permissões que se atribui a usuários. `admin` é protegido e tem acesso total. */
class Perfil extends Model
{
    use PertenceAoTenant;
    public const ADMIN = 'admin';

    protected $table = 'perfis';

    protected $fillable = ['nome', 'descricao'];

    protected function casts(): array
    {
        return ['eh_admin' => 'boolean'];
    }

    /** @return BelongsToMany<Permissao, $this> */
    public function permissoes(): BelongsToMany
    {
        return $this->belongsToMany(Permissao::class, 'perfil_permissao', 'perfil_id', 'permissao_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'perfil_user', 'perfil_id', 'user_id');
    }

    public function ehAdmin(): bool
    {
        return (bool) $this->eh_admin;
    }
}
