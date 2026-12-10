<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\FeedbackPatrocinador;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

function edicaoComercial(): Edicao
{
    return Edicao::query()->where('ano', 2027)->firstOrFail();
}

/** @param array<string, mixed> $campos */
function receitaComercial(array $campos = []): void
{
    edicaoComercial()->receitas()->create(['patrocinador' => 'Acme', 'cota' => 'Ouro', 'valor_centavos' => 500000, ...$campos]);
}

test('quem vê o dashboard comercial', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/dashboard/comercial/2027')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'comercial'  => ['comercial', 200],
    'financeiro' => ['financeiro', 200],
    'curadoria'  => ['curadoria', 403],
]);

test('soma o funil por etapa e separa contratado, pago e em negociação', function () {
    receitaComercial(['patrocinador' => 'A', 'status' => 'prospeccao', 'valor_centavos' => 100]);
    receitaComercial(['patrocinador' => 'B', 'status' => 'negociacao', 'valor_centavos' => 200]);
    receitaComercial(['patrocinador' => 'C', 'status' => 'assinado', 'valor_centavos' => 400]);
    receitaComercial(['patrocinador' => 'D', 'status' => 'pago', 'valor_centavos' => 800, 'recebido_em' => '2027-01-01']);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->getJson('/api/painel/dashboard/comercial/2027')
        ->assertOk()
        ->assertJsonPath('funil.em_negociacao', 300)
        ->assertJsonPath('funil.contratado', 1200)
        ->assertJsonPath('funil.pago', 800)
        ->assertJsonPath('funil.por_etapa.negociacao.total', 1)
        ->assertJsonCount(1, 'funil.a_receber')
        ->assertJsonPath('funil.a_receber.0.patrocinador', 'C');
});

test('a receber põe o que vence primeiro no topo e o sem data por último', function () {
    receitaComercial(['patrocinador' => 'Sem data', 'status' => 'fechado']);
    receitaComercial(['patrocinador' => 'Depois', 'status' => 'fechado', 'pagamento_previsto' => '2027-05-01']);
    receitaComercial(['patrocinador' => 'Antes', 'status' => 'assinado', 'pagamento_previsto' => '2027-03-01']);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->getJson('/api/painel/dashboard/comercial/2027')
        ->assertJsonPath('funil.a_receber.0.patrocinador', 'Antes')
        ->assertJsonPath('funil.a_receber.1.patrocinador', 'Depois')
        ->assertJsonPath('funil.a_receber.2.patrocinador', 'Sem data');
});

test('negociação sem mexida há mais de 14 dias aparece como parada', function () {
    receitaComercial(['patrocinador' => 'Quente', 'status' => 'proposta']);
    receitaComercial(['patrocinador' => 'Fria', 'status' => 'proposta']);
    receitaComercial(['patrocinador' => 'Fechada fria', 'status' => 'fechado']);
    edicaoComercial()->receitas()->where('patrocinador', '!=', 'Quente')->toBase()->update(['updated_at' => Carbon::now()->subDays(20)]);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->getJson('/api/painel/dashboard/comercial/2027')
        ->assertJsonCount(1, 'funil.paradas')
        ->assertJsonPath('funil.paradas.0.patrocinador', 'Fria')
        ->assertJsonPath('funil.paradas.0.dias_parada', 20);
});

test('lista de espera só traz patrocinador sem receita', function () {
    $dentro = WaitlistEntry::query()->create(['tipo' => 'patrocinador', 'nome' => 'Dentro', 'email' => 'd@x.com', 'whatsapp' => '1', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => ['empresa' => 'Dentro SA', 'cota' => 'Ouro']]);
    WaitlistEntry::query()->create(['tipo' => 'patrocinador', 'nome' => 'Fora', 'email' => 'f@x.com', 'whatsapp' => '2', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => ['empresa' => 'Fora SA', 'cota' => 'Prata']]);
    receitaComercial(['patrocinador' => 'Dentro SA', 'waitlist_entry_id' => $dentro->id]);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->getJson('/api/painel/dashboard/comercial/2027')
        ->assertJsonPath('funil.lista_de_espera.total', 1)
        ->assertJsonPath('funil.lista_de_espera.itens.0.empresa', 'Fora SA')
        ->assertJsonPath('funil.lista_de_espera.itens.0.cota', 'Prata');
});

test('feedback só para quem tem feedbacks.ver', function () {
    FeedbackPatrocinador::query()->create(['edicao_id' => edicaoComercial()->id, 'empresa' => 'Exa', 'nota' => 10, 'retorno' => 'Sim', 'mais_valor' => [], 'interesse' => 'Sim, na mesma cota']);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->getJson('/api/painel/dashboard/comercial/2027')
        ->assertJsonPath('feedback.respostas', 1)
        ->assertJsonPath('feedback.nota_media', 10)
        ->assertJsonPath('feedback.querem_voltar', 1);

    $this->actingAs(User::factory()->perfil('financeiro')->create())
        ->getJson('/api/painel/dashboard/comercial/2027')
        ->assertJsonPath('feedback', null);
});

test('meta de receita: cada meta exige a permissão do seu módulo', function () {
    $this->actingAs(User::factory()->perfil('comercial')->create());

    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_receita_centavos' => 9000000])->assertOk()->assertJsonPath('meta_receita_centavos', 9000000);
    $this->getJson('/api/painel/dashboard/comercial/2027')->assertJsonPath('meta.receita_centavos', 9000000);
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_palestrantes' => 5])->assertForbidden();
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_receita_centavos' => 0])->assertUnprocessable();
});
