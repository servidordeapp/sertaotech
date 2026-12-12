<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    criaHostDaPlataforma();
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];
    comTenant($this->a, fn () => User::factory()->create(['email' => 'ana@a.test']));
    comTenant($this->b, fn () => User::factory()->create(['email' => 'bia@b.test']));
});

test('o host vence a origem e o cabeçalho', function () {
    $this->withHeaders(['Origin' => 'http://painel.b.test', 'X-Tenant' => 'b'])
        ->getJson('http://api.a.test/api/tenant-por-host?host=painel.a.test')->assertOk()->assertJsonPath('slug', 'a');

    // O painel do A, mesmo com Origin do B, é do A: login do e-mail do B falha.
    $this->withHeader('Origin', 'http://painel.b.test')
        ->postJson('http://api.a.test/api/painel/login', ['email' => 'bia@b.test', 'password' => 'password'])->assertUnprocessable();
});

test('sem host de tenant, a origem registrada decide', function () {
    $this->withHeader('Origin', 'http://painel.b.test')
        ->postJson('http://plataforma.test/api/painel/login', ['email' => 'bia@b.test', 'password' => 'password'])
        ->assertOk()->assertJsonPath('tenant.slug', 'b');
});

test('X-Tenant só vale no app', function () {
    $this->withHeader('X-Tenant', 'b')
        ->postJson('http://plataforma.test/api/painel/login', ['email' => 'bia@b.test', 'password' => 'password'])
        ->assertStatus(400);
});

test('o tenant do usuário MUST ser o da requisição: sessão do A no endereço do B é 401', function () {
    $ana = comTenant($this->a, fn () => User::query()->where('email', 'ana@a.test')->firstOrFail());

    $this->withHeader('Origin', 'http://painel.b.test')->actingAs($ana)->getJson('http://api.b.test/api/painel/me')->assertUnauthorized();
    $this->withHeader('Origin', 'http://painel.a.test')->actingAs($ana)->getJson('http://api.a.test/api/painel/me')->assertOk();
});

test('login de e-mail que só existe em outro tenant falha com a mensagem genérica', function () {
    $erro = $this->withHeader('Origin', 'http://painel.a.test')
        ->postJson('http://api.a.test/api/painel/login', ['email' => 'bia@b.test', 'password' => 'password'])
        ->assertUnprocessable()->json('errors.email.0');

    $igual = $this->withHeader('Origin', 'http://painel.a.test')
        ->postJson('http://api.a.test/api/painel/login', ['email' => 'ana@a.test', 'password' => 'errada'])->json('errors.email.0');

    expect($erro)->toBe($igual);
});

test('tenant inexistente é 404 e suspenso é 423', function () {
    $this->postJson('http://plataforma.test/api/p/nao-existe/lista-de-espera/participante', corpoDeInscricao('x@ex.com'))->assertNotFound();

    Tenant::query()->whereKey($this->b->id)->update(['situacao' => Tenant::SUSPENSO]);

    $this->postJson('http://plataforma.test/api/p/b/lista-de-espera/participante', corpoDeInscricao('x@ex.com'))
        ->assertStatus(423)->assertJson(['codigo' => 'tenant_indisponivel']);
});

test('CORS só para origem registrada', function () {
    $this->withHeader('Origin', 'http://painel.a.test')->getJson('http://api.a.test/api/tenant-por-host?host=painel.a.test')
        ->assertHeader('Access-Control-Allow-Origin', 'http://painel.a.test');

    expect($this->withHeader('Origin', 'http://malvado.test')->getJson('http://api.a.test/api/tenant-por-host?host=painel.a.test')
        ->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

test('o cookie de sessão tem nome por tenant e duas sessões não se sobrescrevem', function () {
    $a = $this->withHeader('Origin', 'http://painel.a.test')
        ->postJson('http://api.a.test/api/painel/login', ['email' => 'ana@a.test', 'password' => 'password'])->assertOk();
    $b = $this->withHeader('Origin', 'http://painel.b.test')
        ->postJson('http://api.b.test/api/painel/login', ['email' => 'bia@b.test', 'password' => 'password'])->assertOk();

    expect(collect($a->headers->getCookies())->map->getName()->all())->toContain('st_a_sessao')
        ->and(collect($b->headers->getCookies())->map->getName()->all())->toContain('st_b_sessao');
});

test('tenant-por-host devolve só a marca pública e 404 para host desconhecido', function () {
    $this->getJson('http://plataforma.test/api/tenant-por-host?host=painel.a.test')
        ->assertOk()->assertJsonStructure(['slug', 'nome', 'marca' => ['logo_url', 'cor_primaria', 'cor_secundaria', 'cor_fundo']])
        ->assertJsonMissingPath('documento');

    $this->getJson('http://plataforma.test/api/tenant-por-host?host=nao.existe')->assertNotFound();
    $this->getJson('http://plataforma.test/api/tenant-por-host?host=plataforma.test')->assertNotFound();
});

test('o cookie XSRF-TOKEN respeita o domínio configurado, para a SPA em outro subdomínio lê-lo', function () {
    config(['session.domain' => '.a.test']);

    $resposta = $this->withHeader('Origin', 'http://painel.a.test')->getJson('http://api.a.test/sanctum/csrf-cookie');

    $xsrf = collect($resposta->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'XSRF-TOKEN');

    expect($xsrf?->getDomain())->toBe('.a.test');
});
