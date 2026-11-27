<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Palestrante;
use App\Models\Pessoa;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Palestrante */
class PalestranteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // O perfil é da pessoa; ficha ainda sem pessoa mostra o que guardou.
        /** @var Pessoa|Palestrante $perfil */
        $perfil = $this->pessoa ?? $this->resource;

        return [
            'id'                    => $this->id,
            'waitlist_entry_id'     => $this->waitlist_entry_id,
            'origem'                => $this->origem,
            'responsavel_id'        => $this->responsavel_id,
            'nome'                  => $perfil->nome,
            'email'                 => $this->email,
            'whatsapp'              => $perfil->whatsapp,
            'empresa'               => $perfil->empresa,
            'cargo'                 => $perfil->cargo,
            'linkedin'              => $perfil->linkedin,
            'cidade'                => $perfil->cidade,
            'uf'                    => $perfil->uf,
            'genero'                => $perfil->genero,
            'minibio'               => $perfil->minibio,
            'foto_url'              => $perfil->fotoUrl(),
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
