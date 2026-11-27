<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Pessoa;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Linha da busca. `papeis` já vem filtrado pelo papel de quem consulta.
 *
 * @mixin Pessoa
 */
class PessoaResumoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'nome'    => $this->nome,
            'email'   => $this->email,
            'empresa' => $this->empresa,
            'papeis'  => $this->getAttribute('papeis'),
        ];
    }
}
