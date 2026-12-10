<?php

declare(strict_types=1);

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Http\Resources\DespesaResource;
use App\Http\Resources\ReceitaResource;
use App\Models\Edicao;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Dashboard do financeiro: saldo, caixa e o que pede ação (pagar, receber,
 * comprovar). Os totais vêm da visão geral do orçamento, para as duas telas
 * nunca divergirem; as listas somem (null) sem a permissão da tela de origem.
 */
class DashboardFinanceiroController extends Controller
{
    private const FILA = 8;

    /** Janela de "a pagar": o que vence daqui até tantos dias já entra na fila. */
    private const DIAS_A_FRENTE = 15;

    public function show(Request $request, Edicao $edicao, ResumoOrcamentoController $resumo): JsonResponse
    {
        /** @var User $usuario */
        $usuario  = $request->user();
        $hoje     = Carbon::now(Edicao::FUSO)->startOfDay();
        $receitas = $edicao->receitas()->get();
        $despesas = $edicao->despesas()->get();

        return response()->json([
            'hoje'       => $hoje->toDateString(),
            'meta'       => ['receita_centavos' => $edicao->meta_receita_centavos],
            'editavel'   => $edicao->editavelPor($usuario),
            'totais'     => $resumo->totais($receitas, $despesas),
            'categorias' => $resumo->porCategoria($despesas),
            'despesas'   => $usuario->can('despesas.ver') ? $this->despesas($edicao, $hoje) : null,
            'receitas'   => $usuario->can('receitas.ver') ? $this->receitas($edicao, $hoje) : null,
        ]);
    }

    /**
     * `sem_vencimento` avisa do que fica fora da fila e do gráfico de evolução por não ter data.
     *
     * @return array<string, mixed>
     */
    private function despesas(Edicao $edicao, Carbon $hoje): array
    {
        $aPagar = $edicao->despesas()
            ->whereIn('status', ['planejado', 'comprometido'])
            ->whereDate('vencimento', '<=', $hoje->copy()->addDays(self::DIAS_A_FRENTE)->toDateString())
            ->orderBy('vencimento');

        $semComprovante = $edicao->despesas()->where('status', 'pago')->whereNull('anexo_caminho');

        return [
            'a_pagar_total'   => (clone $aPagar)->count(),
            'a_pagar'         => DespesaResource::collection((clone $aPagar)->limit(self::FILA)->get())->resolve(),
            'sem_comprovante' => (clone $semComprovante)->count(),
            'comprovantes'    => DespesaResource::collection((clone $semComprovante)->limit(5)->get())->resolve(),
            'sem_vencimento'  => $edicao->despesas()->where('status', '!=', 'pago')->whereNull('vencimento')->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function receitas(Edicao $edicao, Carbon $hoje): array
    {
        $atrasadas = $edicao->receitas()
            ->whereIn('status', ['fechado', 'assinado'])
            ->whereDate('pagamento_previsto', '<', $hoje->toDateString())
            ->orderBy('pagamento_previsto');

        return [
            'atrasadas_total' => (clone $atrasadas)->count(),
            'atrasadas'       => ReceitaResource::collection((clone $atrasadas)->limit(self::FILA)->get())->resolve(),
        ];
    }
}
