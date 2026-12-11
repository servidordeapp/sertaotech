<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Database\Factories\IdeiaComentarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $ideia_id
 * @property int|null $user_id
 * @property string $corpo
 * @property-read Ideia $ideia
 * @property-read User|null $autor
 */
class IdeiaComentario extends Model
{
    use PertenceAoTenant;
    /** @use HasFactory<IdeiaComentarioFactory> */
    use HasFactory;

    protected $table = 'ideia_comentarios';

    protected $guarded = [];

    /** @return BelongsTo<Ideia, $this> */
    public function ideia(): BelongsTo
    {
        return $this->belongsTo(Ideia::class);
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
