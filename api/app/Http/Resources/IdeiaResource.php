<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Ideia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ideia */
class IdeiaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->getAuthIdentifier();

        return [
            'id'                      => $this->id,
            'titulo'                  => $this->titulo,
            'descricao'               => $this->descricao,
            'tipo'                    => $this->tipo,
            'categoria'               => $this->categoria,
            'status'                  => $this->status,
            'prioridade'              => $this->prioridade,
            'esforco'                 => $this->esforco,
            'responsavel_id'          => $this->responsavel_id,
            'prazo'                   => $this->prazo?->toDateString(),
            'atrasada'                => $this->atrasada(),
            'custo_estimado_centavos' => $this->custo_estimado_centavos,
            'referencias'             => $this->referencias ?? [],
            'checklist'               => $this->checklist ?? [],
            'votos'                   => $this->votos->count(),
            'votei'                   => $this->votos->contains('id', $userId),
            'comentarios'             => $this->comentarios_count ?? 0,
            'criada_em'               => $this->created_at?->toISOString(),
        ];
    }
}
