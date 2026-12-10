<?php

declare(strict_types=1);

use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('e-mail sem pessoa cria uma vez e reutiliza', function () {
    $primeira = Pessoa::vincula('Ana@Ex.com ', 'Ana Souza');
    $segunda  = Pessoa::vincula('ana@ex.com', 'Ana Souza');

    expect($primeira->is($segunda))->toBeTrue()
        ->and(Pessoa::count())->toBe(1)
        ->and($primeira->email)->toBe('ana@ex.com')
        ->and($primeira->nome_normalizado)->toBe('ana souza');
});

test('e-mail com uma pessoa vincula a ela mesmo com nome abreviado', function () {
    $ana = Pessoa::factory()->chamada('Ana Lúcia Souza')->create(['email' => 'ana@ex.com']);

    expect(Pessoa::vincula('ana@ex.com', 'Ana S.')->is($ana))->toBeTrue()
        ->and(Pessoa::count())->toBe(1);
});

test('e-mail com duas pessoas vincula pelo nome normalizado', function () {
    $mae   = Pessoa::factory()->chamada('Maria José')->create(['email' => 'casa@ex.com']);
    $filho = Pessoa::factory()->chamada('João Pedro')->create(['email' => 'casa@ex.com']);

    expect(Pessoa::vincula('casa@ex.com', 'joao  pedro')->is($filho))->toBeTrue()
        ->and(Pessoa::vincula('casa@ex.com', 'MARIA JOSE')->is($mae))->toBeTrue();
});

test('e-mail com duas pessoas e nome sem correspondência fica sem pessoa', function () {
    Pessoa::factory()->chamada('Maria José')->create(['email' => 'casa@ex.com']);
    Pessoa::factory()->chamada('João Pedro')->create(['email' => 'casa@ex.com']);

    expect(Pessoa::vincula('casa@ex.com', 'Fulano'))->toBeNull()
        ->and(Pessoa::count())->toBe(2);
});

test('e-mail anonimizado não cria nem vincula', function () {
    expect(Pessoa::vincula('anonimizado+1@anonimizado.invalid', 'anonimizado'))->toBeNull()
        ->and(Pessoa::count())->toBe(0);
});

test('pessoa anonimizada não é reaproveitada: quem volta com o mesmo e-mail é outra pessoa', function () {
    Pessoa::factory()->create(['email' => 'ana@ex.com', 'anonimizado_em' => now()]);

    $nova = Pessoa::vincula('ana@ex.com', 'Ana');

    expect($nova->anonimizado_em)->toBeNull()->and(Pessoa::count())->toBe(2);
});

test('o escopo do painel respeita o papel e esconde anonimizadas', function () {
    $patrocinadora = Pessoa::factory()->create();
    WaitlistEntry::factory()->patrocinador()->create(['pessoa_id' => $patrocinadora->id]);
    $palestrante = Pessoa::factory()->create();
    WaitlistEntry::factory()->palestrante()->create(['pessoa_id' => $palestrante->id]);
    $anonima = Pessoa::factory()->create(['anonimizado_em' => now()]);
    WaitlistEntry::factory()->patrocinador()->create(['pessoa_id' => $anonima->id]);

    $ids = fn (string $papel): array => Pessoa::escopoDoPainel(User::factory()->perfil($papel)->create())->pluck('id')->all();

    expect($ids('admin'))->toEqualCanonicalizing([$patrocinadora->id, $palestrante->id])
        ->and($ids('comercial'))->toBe([$patrocinadora->id])
        ->and($ids('curadoria'))->toBe([$palestrante->id])
        ->and($ids('financeiro'))->toBe([]);
});
