<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\Slot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

function edicao2027(): Edicao
{
    return Edicao::query()->where('ano', 2027)->firstOrFail();
}

/** @param array<string, mixed> $campos */
function slot(array $campos = []): Slot
{
    return edicao2027()->slots()->create([
        'dia' => '2027-10-15', 'inicio' => '09:00', 'fim' => '10:00', 'local' => 'Palco', ...$campos,
    ]);
}

test('quem acessa o cronograma', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/cronograma/2027')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 200],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('gera slots livres do início ao fim, de duração em duração', function () {
    $this->actingAs(User::factory()->perfil('admin')->create())
        ->postJson('/api/painel/cronograma/2027/gerar', [
            'dia' => '2027-10-15', 'local' => 'Palco', 'inicio' => '09:00', 'fim' => '11:30', 'duracao' => 60, 'trilha' => 'principal',
        ])
        ->assertCreated()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.inicio', '09:00')
        ->assertJsonPath('data.1.fim', '11:00')
        ->assertJsonPath('data.1.livre', true);

    expect(Slot::query()->count())->toBe(2);
});

test('gerar é tudo ou nada quando um horário conflita', function () {
    slot(['inicio' => '10:00', 'fim' => '11:00']);

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->postJson('/api/painel/cronograma/2027/gerar', [
            'dia' => '2027-10-15', 'local' => 'Palco', 'inicio' => '09:00', 'fim' => '12:00', 'duracao' => 60,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('inicio');

    expect(Slot::query()->count())->toBe(1);
});

test('locais diferentes rodam em paralelo; encostar não é conflito', function () {
    $this->actingAs(User::factory()->perfil('admin')->create());
    slot();

    $this->postJson('/api/painel/cronograma/2027', ['dia' => '2027-10-15', 'inicio' => '09:00', 'fim' => '10:00', 'local' => 'Hall'])->assertCreated();
    $this->postJson('/api/painel/cronograma/2027', ['dia' => '2027-10-15', 'inicio' => '10:00', 'fim' => '11:00', 'local' => 'Palco'])->assertCreated();
    $this->postJson('/api/painel/cronograma/2027', ['dia' => '2027-10-15', 'inicio' => '09:30', 'fim' => '10:30', 'local' => 'Palco'])->assertUnprocessable();
    $this->postJson('/api/painel/cronograma/2027', ['dia' => '2027-10-16', 'inicio' => '09:00', 'fim' => '10:00', 'local' => 'Palco'])->assertCreated();
});

test('fim precisa ser depois do início', function () {
    $this->actingAs(User::factory()->perfil('admin')->create())
        ->postJson('/api/painel/cronograma/2027', ['dia' => '2027-10-15', 'inicio' => '10:00', 'fim' => '09:00', 'local' => 'Palco'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fim');
});

test('vincula palestrante, limpa o texto livre e vice-versa', function () {
    $palestrante = edicao2027()->palestrantes()->create(['nome' => 'Ana', 'email' => 'ana@ex.com', 'status' => 'confirmado']);
    $slot        = slot(['ocupante' => 'Coffee']);
    $this->actingAs(User::factory()->perfil('curadoria')->create());

    $this->patchJson("/api/painel/cronograma/slots/{$slot->id}", ['palestrante_id' => $palestrante->id])
        ->assertOk()
        ->assertJsonPath('data.livre', false)
        ->assertJsonPath('data.ocupante', null)
        ->assertJsonPath('data.palestrante.nome', 'Ana')
        ->assertJsonPath('data.palestrante.confirmado', true);

    $this->patchJson("/api/painel/cronograma/slots/{$slot->id}", ['ocupante' => 'Patrocinador X'])
        ->assertOk()
        ->assertJsonPath('data.palestrante', null)
        ->assertJsonPath('data.ocupante', 'Patrocinador X');

    $this->patchJson("/api/painel/cronograma/slots/{$slot->id}", ['ocupante' => null])
        ->assertJsonPath('data.livre', true);
});

test('a mesma pessoa não ocupa dois slots ao mesmo tempo', function () {
    $palestrante = edicao2027()->palestrantes()->create(['nome' => 'Ana', 'email' => 'ana@ex.com']);
    slot(['palestrante_id' => $palestrante->id]);
    $outro = slot(['local' => 'Hall']);

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->patchJson("/api/painel/cronograma/slots/{$outro->id}", ['palestrante_id' => $palestrante->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('palestrante_id');
});

test('palestrante de outra edição não entra', function () {
    $outra = Edicao::query()->where('ano', '!=', 2027)->firstOrFail();
    $p     = $outra->palestrantes()->create(['nome' => 'Bia', 'email' => 'bia@ex.com']);
    $slot  = slot();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->patchJson("/api/painel/cronograma/slots/{$slot->id}", ['palestrante_id' => $p->id])
        ->assertUnprocessable();
});

test('apagar o palestrante libera o slot', function () {
    $p    = edicao2027()->palestrantes()->create(['nome' => 'Ana', 'email' => 'ana@ex.com']);
    $slot = slot(['palestrante_id' => $p->id]);

    $p->delete();

    expect($slot->fresh()?->livre())->toBeTrue();
});

test('edição encerrada é só leitura para quem não é admin', function () {
    $antiga = Edicao::query()->where('ano', '<', 2027)->firstOrFail();
    $slot   = $antiga->slots()->create(['dia' => '2026-10-09', 'inicio' => '09:00', 'fim' => '10:00', 'local' => 'Palco']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->deleteJson("/api/painel/cronograma/slots/{$slot->id}")
        ->assertForbidden();
});

test('apaga o slot', function () {
    $slot = slot();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->deleteJson("/api/painel/cronograma/slots/{$slot->id}")
        ->assertOk();

    expect(Slot::query()->count())->toBe(0);
    expect(Palestrante::query()->count())->toBe(0);
});

test('liga, troca e desliga o link dos parceiros', function () {
    $this->actingAs(User::factory()->perfil('curadoria')->create());

    $this->getJson('/api/painel/cronograma/2027/link')->assertJsonPath('data.url', null);

    $primeiro = $this->postJson('/api/painel/cronograma/2027/link')->assertOk()->json('data.url');
    $segundo  = $this->postJson('/api/painel/cronograma/2027/link')->json('data.url');

    expect($primeiro)->toContain('/cronograma/')->and($segundo)->not->toBe($primeiro);

    $this->get($primeiro)->assertNotFound();
    $this->get($segundo)->assertOk();

    $this->deleteJson('/api/painel/cronograma/2027/link')->assertJsonPath('data.url', null);
    $this->get($segundo)->assertNotFound();
});

test('comercial não gerencia o link', function () {
    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->postJson('/api/painel/cronograma/2027/link')
        ->assertForbidden();
});

test('a página pública mostra o cronograma sem dado interno', function () {
    $confirmada = edicao2027()->palestrantes()->create([
        'nome' => 'Ana Lima', 'email' => 'ana@ex.com', 'status' => 'confirmado', 'titulo_proposta' => 'Dados no sertão', 'cache_centavos' => 123456,
    ]);
    $incerta = edicao2027()->palestrantes()->create(['nome' => 'Beto Souza', 'email' => 'beto@ex.com', 'status' => 'convidado']);

    slot(['palestrante_id' => $confirmada->id, 'observacao' => 'segredo interno', 'trilha' => 'senior']);
    slot(['inicio' => '10:00', 'fim' => '11:00', 'palestrante_id' => $incerta->id]);
    slot(['inicio' => '11:00', 'fim' => '12:00', 'ocupante' => 'Patrocinador <b>X</b>']);
    slot(['inicio' => '12:00', 'fim' => '13:00']);

    $edicao = edicao2027();
    $edicao->update(['token_cronograma' => 'tokenvalido']);

    $this->get('/cronograma/tokenvalido')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Ana Lima')
        ->assertSee('Dados no sertão')
        ->assertSee('Sênior+')
        ->assertSee('A confirmar')
        ->assertSee('Patrocinador &lt;b&gt;X&lt;/b&gt;', false)
        ->assertSee('Livre')
        ->assertDontSee('Beto')
        ->assertDontSee('ana@ex.com')
        ->assertDontSee('123456')
        ->assertDontSee('segredo interno');

    $this->get('/cronograma/outro')->assertNotFound();
});

test('a página pública sem slots avisa que ainda não foi publicado', function () {
    edicao2027()->update(['token_cronograma' => 'vazio']);

    $this->get('/cronograma/vazio')->assertOk()->assertSee('ainda não foi publicado');
});
