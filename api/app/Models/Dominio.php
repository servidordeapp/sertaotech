<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Endereço que resolve para um tenant. Sem escopo: é por ele que se descobre o
 * tenant (`tenant_id` nulo = plataforma).
 *
 * @property int|null $tenant_id
 * @property string $host
 * @property string $tipo
 */
class Dominio extends Model
{
    protected $table = 'dominios';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['principal' => 'boolean'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
