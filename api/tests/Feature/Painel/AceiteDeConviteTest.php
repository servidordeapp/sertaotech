<?php

declare(strict_types=1);

use App\Models\Convite;
use App\Models\Perfil;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];
    $this->convida       = fn (string $token = 'tokenA', string $email = 'marta@ex.com', ?DateTimeInterface $expira = null) => comTenant($this->a, fn () => Convite::query()->create([
        'email'      => $email, 'nome' => 'Marta', 'perfil_id' => Perfil::query()->where('nome', 'comercial')->value('id'),
        'token_hash' => hash('sha256', $token), 'expira_em' => $expira ?? now()->addDays(7),
    ]));
    $this->aceita = fn (string $token = 'tokenA', string $host = 'a', array $corpo = []) => $this->postJson(
        "http://api.{$host}.test/api/painel/convites/{$token}/aceitar",
        ['senha' => 'senha-bem-comprida', 'senha_confirmation' => 'senha-bem-comprida', ...$corpo],
    );
});

test('aceitar cria a conta no tenant do convite, com o perfil, e dá para entrar', function () {
    ($this->convida)();

    ($this->aceita)()->assertCreated();

    $usuario = comTenant($this->a, fn () => User::query()->where('email', 'marta@ex.com')->firstOrFail());
    expect($usuario->tenant_id)->toBe($this->a->id)->and($usuario->name)->toBe('Marta')->and($usuario->perfilPrincipal())->toBe('comercial');
    expect(comTenant($this->a, fn () => Convite::query()->firstOrFail()->aceito_em))->not->toBeNull();

    $this->withHeader('Origin', 'http://painel.a.test')
        ->postJson('http://api.a.test/api/painel/login', ['email' => 'marta@ex.com', 'password' => 'senha-bem-comprida'])->assertOk();
});

test('o token é de uso único', function () {
    ($this->convida)();

    ($this->aceita)()->assertCreated();
    ($this->aceita)()->assertStatus(410);
    expect(comTenant($this->a, fn () => User::query()->where('email', 'marta@ex.com')->count()))->toBe(1);
});

test('convite expirado ou desconhecido é recusado', function () {
    ($this->convida)('velho', 'velho@ex.com', now()->subMinute());

    ($this->aceita)('velho')->assertStatus(410);
    ($this->aceita)('desconhecido')->assertStatus(410);
    expect(comTenant($this->a, fn () => User::query()->where('email', 'velho@ex.com')->exists()))->toBeFalse();
});

test('o token do tenant A não vale no endereço do B', function () {
    ($this->convida)();

    ($this->aceita)('tokenA', 'b')->assertStatus(410);
    expect(comTenant($this->b, fn () => User::query()->count()))->toBe(0);
});

test('e-mail igual em outro tenant é permitido; no mesmo tenant não', function () {
    comTenant($this->b, fn () => User::factory()->create(['email' => 'marta@ex.com']));
    ($this->convida)();
    ($this->aceita)()->assertCreated();

    comTenant($this->a, fn () => User::factory()->create(['email' => 'dup@ex.com']));
    ($this->convida)('tokenDup', 'dup@ex.com');
    ($this->aceita)('tokenDup')->assertUnprocessable()->assertJsonValidationErrors('email');
});

test('senha fraca ou sem confirmação não cria a conta', function () {
    ($this->convida)();

    ($this->aceita)('tokenA', 'a', ['senha' => 'curta', 'senha_confirmation' => 'curta'])->assertUnprocessable()->assertJsonValidationErrors('senha');
    ($this->aceita)('tokenA', 'a', ['senha_confirmation' => 'outra-coisa-bem-longa'])->assertUnprocessable()->assertJsonValidationErrors('senha');
    expect(comTenant($this->a, fn () => User::query()->count()))->toBe(0);
});
