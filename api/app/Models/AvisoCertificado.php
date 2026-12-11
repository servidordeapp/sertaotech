<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Database\Factories\AvisoCertificadoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Um aviso de certificado por e-mail em cada edição. `enviado_em` nulo: na fila.
 *
 * @property int $edicao_id
 * @property string $email
 */
class AvisoCertificado extends Model
{
    /** @use HasFactory<AvisoCertificadoFactory> */
    use HasFactory;
    use PertenceAoTenant;

    protected $table = 'avisos_certificado';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['enviado_em' => 'datetime'];
    }
}
