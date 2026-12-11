<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Database\Factories\EmailEnviadoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma linha por e-mail que o provedor aceitou. Sem `updated_at`: só se grava.
 *
 * @property string $para
 * @property string $assunto
 */
class EmailEnviado extends Model
{
    /** @use HasFactory<EmailEnviadoFactory> */
    use HasFactory;
    use PertenceAoTenant;

    public $timestamps = false;

    protected $table = 'emails_enviados';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['enviado_em' => 'datetime'];
    }
}
