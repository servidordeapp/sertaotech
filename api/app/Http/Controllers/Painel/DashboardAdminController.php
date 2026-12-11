<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Participante;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard do admin: o evento inteiro numa página. As pendências de cada área
 * vêm dos resumos dos outros três perfis, para os números nunca divergirem do
 * que cada time vê; o resto é o que só o admin enxerga (acesso, e-mail, auditoria).
 */
class DashboardAdminController extends Controller
{
    /**
     * ponytail: roda as consultas dos três resumos e descarta as listas; troque por
     * contadores próprios se o painel passar a pesar.
     */
    public function show(Request $request, Edicao $edicao): JsonResponse
    {
        $hoje = Carbon::now(Edicao::FUSO);

        $curadoria  = app(DashboardCuradoriaController::class)->resumo($this->usuario($request), $edicao, false);
        $comercial  = $this->resumo(app(DashboardComercialController::class)->show($request, $edicao));
        $financeiro = $this->resumo(app(DashboardFinanceiroController::class)->show($request, $edicao, app(ResumoOrcamentoController::class)));

        return response()->json([
            'hoje'     => $hoje->toDateString(),
            'editavel' => $edicao->editavelPor($this->usuario($request)),
            'metas'    => [
                'palestrantes'     => $edicao->meta_palestrantes,
                'receita_centavos' => $edicao->meta_receita_centavos,
                'inscritos'        => $edicao->meta_inscritos,
                'no_palco'         => $this->numero($curadoria, 'palestrantes.no_palco'),
                'contratado'       => $this->numero($comercial, 'funil.contratado'),
                'ingressos'        => $this->ingressos($edicao),
            ],
            'financeiro' => [
                'saldo_projetado'      => $this->numero($financeiro, 'totais.saldo_projetado'),
                'margem'               => $this->margem($financeiro),
                'caixa'                => $this->numero($financeiro, 'totais.caixa'),
                'receita_recebida'     => $this->numero($financeiro, 'totais.receita_recebida'),
                'despesa_paga'         => $this->numero($financeiro, 'totais.despesa_paga'),
                'despesa_comprometida' => $this->numero($financeiro, 'totais.despesa_comprometida'),
                'despesa_orcada'       => $this->numero($financeiro, 'totais.despesa_orcada'),
            ],
            'areas' => [
                'curadoria' => [
                    'contatos_a_fazer' => $this->numero($curadoria, 'palestrantes.contatos_total'),
                    'lista_de_espera'  => $this->numero($curadoria, 'palestrantes.lista_de_espera.total'),
                    'slots_livres'     => $this->numero($curadoria, 'cronograma.livres'),
                    'ideias_atrasadas' => $this->numero($curadoria, 'ideias.atrasadas'),
                ],
                'comercial' => [
                    'negociacoes_paradas' => $this->numero($comercial, 'funil.paradas_total'),
                    'lista_de_espera'     => $this->numero($comercial, 'funil.lista_de_espera.total'),
                    'em_negociacao'       => $this->numero($comercial, 'funil.em_negociacao'),
                ],
                'financeiro' => [
                    'despesas_a_pagar'   => $this->numero($financeiro, 'despesas.a_pagar_total'),
                    'receitas_atrasadas' => $this->numero($financeiro, 'receitas.atrasadas_total'),
                    'sem_comprovante'    => $this->numero($financeiro, 'despesas.sem_comprovante'),
                ],
            ],
            'lista_de_espera' => $this->listaDeEspera($hoje),
            'acesso'          => [
                'usuarios'   => User::query()->count(),
                'sem_perfil' => User::query()->doesntHave('perfis')->count(),
            ],
            'emails'    => $this->emails(),
            'auditoria' => $this->auditoria(),
        ]);
    }

    /** @return array<string, mixed> */
    private function resumo(JsonResponse $resposta): array
    {
        /** @var array<string, mixed> $dados */
        $dados = $resposta->getData(true);

        return $dados;
    }

    /** @param array<string, mixed> $dados */
    private function numero(array $dados, string $caminho): int
    {
        $valor = Arr::get($dados, $caminho);

        return is_int($valor) ? $valor : 0;
    }

    /**
     * Null quando não há receita contratada: sem ela não existe margem.
     *
     * @param array<string, mixed> $dados
     */
    private function margem(array $dados): ?float
    {
        $valor = Arr::get($dados, 'totais.margem');

        return is_float($valor) || is_int($valor) ? (float) $valor : null;
    }

    private function usuario(Request $request): User
    {
        /** @var User $usuario */
        $usuario = $request->user();

        return $usuario;
    }

    /**
     * Ingressos vendidos da edição contra as metas, no total e por tipo. Cupom da
     * equipe (palestrante, organização) não é público e fica de fora, como no filtro
     * da tela de participantes. A meta por tipo casa pelo nome, sem ligar para
     * maiúsculas ou espaços, porque o nome vem da plataforma de venda.
     *
     * `tipos_conhecidos` são as sugestões do formulário: o que a plataforma já gravou em qualquer edição.
     *
     * @return array{vendidos: int, por_tipo: array<int, array{tipo: string, meta: int, vendidos: int}>, tipos_conhecidos: array<int|string, mixed>}
     */
    private function ingressos(Edicao $edicao): array
    {
        /** @var array<string, int> $vendidos */
        $vendidos = Participante::query()
            ->where('edicao_id', $edicao->id)
            ->whereNull('anonimizado_em')
            ->where(fn (Builder $consulta): Builder => $consulta->whereNull('cupom')->orWhereNotIn('cupom', Participante::CUPONS_DA_EQUIPE))
            ->groupBy('tipo_ingresso')
            ->selectRaw('tipo_ingresso, count(*) as total')
            ->pluck('total', 'tipo_ingresso')
            ->all();

        $normaliza = static fn (string $tipo): string => mb_strtolower(trim($tipo));

        $porNome = [];
        foreach ($vendidos as $tipo => $total) {
            $porNome[$normaliza((string) $tipo)] = ($porNome[$normaliza((string) $tipo)] ?? 0) + $total;
        }

        return [
            'vendidos' => array_sum($vendidos),
            'por_tipo' => array_map(
                fn (array $meta): array => ['tipo' => $meta['tipo'], 'meta' => $meta['meta'], 'vendidos' => $porNome[$normaliza($meta['tipo'])] ?? 0],
                $edicao->metas_ingressos ?? [],
            ),
            'tipos_conhecidos' => Participante::query()->distinct()->orderBy('tipo_ingresso')->limit(50)->pluck('tipo_ingresso')->all(),
        ];
    }

    /** @return array{total: int, por_tipo: array<string, int>, ultimos_7_dias: int, semana_anterior: int} */
    private function listaDeEspera(Carbon $hoje): array
    {
        $semana = $hoje->copy()->subDays(6)->startOfDay()->utc();
        $antes  = $semana->copy()->subDays(7);

        /** @var array<string, int> $porTipo */
        $porTipo = WaitlistEntry::query()->groupBy('tipo')->selectRaw('tipo, count(*) as total')->pluck('total', 'tipo')->all();

        return [
            'total'           => array_sum($porTipo),
            'por_tipo'        => $porTipo,
            'ultimos_7_dias'  => WaitlistEntry::query()->where('created_at', '>=', $semana)->count(),
            'semana_anterior' => WaitlistEntry::query()->where('created_at', '>=', $antes)->where('created_at', '<', $semana)->count(),
        ];
    }

    /**
     * Janela móvel de 24 h, a mesma do limitador de envio: contar desde a meia-noite
     * mostraria folga que o envio não tem.
     *
     * @return array{hoje: int, limite_diario: int}
     */
    private function emails(): array
    {
        return [
            'hoje'          => DB::table('emails_enviados')->where('enviado_em', '>=', now()->subDay())->count(),
            'limite_diario' => config()->integer('mail.limite_diario'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function auditoria(): array
    {
        return Auditoria::query()->with('user:id,name')->latest('id')->limit(8)->get()
            ->map(fn (Auditoria $linha): array => [
                'id'     => $linha->id,
                'acao'   => $linha->acao,
                'alvo'   => $linha->alvo,
                'quem'   => $linha->user->name ?? null,
                'quando' => $linha->created_at->toISOString(),
            ])->values()->all();
    }
}
