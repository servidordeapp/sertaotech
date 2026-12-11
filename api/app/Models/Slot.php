<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Horário do cronograma, num local e (opcionalmente) numa trilha.
 *
 * @property int $edicao_id
 * @property Carbon $dia
 * @property string $inicio
 * @property string $fim
 * @property int|null $palestrante_id
 * @property string|null $ocupante
 * @property-read Edicao $edicao
 * @property-read Palestrante|null $palestrante
 */
class Slot extends Model
{
    use PertenceAoTenant;
    protected $table = 'slots';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['dia' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Edicao, $this> */
    public function edicao(): BelongsTo
    {
        return $this->belongsTo(Edicao::class);
    }

    /** @return BelongsTo<Palestrante, $this> */
    public function palestrante(): BelongsTo
    {
        return $this->belongsTo(Palestrante::class);
    }

    public function livre(): bool
    {
        return $this->palestrante_id === null && ($this->ocupante === null || $this->ocupante === '');
    }

    /**
     * Slots do mesmo dia que se sobrepõem ao intervalo. Encostar não conta:
     * 10:00–11:00 e 11:00–12:00 convivem. Horários sempre gravados como `H:i`.
     *
     * @param  Builder<Slot>  $consulta
     * @return Builder<Slot>
     */
    public function scopeSobrepostos(Builder $consulta, string $dia, string $inicio, string $fim): Builder
    {
        return $consulta->whereDate('dia', $dia)->where('inicio', '<', $fim)->where('fim', '>', $inicio);
    }
}
