<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReceitaResource;
use App\Models\Edicao;
use App\Models\FeedbackPatrocinador;
use App\Models\Receita;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard do comercial: funil de patrocínio, dinheiro a receber e feedback.
 * Uma chamada só, como o da curadoria; o bloco de feedback some (null) sem `feedbacks.ver`.
 */
class DashboardComercialController extends Controller
{
    private const FILA = 8;

    /** Negociação sem mexida há tanto tempo vira "parada". */
    private const DIAS_PARADA = 14;

    /** Etapas antes do fechamento: o dinheiro ainda é só uma conversa. */
    private const ABERTAS = ['prospeccao', 'proposta', 'negociacao'];

    /** Algumas dezenas de receitas por edição: agrupar em PHP custa menos que um SQL por número. */
    public function show(Request $request, Edicao $edicao): JsonResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();
        $hoje    = Carbon::now(Edicao::FUSO);

        $porEtapa = $edicao->receitas()->get(['status', 'valor_centavos'])->groupBy('status')
            ->map(fn (Collection $grupo): array => ['total' => $grupo->count(), 'valor_centavos' => $grupo->sum(fn (Receita $receita): int => $receita->valor_centavos)])
            ->all();

        return response()->json([
            'hoje'     => $hoje->toDateString(),
            'meta'     => ['receita_centavos' => $edicao->meta_receita_centavos],
            'editavel' => $edicao->editavelPor($usuario),
            'funil'    => [
                'por_etapa'       => $porEtapa,
                'contratado'      => $this->soma($porEtapa, Receita::CONTRATADAS),
                'pago'            => $this->soma($porEtapa, ['pago']),
                'em_negociacao'   => $this->soma($porEtapa, self::ABERTAS),
                'a_receber'       => $this->aReceber($edicao),
                'paradas_total'   => $this->emDisputa($edicao, $hoje)->count(),
                'paradas'         => $this->paradas($edicao, $hoje),
                'lista_de_espera' => $this->listaDeEspera($edicao),
            ],
            'feedback' => $usuario->can('feedbacks.ver') ? $this->feedback($edicao) : null,
        ]);
    }

    /**
     * @param  array<int|string, array{total: int, valor_centavos: int}>  $porEtapa
     * @param  list<string>  $etapas
     */
    private function soma(array $porEtapa, array $etapas): int
    {
        $total = 0;

        foreach ($etapas as $etapa) {
            $total += $porEtapa[$etapa]['valor_centavos'] ?? 0;
        }

        return $total;
    }

    /**
     * Contratado e ainda não pago, o que vence primeiro no topo. Sem data prevista
     * vai por último: é o que mais precisa de uma data.
     *
     * @return array<int|string, mixed>
     */
    private function aReceber(Edicao $edicao): array
    {
        $fila = $edicao->receitas()
            ->whereIn('status', ['fechado', 'assinado'])
            ->orderByRaw('pagamento_previsto is null')
            ->orderBy('pagamento_previsto')
            ->limit(self::FILA)
            ->get();

        return ReceitaResource::collection($fila)->resolve();
    }

    /**
     * @return array<int|string, mixed>
     */
    private function paradas(Edicao $edicao, Carbon $hoje): array
    {
        return $this->emDisputa($edicao, $hoje)->limit(self::FILA)->get()->map(fn (Receita $receita): array => [
            ...(new ReceitaResource($receita))->resolve(),
            'dias_parada' => (int) $receita->updated_at?->diffInDays($hoje, true),
        ])->all();
    }

    /** @return HasMany<Receita, Edicao> */
    private function emDisputa(Edicao $edicao, Carbon $hoje): HasMany
    {
        return $edicao->receitas()
            ->whereIn('status', self::ABERTAS)
            ->where('updated_at', '<', $hoje->copy()->subDays(self::DIAS_PARADA)->utc())
            ->oldest('updated_at');
    }

    /**
     * Candidatos do formulário do site sem ficha de receita. Só a edição em
     * captação tem lista: nas encerradas ela é vazia, como na tela do orçamento.
     *
     * @return array{total: int, itens: array<int, array<string, mixed>>}
     */
    private function listaDeEspera(Edicao $edicao): array
    {
        if (! $edicao->ehAtual()) {
            return ['total' => 0, 'itens' => []];
        }

        $pendentes = WaitlistEntry::query()
            ->where('tipo', 'patrocinador')
            ->whereNull('anonimizado_em')
            ->whereNotIn('id', $edicao->receitas()->whereNotNull('waitlist_entry_id')->select('waitlist_entry_id'));

        $itens = (clone $pendentes)->latest()->limit(5)->get()->map(function (WaitlistEntry $inscricao): array {
            /** @var array<string, mixed> $dados */
            $dados = $inscricao->dados;

            return ['id' => $inscricao->id, 'empresa' => $dados['empresa'] ?? $inscricao->nome, 'cota' => $dados['cota'] ?? null];
        })->all();

        return ['total' => $pendentes->count(), 'itens' => $itens];
    }

    /** @return array{respostas: int, nota_media: float|null, querem_voltar: int} */
    private function feedback(Edicao $edicao): array
    {
        $respostas = FeedbackPatrocinador::query()->where('edicao_id', $edicao->id)->get();

        return [
            'respostas'     => $respostas->count(),
            'nota_media'    => $respostas->isEmpty() ? null : round((float) $respostas->avg('nota'), 1),
            'querem_voltar' => $respostas->whereIn('interesse', FeedbackPatrocinador::QUEREM_VOLTAR)->count(),
        ];
    }
}
