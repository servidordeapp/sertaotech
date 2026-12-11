<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;

/** Convite para entrar num tenant com um perfil. O token só existe em hash. */
class Convite extends Model
{
    use PertenceAoTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expira_em' => 'datetime', 'aceito_em' => 'datetime'];
    }
}
