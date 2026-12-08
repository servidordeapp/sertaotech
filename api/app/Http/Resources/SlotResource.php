<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Palestrante;
use App\Models\Pessoa;
use App\Models\Slot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Slot */
class SlotResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $palestrante = $this->palestrante;
        /** @var Pessoa|Palestrante|null $perfil */
        $perfil = $palestrante === null ? null : ($palestrante->pessoa ?? $palestrante);

        return [
            'id'          => $this->id,
            'dia'         => $this->dia->format('Y-m-d'),
            'inicio'      => substr($this->inicio, 0, 5),
            'fim'         => substr($this->fim, 0, 5),
            'local'       => $this->local,
            'trilha'      => $this->trilha,
            'ocupante'    => $this->ocupante,
            'observacao'  => $this->observacao,
            'livre'       => $this->livre(),
            'palestrante' => $palestrante === null ? null : [
                'id'         => $palestrante->id,
                'nome'       => $perfil?->nome,
                'empresa'    => $perfil?->empresa,
                'titulo'     => $palestrante->titulo_proposta,
                'confirmado' => in_array($palestrante->status, Palestrante::CONFIRMADAS, true),
            ],
        ];
    }
}
