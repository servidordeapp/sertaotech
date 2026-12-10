<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Chave fixa do código (`modulo.acao`). Vem de config/permissoes.php, não de tela. */
class Permissao extends Model
{
    public $timestamps = false;

    protected $table = 'permissoes';

    protected $guarded = [];

    /** @return BelongsToMany<Perfil, $this> */
    public function perfis(): BelongsToMany
    {
        return $this->belongsToMany(Perfil::class, 'perfil_permissao', 'permissao_id', 'perfil_id');
    }
}
