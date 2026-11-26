<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Palestrante;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Palestrante */
class PalestranteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'waitlist_entry_id'     => $this->waitlist_entry_id,
            'origem'                => $this->origem,
            'responsavel_id'        => $this->responsavel_id,
            'nome'                  => $this->nome,
            'email'                 => $this->email,
            'whatsapp'              => $this->whatsapp,
            'empresa'               => $this->empresa,
            'cargo'                 => $this->cargo,
            'linkedin'              => $this->linkedin,
            'cidade'                => $this->cidade,
            'uf'                    => $this->uf,
            'genero'                => $this->genero,
            'minibio'               => $this->minibio,
            'foto_url'              => $this->fotoUrl(),
            'trilha'                => $this->trilha,
            'formato'               => $this->formato,
            'titulo_proposta'       => $this->titulo_proposta,
            'resumo'                => $this->resumo,
            'status'                => $this->status,
            'motivo_saida'          => $this->motivo_saida,
            'proximo_contato'       => $this->proximo_contato?->toDateString(),
            'cache_centavos'        => $this->cache_centavos,
            'deslocamento_centavos' => $this->deslocamento_centavos,
            'hospedagem_centavos'   => $this->hospedagem_centavos,
            'noites'                => $this->noites,
            'precisa_passagem'      => $this->precisa_passagem,
            'restricao_alimentar'   => $this->restricao_alimentar,
            'acessibilidade'        => $this->acessibilidade,
            'termo_imagem_em'       => $this->termo_imagem_em?->toDateString(),
            'anotacoes'             => $this->anotacoes,
        ];
    }
}
