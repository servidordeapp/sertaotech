<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\Ideia;
use App\Models\IdeiaComentario;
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

test('só admin e curadoria acessam o backlog', function (string $papel, int $status) {
    $i = ideia();
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/ideias/2027')->assertStatus($status);
    $this->postJson('/api/painel/ideias/2027', ['titulo' => 'x'])->assertStatus($status === 200 ? 201 : $status);
    $this->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'aprovada'])->assertStatus($status);
    $this->postJson("/api/painel/ideias/{$i->id}/voto")->assertStatus($status);
    $this->deleteJson("/api/painel/ideias/{$i->id}")->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 200],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('anônimo recebe 401', function () {
    $this->getJson('/api/painel/ideias/2027')->assertUnauthorized();
});

test('cria ideia com referências e checklist', function () {
    $dono = User::factory()->perfil('comercial')->create();

    $this->actingAs(User::factory()->perfil('curadoria')->create())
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
    $this->actingAs(User::factory()->perfil('admin')->create())
        ->postJson('/api/painel/ideias/2027', ['titulo' => 'x', 'status' => 'xyz', 'referencias' => [['url' => 'javascript:alert(1)']]])
        ->assertJsonValidationErrors(['status', 'referencias.0.url']);
});

test('atualização parcial muda só o status', function () {
    $i = ideia();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'aprovada'])
        ->assertOk()
        ->assertJsonPath('data.status', 'aprovada')
        ->assertJsonPath('data.titulo', 'Pré-evento em Petrolina');
});

test('voto liga e desliga por usuário', function () {
    $i = ideia();
    $this->actingAs(User::factory()->perfil('curadoria')->create());

    $this->postJson("/api/painel/ideias/{$i->id}/voto")->assertJsonPath('data.votos', 1)->assertJsonPath('data.votei', true);
    $this->postJson("/api/painel/ideias/{$i->id}/voto")->assertJsonPath('data.votos', 0)->assertJsonPath('data.votei', false);
});

test('atrasada: prazo vencido e ainda aberta', function () {
    ideia(['prazo' => '2020-01-01']);
    ideia(['titulo' => 'feita', 'prazo' => '2020-01-01', 'status' => 'concluida']);

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->getJson('/api/painel/ideias/2027')
        ->assertJsonPath('data.*.atrasada', [false, true]);
});

test('edição encerrada é só leitura, menos para admin', function () {
    $i = Edicao::query()->where('ano', 2025)->firstOrFail()->ideias()->create(['titulo' => 'antiga']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'concluida'])
        ->assertForbidden();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->patchJson("/api/painel/ideias/{$i->id}", ['status' => 'concluida'])
        ->assertOk();
});

test('apaga a ideia', function () {
    $i = ideia();

    $this->actingAs(User::factory()->perfil('admin')->create())->deleteJson("/api/painel/ideias/{$i->id}")->assertOk();

    expect(Ideia::query()->count())->toBe(0);
});

test('comentários seguem a mesma regra', function (string $papel, int $status) {
    $i = ideia();
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson("/api/painel/ideias/{$i->id}/comentarios")->assertStatus($status);
    $this->postJson("/api/painel/ideias/{$i->id}/comentarios", ['corpo' => 'oi'])->assertStatus($status === 200 ? 201 : $status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 200],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('comentário aparece com autor e a lista conta os comentários', function () {
    $i     = ideia();
    $autor = User::factory()->perfil('curadoria')->create(['name' => 'Ana']);
    IdeiaComentario::factory()->create(['ideia_id' => $i->id, 'user_id' => $autor->id, 'corpo' => 'Topo!']);

    $this->actingAs($autor)
        ->getJson("/api/painel/ideias/{$i->id}/comentarios")
        ->assertJsonPath('data.0.autor', 'Ana')
        ->assertJsonPath('data.0.meu', true);

    $this->getJson('/api/painel/ideias/2027')->assertJsonPath('data.0.comentarios', 1);
});

test('corpo vazio é rejeitado', function () {
    $i = ideia();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->postJson("/api/painel/ideias/{$i->id}/comentarios", ['corpo' => '  '])
        ->assertJsonValidationErrors('corpo');
});

test('só o autor edita; autor e admin apagam; curadoria alheia não', function () {
    $c     = IdeiaComentario::factory()->create(['ideia_id' => ideia()->id, 'user_id' => User::factory()->perfil('curadoria')->create()->id]);
    $outra = User::factory()->perfil('curadoria')->create();

    $this->actingAs($outra)->patchJson("/api/painel/ideias/comentarios/{$c->id}", ['corpo' => 'x'])->assertForbidden();
    $this->actingAs($outra)->deleteJson("/api/painel/ideias/comentarios/{$c->id}")->assertForbidden();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->patchJson("/api/painel/ideias/comentarios/{$c->id}", ['corpo' => 'x'])->assertForbidden();

    $this->actingAs($c->autor)->patchJson("/api/painel/ideias/comentarios/{$c->id}", ['corpo' => 'novo'])->assertOk()->assertJsonPath('data.corpo', 'novo');

    $this->actingAs(User::factory()->perfil('admin')->create())->deleteJson("/api/painel/ideias/comentarios/{$c->id}")->assertOk();
    expect(IdeiaComentario::query()->count())->toBe(0);
});

test('edição encerrada não recebe comentário de curadoria', function () {
    $i = Edicao::query()->where('ano', 2025)->firstOrFail()->ideias()->create(['titulo' => 'antiga']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->postJson("/api/painel/ideias/{$i->id}/comentarios", ['corpo' => 'oi'])
        ->assertForbidden();
});

test('detalhe da ideia traz o que a página precisa', function () {
    $i = ideia();

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->getJson("/api/painel/ideias/detalhe/{$i->id}")
        ->assertOk()
        ->assertJsonPath('data.titulo', 'Pré-evento em Petrolina')
        ->assertJsonPath('ano', 2027)
        ->assertJsonPath('editavel', true)
        ->assertJsonStructure(['responsaveis']);
});

test('detalhe de edição encerrada não é editável para curadoria', function () {
    $i = Edicao::query()->where('ano', 2025)->firstOrFail()->ideias()->create(['titulo' => 'antiga']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->getJson("/api/painel/ideias/detalhe/{$i->id}")
        ->assertJsonPath('editavel', false);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->getJson("/api/painel/ideias/detalhe/{$i->id}")
        ->assertForbidden();
});
