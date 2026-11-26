<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

/** @param array<string, mixed> $campos */
function palestrante(array $campos = [], int $ano = 2027): Palestrante
{
    return Edicao::query()->where('ano', $ano)->firstOrFail()->palestrantes()->create([
        'nome'  => 'Ana Lima',
        'email' => 'ana@ex.com',
        ...$campos,
    ]);
}

test('quem vê o funil de palestrantes', function (string $papel, int $status) {
    $this->actingAs(User::factory()->papel($papel)->create());

    $this->getJson('/api/painel/palestrantes/2027')->assertStatus($status);
    $this->getJson('/api/painel/palestrantes/2027/lista-de-espera')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 200],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('cria com padrões, normaliza o e-mail e audita', function () {
    $this->actingAs(User::factory()->papel('curadoria')->create())
        ->postJson('/api/painel/palestrantes/2027', [
            'nome'           => 'Ana Lima',
            'email'          => 'ANA@Ex.com',
            'uf'             => 'PI',
            'trilha'         => 'senior',
            'cache_centavos' => 150_000,
        ])
        ->assertCreated()
        ->assertJson(['data' => [
            'email'  => 'ana@ex.com', 'status' => 'prospeccao', 'genero' => 'nao_informado',
            'origem' => 'convite', 'cache_centavos' => 150_000, 'noites' => 0,
        ]]);

    expect(Auditoria::query()->where('acao', 'palestrante.criou')->count())->toBe(1);
});

test('valida UF, trilha, etapa e dinheiro negativo', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/painel/palestrantes/2027', [
            'nome'   => 'Ana', 'email' => 'ana@ex.com', 'uf' => 'XX', 'trilha' => 'x',
            'status' => 'x', 'hospedagem_centavos' => -1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uf', 'trilha', 'status', 'hospedagem_centavos']);
});

test('a mesma pessoa não entra duas vezes na mesma edição, mas entra em outra', function () {
    palestrante();
    $this->actingAs(User::factory()->create());

    $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'Ana', 'email' => 'ANA@ex.com'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->postJson('/api/painel/palestrantes/2026', ['nome' => 'Ana', 'email' => 'ana@ex.com'])->assertCreated();
});

test('mover de etapa manda só o status; sair guarda o motivo e voltar limpa', function () {
    $p = palestrante();
    $this->actingAs(User::factory()->create());

    $this->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'recusou', 'motivo_saida' => 'agenda'])
        ->assertOk()->assertJson(['data' => ['status' => 'recusou', 'motivo_saida' => 'agenda']]);

    $this->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'conversando'])
        ->assertOk()->assertJson(['data' => ['status' => 'conversando', 'motivo_saida' => null]]);

    expect($p->fresh()?->nome)->toBe('Ana Lima');
});

test('edição encerrada é só leitura, menos para o admin', function () {
    $p = palestrante([], 2026);

    $this->actingAs(User::factory()->papel('curadoria')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'palestrou'])->assertForbidden();

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'palestrou'])->assertOk();
});

test('apaga', function () {
    $p = palestrante();

    $this->actingAs(User::factory()->create())->deleteJson("/api/painel/palestrantes/{$p->id}")->assertOk();

    expect(Palestrante::query()->count())->toBe(0);
});

test('a lista de espera traz candidatos e marca quem já está no funil', function () {
    $entra = WaitlistEntry::factory()->palestrante()->create(['nome' => 'Bia']);
    $fora  = WaitlistEntry::factory()->palestrante()->create(['nome' => 'Caio']);
    WaitlistEntry::factory()->patrocinador()->create();

    $this->actingAs(User::factory()->create());
    $this->postJson('/api/painel/palestrantes/2027', [
        'nome' => 'Bia', 'email' => 'bia@ex.com', 'waitlist_entry_id' => $entra->id, 'origem' => 'lista_de_espera',
    ])->assertCreated();

    // Mesma inscrição não entra duas vezes.
    $this->postJson('/api/painel/palestrantes/2027', [
        'nome' => 'Bia', 'email' => 'outra@ex.com', 'waitlist_entry_id' => $entra->id,
    ])->assertUnprocessable();

    $resposta = $this->getJson('/api/painel/palestrantes/2027/lista-de-espera')->assertOk();

    expect($resposta->json('data'))->toHaveCount(2)
        ->and(collect($resposta->json('data'))->firstWhere('id', $entra->id)['etapa'])->toBe('prospeccao')
        ->and(collect($resposta->json('data'))->firstWhere('id', $fora->id)['etapa'])->toBeNull();

    $this->getJson('/api/painel/palestrantes/2026/lista-de-espera')->assertOk()->assertExactJson(['data' => []]);
});

test('LGPD: anonimizar tira a pessoa e deixa etapa e valores', function () {
    $p = palestrante(['whatsapp' => '86999998888', 'cache_centavos' => 100_000, 'status' => 'confirmado', 'uf' => 'PI']);

    $this->actingAs(User::factory()->create());

    $this->getJson('/api/painel/lgpd?email=ana@ex.com')->assertOk()->assertJsonCount(1, 'palestrantes');

    $this->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk()->assertJson(['palestrantes' => 1]);

    $p->refresh();
    expect($p->nome)->toBe(WaitlistEntry::ANONIMO)
        ->and($p->email)->not->toContain('ana@ex.com')
        ->and($p->whatsapp)->toBeNull()
        ->and($p->anonimizado_em)->not->toBeNull()
        ->and($p->cache_centavos)->toBe(100_000)
        ->and($p->status)->toBe('confirmado')
        ->and($p->uf)->toBe('PI');
});
