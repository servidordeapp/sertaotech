<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Item do backlog da edição: uma ideia a avaliar ou uma ação a executar.
 *
 * @property int $edicao_id
 * @property string $titulo
 * @property string|null $descricao
 * @property string $tipo
 * @property string $categoria
 * @property string $status
 * @property string $prioridade
 * @property string|null $esforco
 * @property int|null $responsavel_id
 * @property Carbon|null $prazo
 * @property int|null $custo_estimado_centavos
 * @property list<array{rotulo: string|null, url: string}>|null $referencias
 * @property list<array{texto: string, feito: bool}>|null $checklist
 * @property-read Edicao $edicao
 * @property-read User|null $responsavel
 */
class Ideia extends Model
{
    use PertenceAoTenant;
    public const TIPOS = ['ideia', 'acao'];

    public const CATEGORIAS = ['programacao', 'patrocinio', 'marketing', 'comunidade', 'infraestrutura', 'financeiro', 'outro'];

    public const STATUS = ['nova', 'avaliando', 'aprovada', 'andamento', 'concluida', 'descartada'];

    /** Fora do jogo: não conta como pendente nem como atrasada. */
    public const ENCERRADAS = ['concluida', 'descartada'];

    public const PRIORIDADES = ['baixa', 'media', 'alta'];

    public const ESFORCOS = ['baixo', 'medio', 'alto'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['prazo' => 'date:Y-m-d', 'referencias' => 'array', 'checklist' => 'array'];
    }

    /** @return BelongsTo<Edicao, $this> */
    public function edicao(): BelongsTo
    {
        return $this->belongsTo(Edicao::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function votos(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ideia_votos');
    }

    /** @return HasMany<IdeiaComentario, $this> */
    public function comentarios(): HasMany
    {
        return $this->hasMany(IdeiaComentario::class);
    }

    public function atrasada(): bool
    {
        return $this->prazo !== null && ! in_array($this->status, self::ENCERRADAS, true) && $this->prazo->isBefore(today());
    }
}
