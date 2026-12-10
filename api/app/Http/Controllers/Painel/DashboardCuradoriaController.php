<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\IdeiaResource;
use App\Http\Resources\PalestranteResource;
use App\Models\Edicao;
use App\Models\Ideia;
use App\Models\Palestrante;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Dashboard da curadoria: palestrantes, cronograma e ideias de uma edição.
 * Uma chamada só, como em `MetricasController`; cada bloco some (null) para
 * quem não tem a permissão da tela de origem.
 */
class DashboardCuradoriaController extends Controller
{
    private const FILA = 8;

    public function show(Request $request, Edicao $edicao): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $hoje    = Carbon::now(Edicao::FUSO)->toDateString();

        return response()->json([
            'hoje'         => $hoje,
            'meta'         => ['palestrantes' => $edicao->meta_palestrantes],
            'editavel'     => $edicao->editavelPor($usuario),
            'palestrantes' => $this->palestrantes($edicao, $hoje),
            'cronograma'   => $usuario->can('cronograma.ver') ? $this->cronograma($edicao) : null,
            'ideias'       => $usuario->can('ideias.ver') ? $this->ideias($edicao, $request) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function palestrantes(Edicao $edicao, string $hoje): array
    {
        $fichas = $edicao->palestrantes();

        /** @var array<string, int> $porEtapa */
        $porEtapa = (clone $fichas)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all();

        $noPalco = (clone $fichas)->whereIn('status', Palestrante::CONFIRMADAS);

        $contatos = (clone $fichas)
            ->whereNotNull('proximo_contato')
            ->whereDate('proximo_contato', '<=', $hoje)
            ->whereNotIn('status', ['palestrou', ...Palestrante::SAIDAS])
            ->orderBy('proximo_contato');

        $fila = (clone $contatos)->with('pessoa')->limit(self::FILA)->get();

        return [
            'por_etapa'        => $porEtapa,
            'no_palco'         => (clone $noPalco)->count(),
            'sem_termo'        => (clone $noPalco)->whereNull('termo_imagem_em')->count(),
            'precisa_passagem' => (clone $noPalco)->where('precisa_passagem', true)->count(),
            'contatos_total'   => $contatos->count(),
            'contatos'         => PalestranteResource::collection($fila)->resolve(),
            'lista_de_espera'  => $this->listaDeEspera($edicao),
        ];
    }

    /**
     * Candidatos do formulário do site que ainda não viraram ficha. Só a edição
     * em captação tem lista: nas encerradas ela é vazia, como na tela de palestrantes.
     *
     * @return array{total: int, itens: array<int, array<string, mixed>>}
     */
    private function listaDeEspera(Edicao $edicao): array
    {
        if (! $edicao->ehAtual()) {
            return ['total' => 0, 'itens' => []];
        }

        $pendentes = WaitlistEntry::query()
            ->where('tipo', 'palestrante')
            ->whereNull('anonimizado_em')
            ->whereNotIn('id', $edicao->palestrantes()->whereNotNull('waitlist_entry_id')->select('waitlist_entry_id'));

        $itens = (clone $pendentes)->latest()->limit(5)->get()->map(function (WaitlistEntry $inscricao): array {
            /** @var array<string, mixed> $dados */
            $dados = $inscricao->dados;

            return [
                'id'              => $inscricao->id,
                'nome'            => $inscricao->nome,
                'email'           => $inscricao->email,
                'whatsapp'        => $inscricao->whatsapp,
                'titulo_proposta' => $dados['tema'] ?? null,
                'linkedin'        => $dados['perfil_online'] ?? null,
            ];
        })->all();

        return ['total' => $pendentes->count(), 'itens' => $itens];
    }

    /** @return array{total: int, livres: int, dias: array<int, array{dia: string, total: int, livres: int}>} */
    private function cronograma(Edicao $edicao): array
    {
        $slots = $edicao->slots()->get(['dia', 'palestrante_id', 'ocupante']);

        $dias = $slots->groupBy(fn ($slot): string => $slot->dia->toDateString())->sortKeys()
            ->map(fn ($doDia, $dia): array => ['dia' => (string) $dia, 'total' => $doDia->count(), 'livres' => $doDia->filter->livre()->count()])
            ->values()->all();

        return ['total' => $slots->count(), 'livres' => $slots->filter->livre()->count(), 'dias' => $dias];
    }

    /** @return array<string, mixed> */
    private function ideias(Edicao $edicao, Request $request): array
    {
        $abertas = $edicao->ideias()->whereNotIn('status', Ideia::ENCERRADAS);

        $destaques = (clone $abertas)->with('votos:id')->withCount('comentarios')->get()
            ->sortBy([fn (Ideia $a, Ideia $b): int => $b->votos->count() <=> $a->votos->count(), ['id', 'asc']])
            ->take(5)->values();

        return [
            'por_status' => $edicao->ideias()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'atrasadas'  => (clone $abertas)->whereDate('prazo', '<', Carbon::now(Edicao::FUSO)->toDateString())->count(),
            'destaques'  => IdeiaResource::collection($destaques)->resolve($request),
        ];
    }
}
