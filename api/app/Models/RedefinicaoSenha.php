<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\AceitaContextoDePlataforma;
use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;

/** Pedido de nova senha. O token só existe em hash; `tenant_id` nulo é a conta do superadmin. */
class RedefinicaoSenha extends Model implements AceitaContextoDePlataforma
{
    use PertenceAoTenant;

    public const UPDATED_AT = null;

    public const VALIDADE_EM_MINUTOS = 60;

    protected $table = 'redefinicoes_senha';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expira_em' => 'datetime', 'usada_em' => 'datetime'];
    }
}
