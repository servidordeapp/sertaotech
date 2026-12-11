<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;

/** Um voto por pessoa por ideia. Chave composta, sem id. */
class IdeiaVoto extends Model
{
    use PertenceAoTenant;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'ideia_votos';

    protected $guarded = [];
}
