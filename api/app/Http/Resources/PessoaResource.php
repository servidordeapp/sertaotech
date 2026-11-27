<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Pessoa;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Pessoa */
class PessoaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'nome'     => $this->nome,
            'email'    => $this->email,
            'whatsapp' => $this->whatsapp,
            'empresa'  => $this->empresa,
            'cargo'    => $this->cargo,
            'linkedin' => $this->linkedin,
            'cidade'   => $this->cidade,
            'uf'       => $this->uf,
            'genero'   => $this->genero,
            'minibio'  => $this->minibio,
            'foto_url' => $this->fotoUrl(),
        ];
    }
}
