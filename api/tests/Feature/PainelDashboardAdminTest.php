<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Participante;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

test('só o admin vê o dashboard do admin', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/dashboard/admin/2027')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 403],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('junta as pendências de cada área, com os mesmos números dos outros dashboards', function () {
    $ed = Edicao::query()->where('ano', 2027)->firstOrFail();
    $ed->palestrantes()->create(['nome' => 'Bia', 'email' => 'b@x.com', 'status' => 'conversando', 'proximo_contato' => '2020-01-01']);
    $ed->palestrantes()->create(['nome' => 'Ana', 'email' => 'a@x.com', 'status' => 'confirmado']);
    $ed->receitas()->create(['patrocinador' => 'Fria', 'cota' => 'Ouro', 'valor_centavos' => 100, 'status' => 'proposta']);
    $ed->receitas()->toBase()->update(['updated_at' => now()->subDays(30)]);
    $ed->receitas()->create(['patrocinador' => 'Atrasada', 'cota' => 'Ouro', 'valor_centavos' => 500, 'status' => 'assinado', 'pagamento_previsto' => '2020-01-01']);
    $ed->update(['meta_palestrantes' => 18]);

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->getJson('/api/painel/dashboard/admin/2027')
        ->assertOk()
        ->assertJsonPath('areas.curadoria.contatos_a_fazer', 1)
        ->assertJsonPath('areas.comercial.negociacoes_paradas', 1)
        ->assertJsonPath('areas.financeiro.receitas_atrasadas', 1)
        ->assertJsonPath('metas.palestrantes', 18)
        ->assertJsonPath('metas.no_palco', 1)
        ->assertJsonPath('metas.contratado', 500);
});

test('acesso, lista de espera e auditoria só do admin', function () {
    WaitlistEntry::query()->create(['tipo' => 'participante', 'nome' => 'X', 'email' => 'x@x.com', 'whatsapp' => '1', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => []]);
    User::factory()->perfil('')->create();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->getJson('/api/painel/dashboard/admin/2027')
        ->assertJsonPath('lista_de_espera.total', 1)
        ->assertJsonPath('lista_de_espera.por_tipo.participante', 1)
        ->assertJsonPath('lista_de_espera.ultimos_7_dias', 1)
        ->assertJsonPath('acesso.usuarios', 2)
        ->assertJsonPath('acesso.sem_perfil', 1)
        ->assertJsonStructure(['emails' => ['hoje', 'limite_diario'], 'auditoria']);
});

test('meta de inscritos: total e por tipo de ingresso, só o admin define', function () {
    $ed       = Edicao::query()->where('ano', 2027)->firstOrFail();
    $ingresso = fn (string $tipo, ?string $cupom = null) => Participante::factory()->create(['edicao_id' => $ed->id, 'tipo_ingresso' => $tipo, 'cupom' => $cupom]);
    $ingresso('Meia-entrada');
    $ingresso('meia-entrada ');
    $ingresso('Inteira');
    $ingresso('Inteira', 'PALESTRANTE');

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->putJson('/api/painel/edicoes/2027/metas', ['meta_inscritos' => 500])
        ->assertForbidden();

    $this->actingAs(User::factory()->perfil('admin')->create());
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_inscritos' => 500, 'metas_ingressos' => [['tipo' => 'Meia-entrada', 'meta' => 100], ['tipo' => 'VIP', 'meta' => 10]]])->assertOk();
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_inscritos' => 0])->assertUnprocessable();
    $this->putJson('/api/painel/edicoes/2027/metas', ['metas_ingressos' => [['tipo' => 'A', 'meta' => 1], ['tipo' => 'a', 'meta' => 2]]])->assertUnprocessable();

    $this->getJson('/api/painel/dashboard/admin/2027')
        ->assertJsonPath('metas.inscritos', 500)
        ->assertJsonPath('metas.ingressos.vendidos', 3)
        ->assertJsonPath('metas.ingressos.por_tipo.0', ['tipo' => 'Meia-entrada', 'meta' => 100, 'vendidos' => 2])
        ->assertJsonPath('metas.ingressos.por_tipo.1', ['tipo' => 'VIP', 'meta' => 10, 'vendidos' => 0])
        ->assertJsonPath('metas.ingressos.tipos_conhecidos.0', 'Inteira');

    $this->putJson('/api/painel/edicoes/2027/metas', ['metas_ingressos' => []])->assertOk();
    $this->getJson('/api/painel/dashboard/admin/2027')->assertJsonPath('metas.ingressos.por_tipo', []);
});

test('tipo de ingresso só com dígitos não derruba o dashboard', function () {
    Participante::factory()->create(['edicao_id' => Edicao::query()->where('ano', 2027)->value('id'), 'tipo_ingresso' => '100']);

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->getJson('/api/painel/dashboard/admin/2027')
        ->assertOk()
        ->assertJsonPath('metas.ingressos.vendidos', 1);
});

test('o dashboard do admin não deixa rastro de auditoria de dado pessoal da lista de espera', function () {
    WaitlistEntry::query()->create(['tipo' => 'palestrante', 'nome' => 'P', 'email' => 'p@x.com', 'whatsapp' => '1', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => []]);

    $this->actingAs(User::factory()->perfil('admin')->create())->getJson('/api/painel/dashboard/admin/2027')->assertOk();

    expect(Auditoria::query()->where('acao', 'palestrante.lista-de-espera')->count())->toBe(0);
});

test('metas: ingressos são só do admin, corpo vazio é recusado e a resposta devolve só o enviado', function () {
    $this->actingAs(User::factory()->perfil('curadoria')->create());

    $this->putJson('/api/painel/edicoes/2027/metas', ['metas_ingressos' => [['tipo' => 'A', 'meta' => 1]]])->assertForbidden();
    $this->putJson('/api/painel/edicoes/2027/metas', [])->assertUnprocessable();
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_palestrantes' => 5])->assertOk()->assertExactJson(['meta_palestrantes' => 5]);
});

test('totais financeiros no dashboard do admin batem com o resumo do orçamento', function () {
    $ed = Edicao::query()->where('ano', 2027)->firstOrFail();
    $ed->receitas()->create(['patrocinador' => 'A', 'cota' => 'Ouro', 'valor_centavos' => 5000, 'status' => 'pago', 'recebido_em' => '2027-01-01']);
    $ed->despesas()->create(['categoria' => 'Espaço', 'descricao' => 'Aluguel', 'orcado_centavos' => 1000, 'status' => 'pago', 'realizado_centavos' => 800]);

    $this->actingAs(User::factory()->perfil('admin')->create());
    $resumo = $this->getJson('/api/painel/orcamento/2027/resumo')->json();

    $this->getJson('/api/painel/dashboard/admin/2027')
        ->assertJsonPath('financeiro.saldo_projetado', $resumo['saldo_projetado'])
        ->assertJsonPath('financeiro.caixa', 4200)
        ->assertJsonPath('financeiro.despesa_orcada', 1000)
        ->assertJsonPath('financeiro.despesa_comprometida', 800)
        ->assertJsonPath('financeiro.margem', $resumo['margem']);

    $semReceita = Edicao::query()->where('ano', 2026)->firstOrFail();
    expect($semReceita)->not->toBeNull();
    $this->getJson('/api/painel/dashboard/admin/2026')->assertJsonPath('financeiro.margem', null);
});
