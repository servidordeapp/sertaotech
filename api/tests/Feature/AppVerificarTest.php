<?php

declare(strict_types=1);

use App\Models\CodigoDeAcesso;
use App\Models\SessaoParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function verifica(array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->postJson('/api/app/acesso/verificar', [
        'email'         => 'ana@ex.com',
        'codigo'        => '123456',
        'aceite_versao' => '2026-11',
        ...$extra,
    ]);
}

test('código certo devolve o token e grava o aceite', function () {
    CodigoDeAcesso::factory()->create(['email' => 'ana@ex.com']);

    $resposta = verifica(['aparelho' => 'Pixel 8'])->assertOk()->assertJsonPath('data.email', 'ana@ex.com');

    $sessao = SessaoParticipante::sole();
    expect(SessaoParticipante::doToken($resposta->json('data.token')))->not->toBeNull()
        ->and($sessao->aceite_versao)->toBe('2026-11')
        ->and($sessao->aceite_em)->not->toBeNull()
        ->and($sessao->aparelho)->toBe('Pixel 8');
});

test('o código vale uma vez só', function () {
    CodigoDeAcesso::factory()->create(['email' => 'ana@ex.com']);

    verifica()->assertOk();
    verifica()->assertJsonValidationErrors('codigo');
});

test('errado, vencido, usado e bloqueado dão a mesma mensagem no campo', function (array $estado, string $codigo) {
    CodigoDeAcesso::factory()->create(['email' => 'ana@ex.com', ...$estado]);

    verifica(['codigo' => $codigo])->assertUnprocessable()
        ->assertJsonPath('errors.codigo.0', 'Código inválido ou expirado.');
    expect(SessaoParticipante::query()->count())->toBe(0);
})->with([
    'errado'    => [[], '000000'],
    'vencido'   => [['expira_em' => now()->subMinute()], '123456'],
    'usado'     => [['usado_em' => now()], '123456'],
    'bloqueado' => [['tentativas' => 5], '123456'],
]);

test('5 erros bloqueiam o código mesmo se o sexto for certo', function () {
    CodigoDeAcesso::factory()->create(['email' => 'ana@ex.com']);

    foreach (range(1, 5) as $_) {
        verifica(['codigo' => '000000'])->assertUnprocessable();
    }

    verifica()->assertUnprocessable();
});

test('sem a versão do aceite não entra e o código não é consumido', function () {
    CodigoDeAcesso::factory()->create(['email' => 'ana@ex.com']);

    verifica(['aceite_versao' => ''])->assertJsonValidationErrors('aceite_versao');

    expect(CodigoDeAcesso::sole()->usado_em)->toBeNull();
});

test('sair revoga a sessão e o token deixa de valer', function () {
    [, $token] = SessaoParticipante::abre('ana@ex.com', '2026-11', null);

    $this->withToken($token)->deleteJson('/api/app/sessao')->assertNoContent();

    $this->withToken($token)->getJson('/api/app/certificados')->assertUnauthorized();
    expect(SessaoParticipante::sole()->revogada_em)->not->toBeNull();
});

test('a verificação tem limite por e-mail e IP', function () {
    foreach (range(1, 10) as $_) {
        verifica(['codigo' => '000000'])->assertUnprocessable();
    }

    verifica(['codigo' => '000000'])->assertStatus(429);
});
