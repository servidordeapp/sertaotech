<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Database\Factories\EventoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A marca do evento ("Sertão Tech"); as edições são as realizações anuais.
 *
 * @property int $id
 * @property string $slug
 * @property string $nome
 */
class Evento extends Model
{
    /** @use HasFactory<EventoFactory> */
    use HasFactory;
    use PertenceAoTenant;

    protected $guarded = [];

    /** @return HasMany<Edicao, $this> */
    public function edicoes(): HasMany
    {
        return $this->hasMany(Edicao::class);
    }
}
