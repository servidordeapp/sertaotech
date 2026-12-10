<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Ideia;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

function ed(): Edicao
{
    return Edicao::query()->where('ano', 2027)->firstOrFail();
}

test('quem vê o dashboard da curadoria', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/dashboard/curadoria/2027')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 200],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('conta funil, palco e fila de contatos atrasados', function () {
    $hoje = Carbon::now(Edicao::FUSO)->toDateString();
    $ed   = ed();
    $ed->palestrantes()->create(['nome' => 'Ana', 'email' => 'ana@x.com', 'status' => 'confirmado', 'precisa_passagem' => true]);
    $ed->palestrantes()->create(['nome' => 'Bia', 'email' => 'bia@x.com', 'status' => 'conversando', 'proximo_contato' => $hoje]);
    $ed->palestrantes()->create(['nome' => 'Caio', 'email' => 'caio@x.com', 'status' => 'recusou', 'proximo_contato' => '2020-01-01']);
    $ed->palestrantes()->create(['nome' => 'Davi', 'email' => 'davi@x.com', 'status' => 'conversando', 'proximo_contato' => '2999-01-01']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->getJson('/api/painel/dashboard/curadoria/2027')
        ->assertOk()
        ->assertJsonPath('palestrantes.no_palco', 1)
        ->assertJsonPath('palestrantes.sem_termo', 1)
        ->assertJsonPath('palestrantes.precisa_passagem', 1)
        ->assertJsonPath('palestrantes.por_etapa.conversando', 2)
        ->assertJsonCount(1, 'palestrantes.contatos')
        ->assertJsonPath('palestrantes.contatos.0.nome', 'Bia');
});

test('lista de espera só traz quem ainda não virou ficha', function () {
    $dentro = WaitlistEntry::query()->create(['tipo' => 'palestrante', 'nome' => 'Dentro', 'email' => 'd@x.com', 'whatsapp' => '1', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => ['tema' => 'IA']]);
    WaitlistEntry::query()->create(['tipo' => 'palestrante', 'nome' => 'Fora', 'email' => 'f@x.com', 'whatsapp' => '2', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => ['tema' => 'Nuvem']]);
    ed()->palestrantes()->create(['nome' => 'Dentro', 'email' => 'd@x.com', 'waitlist_entry_id' => $dentro->id]);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->getJson('/api/painel/dashboard/curadoria/2027')
        ->assertJsonPath('palestrantes.lista_de_espera.total', 1)
        ->assertJsonPath('palestrantes.lista_de_espera.itens.0.nome', 'Fora')
        ->assertJsonPath('palestrantes.lista_de_espera.itens.0.titulo_proposta', 'Nuvem');
});

test('cronograma e ideias entram no resumo', function () {
    ed()->slots()->create(['dia' => '2027-10-15', 'inicio' => '09:00', 'fim' => '10:00', 'local' => 'Palco']);
    ed()->slots()->create(['dia' => '2027-10-15', 'inicio' => '10:00', 'fim' => '11:00', 'local' => 'Palco', 'ocupante' => 'Abertura']);
    ed()->ideias()->create(['titulo' => 'Atrasada', 'prazo' => '2020-01-01']);
    ed()->ideias()->create(['titulo' => 'Feita', 'status' => 'concluida', 'prazo' => '2020-01-01']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->getJson('/api/painel/dashboard/curadoria/2027')
        ->assertJsonPath('cronograma.total', 2)
        ->assertJsonPath('cronograma.livres', 1)
        ->assertJsonPath('ideias.atrasadas', 1)
        ->assertJsonCount(1, 'ideias.destaques');

    expect(Ideia::query()->count())->toBe(2);
});

test('meta de palestrantes: cadastra, aparece no dashboard e some com null', function () {
    $this->actingAs(User::factory()->perfil('curadoria')->create());

    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_palestrantes' => 18])->assertOk()->assertJsonPath('meta_palestrantes', 18);
    $this->getJson('/api/painel/dashboard/curadoria/2027')->assertJsonPath('meta.palestrantes', 18);
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_palestrantes' => null])->assertOk();
    $this->getJson('/api/painel/dashboard/curadoria/2027')->assertJsonPath('meta.palestrantes', null);
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_palestrantes' => 0])->assertUnprocessable();
});

test('meta exige permissão de gerir palestrantes', function () {
    $this->actingAs(User::factory()->perfil('financeiro')->create())
        ->putJson('/api/painel/edicoes/2027/metas', ['meta_palestrantes' => 5])
        ->assertForbidden();
});

test('ver a lista de espera no dashboard deixa rastro de auditoria', function () {
    WaitlistEntry::query()->create(['tipo' => 'palestrante', 'nome' => 'Fora', 'email' => 'f@x.com', 'whatsapp' => '2', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => []]);

    $this->actingAs(User::factory()->perfil('curadoria')->create())->getJson('/api/painel/dashboard/curadoria/2027')->assertOk();

    expect(Auditoria::query()->where('acao', 'palestrante.lista-de-espera')->count())->toBe(1);
});
