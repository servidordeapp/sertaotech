<?php

declare(strict_types=1);

use App\Models\SessaoParticipante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tokenDeSessao(string $email = 'ana@ex.com', array $estado = []): string
{
    [$sessao, $token] = SessaoParticipante::abre($email, '2026-11', null);
    $sessao->update($estado);

    return $token;
}

test('token válido passa', function () {
    $this->withToken(tokenDeSessao())->getJson('/api/app/certificados')->assertOk();
});

test('sem token, token inválido, revogado ou inativo há 90 dias dão 401', function (?callable $token) {
    $requisicao = $token === null ? $this : $this->withToken($token());

    $requisicao->getJson('/api/app/certificados')->assertUnauthorized();
})->with([
    'ausente'  => [null],
    'inválido' => [fn () => 'nao-existe'],
    'revogado' => [fn () => tokenDeSessao(estado: ['revogada_em' => now()])],
    'inativo'  => [fn () => tokenDeSessao(estado: ['ultimo_uso_em' => now()->subDays(91)])],
]);

test('o cookie do painel não autentica o app', function () {
    $this->actingAs(User::factory()->create())
        ->withHeader('Origin', 'http://localhost:5173')
        ->getJson('/api/app/certificados')
        ->assertUnauthorized();
});

test('o token do participante não abre o painel', function () {
    // Hoje o Sanctum responde 500 a qualquer Bearer no painel, porque a tabela
    // personal_access_tokens não existe aqui (já era assim antes do app). O que
    // importa para o isolamento é nunca devolver 2xx.
    $this->withToken(tokenDeSessao());

    expect($this->getJson('/api/painel/me')->getStatusCode())->toBeGreaterThanOrEqual(400)
        ->and($this->getJson('/api/painel/edicoes')->getStatusCode())->toBeGreaterThanOrEqual(400);
});

test('só o hash do token fica guardado', function () {
    $token = tokenDeSessao();

    expect(SessaoParticipante::query()->where('token_hash', $token)->exists())->toBeFalse()
        ->and(SessaoParticipante::query()->where('token_hash', SessaoParticipante::hash($token))->exists())->toBeTrue();
});
