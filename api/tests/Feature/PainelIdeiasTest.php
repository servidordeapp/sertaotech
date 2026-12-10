<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\Ideia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

function ideia(array $campos = []): Ideia
{
    return Edicao::query()->where('ano', 2027)->firstOrFail()->ideias()->create(['titulo' => 'Pré-evento em Petrolina', ...$campos]);
}

test('todo papel logado acessa o backlog; anônimo não', function (string $papel) {
    $this->actingAs(User::factory()->papel($papel)->create());

    $this->getJson('/api/painel/ideias/2027')->assertOk()->assertJsonStructure(['data', 'responsaveis']);
})->with(['admin', 'curadoria', 'comercial', 'financeiro']);

test('anônimo recebe 401', function () {
    $this->getJson('/api/painel/ideias/2027')->assertUnauthorized();
});

test('cria ideia com referências e checklist', function () {
    $dono = User::factory()->papel('comercial')->create();

    $this->actingAs(User::factory()->papel('curadoria')->create())
        ->postJson('/api/painel/ideias/2027', [
            'titulo'         => 'Mural de fotos',
            'tipo'           => 'acao',
            'categoria'      => 'comunidade',
            'responsavel_id' => $dono->id,
            'prazo'          => '2027-09-01',
            'referencias'    => [['rotulo' => 'Inspiração', 'url' => 'https://exemplo.com/mural', 'lixo' => 1]],
            'checklist'      => [['texto' => 'Orçar impressão', 'feito' => false]],
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'nova')
        ->assertJsonPath('data.referencias.0.url', 'https://exemplo.com/mural')
        ->assertJsonMissingPath('data.referencias.0.lixo')
        ->assertJsonPath('data.checklist.0.feito', false);

    expect(Ideia::query()->first()?->criado_por_id)->not->toBeNull();
});

test('rejeita URL que não é http(s) e status inválido', function () {
    $this->actingAs(User::factory()->papel('admin')->create())
        ->postJson('/api/painel/ideias/2027', ['titulo' => 'x', 'status' => 'xyz', 'referencias' => [['url' => 'javascript:alert(1)']]])
        ->assertJsonValidationErrors(['status', 'referencias.0.url']);
});

test('atualização parcial muda só o status', function () {
    $i = ideia();

    $this->actingAs(User::factory()->papel('admin')->create())
        ->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'aprovada'])
        ->assertOk()
        ->assertJsonPath('data.status', 'aprovada')
        ->assertJsonPath('data.titulo', 'Pré-evento em Petrolina');
});

test('voto liga e desliga por usuário', function () {
    $i = ideia();
    $this->actingAs(User::factory()->papel('financeiro')->create());

    $this->postJson("/api/painel/ideias/{$i->id}/voto")->assertJsonPath('data.votos', 1)->assertJsonPath('data.votei', true);
    $this->postJson("/api/painel/ideias/{$i->id}/voto")->assertJsonPath('data.votos', 0)->assertJsonPath('data.votei', false);
});

test('atrasada: prazo vencido e ainda aberta', function () {
    ideia(['prazo' => '2020-01-01']);
    ideia(['titulo' => 'feita', 'prazo' => '2020-01-01', 'status' => 'concluida']);

    $this->actingAs(User::factory()->papel('admin')->create())
        ->getJson('/api/painel/ideias/2027')
        ->assertJsonPath('data.*.atrasada', [false, true]);
});

test('edição encerrada é só leitura, menos para admin', function () {
    $i = Edicao::query()->where('ano', 2025)->firstOrFail()->ideias()->create(['titulo' => 'antiga']);

    $this->actingAs(User::factory()->papel('curadoria')->create())
        ->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'concluida'])
        ->assertForbidden();

    $this->actingAs(User::factory()->papel('admin')->create())
        ->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'concluida'])
        ->assertOk();
});

test('apaga a ideia', function () {
    $i = ideia();

    $this->actingAs(User::factory()->papel('admin')->create())->deleteJson("/api/painel/ideias/{$i->id}")->assertOk();

    expect(Ideia::query()->count())->toBe(0);
});
