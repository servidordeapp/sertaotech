<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

function edicaoFinanceiro(): Edicao
{
    return Edicao::query()->where('ano', 2027)->firstOrFail();
}

/** @param array<string, mixed> $campos */
function despesaFinanceiro(array $campos = []): void
{
    edicaoFinanceiro()->despesas()->create(['categoria' => 'Espaço', 'descricao' => 'Aluguel', 'orcado_centavos' => 1000, ...$campos]);
}

function diaDeHoje(int $deslocamento = 0): string
{
    return Carbon::now(Edicao::FUSO)->addDays($deslocamento)->toDateString();
}

test('quem vê o dashboard financeiro', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/dashboard/financeiro/2027')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'financeiro' => ['financeiro', 200],
    'comercial'  => ['comercial', 403],
    'curadoria'  => ['curadoria', 403],
]);

test('totais batem com a visão geral do orçamento', function () {
    edicaoFinanceiro()->receitas()->create(['patrocinador' => 'A', 'cota' => 'Ouro', 'valor_centavos' => 5000, 'status' => 'pago', 'recebido_em' => '2027-01-01']);
    despesaFinanceiro(['status' => 'pago', 'orcado_centavos' => 1000, 'realizado_centavos' => 800]);

    $ator   = $this->actingAs(User::factory()->perfil('financeiro')->create());
    $resumo = $ator->getJson('/api/painel/orcamento/2027/resumo')->json();

    $ator->getJson('/api/painel/dashboard/financeiro/2027')
        ->assertOk()
        ->assertJsonPath('totais.saldo_projetado', $resumo['saldo_projetado'])
        ->assertJsonPath('totais.caixa', 4200);
});

test('a pagar traz só o que vence dentro da janela, o mais antigo primeiro', function () {
    despesaFinanceiro(['descricao' => 'Longe', 'status' => 'comprometido', 'vencimento' => diaDeHoje(60)]);
    despesaFinanceiro(['descricao' => 'Depois', 'status' => 'planejado', 'vencimento' => diaDeHoje(10)]);
    despesaFinanceiro(['descricao' => 'Vencida', 'status' => 'comprometido', 'vencimento' => diaDeHoje(-3)]);
    despesaFinanceiro(['descricao' => 'Paga', 'status' => 'pago', 'vencimento' => diaDeHoje(-3)]);

    $this->actingAs(User::factory()->perfil('financeiro')->create())
        ->getJson('/api/painel/dashboard/financeiro/2027')
        ->assertJsonPath('despesas.a_pagar_total', 2)
        ->assertJsonPath('despesas.a_pagar.0.descricao', 'Vencida')
        ->assertJsonPath('despesas.a_pagar.0.vencida', true)
        ->assertJsonPath('despesas.a_pagar.1.descricao', 'Depois');
});

test('pendências: sem comprovante e sem vencimento', function () {
    despesaFinanceiro(['descricao' => 'Paga sem PDF', 'status' => 'pago']);
    despesaFinanceiro(['descricao' => 'Sem data', 'status' => 'comprometido']);

    $this->actingAs(User::factory()->perfil('financeiro')->create())
        ->getJson('/api/painel/dashboard/financeiro/2027')
        ->assertJsonPath('despesas.sem_comprovante', 1)
        ->assertJsonPath('despesas.comprovantes.0.descricao', 'Paga sem PDF')
        ->assertJsonPath('despesas.sem_vencimento', 1);
});

test('receitas atrasadas: contratadas com data vencida e ainda não pagas', function () {
    edicaoFinanceiro()->receitas()->create(['patrocinador' => 'Atrasada', 'cota' => 'Ouro', 'valor_centavos' => 1, 'status' => 'assinado', 'pagamento_previsto' => diaDeHoje(-5)]);
    edicaoFinanceiro()->receitas()->create(['patrocinador' => 'No prazo', 'cota' => 'Ouro', 'valor_centavos' => 1, 'status' => 'assinado', 'pagamento_previsto' => diaDeHoje(5)]);
    edicaoFinanceiro()->receitas()->create(['patrocinador' => 'Em negociação', 'cota' => 'Ouro', 'valor_centavos' => 1, 'status' => 'negociacao', 'pagamento_previsto' => diaDeHoje(-5)]);

    $this->actingAs(User::factory()->perfil('financeiro')->create())
        ->getJson('/api/painel/dashboard/financeiro/2027')
        ->assertJsonPath('receitas.atrasadas_total', 1)
        ->assertJsonPath('receitas.atrasadas.0.patrocinador', 'Atrasada');
});
