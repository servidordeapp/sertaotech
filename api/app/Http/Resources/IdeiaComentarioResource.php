<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\IdeiaComentario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IdeiaComentario */
class IdeiaComentarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'corpo'     => $this->corpo,
            'autor'     => $this->autor?->name,
            'autor_id'  => $this->user_id,
            'foto_url'  => $this->autor?->fotoUrl(),
            'meu'       => $this->user_id !== null && $this->user_id === $request->user()?->getAuthIdentifier(),
            'criado_em' => $this->created_at?->toISOString(),
            'editado'   => $this->updated_at?->timestamp !== $this->created_at?->timestamp,
        ];
    }
}
