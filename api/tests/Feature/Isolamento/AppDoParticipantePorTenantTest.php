<?php

declare(strict_types=1);

use App\Jobs\EnviaCodigoDeAcesso;
use App\Mail\CodigoDeAcesso as CodigoMail;
use App\Models\Certificado;
use App\Models\CodigoDeAcesso;
use App\Models\Edicao;
use App\Models\SessaoParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    criaHostDaPlataforma();
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];
    $this->noApp         = fn (string $slug) => $this->withHeader('X-Tenant', $slug);
});

test('o código pedido no A só vale no A (cenário 1.4)', function () {
    comTenant($this->a, fn () => CodigoDeAcesso::emite('ana@ex.com'));
    $codigoDoA = comTenant($this->a, function () {
        CodigoDeAcesso::query()->delete();

        return CodigoDeAcesso::emite('ana@ex.com');
    });

    $corpo = ['email' => 'ana@ex.com', 'codigo' => $codigoDoA, 'aceite_versao' => 'v1'];

    ($this->noApp)('b')->postJson('http://plataforma.test/api/app/acesso/verificar', $corpo)->assertUnprocessable();
    ($this->noApp)('a')->postJson('http://plataforma.test/api/app/acesso/verificar', $corpo)->assertOk()->assertJsonStructure(['data' => ['token']]);
});

test('o e-mail com certificado só no A não recebe código pelo B', function () {
    Mail::fake();
    comTenant($this->a, fn () => Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']));

    ($this->noApp)('b')->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(202);
    Mail::assertNothingSent();

    ($this->noApp)('a')->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(202);
    Mail::assertSent(CodigoMail::class, 1);
});

test('token de uma sessão do A em outro tenant é 401, e certificados são por tenant', function () {
    [, $token] = comTenant($this->a, fn () => SessaoParticipante::abre('ana@ex.com', 'v1', null));
    foreach ([$this->a, $this->b] as $tenant) {
        comTenant($tenant, fn () => Certificado::factory()->emitido()->create([
            'edicao_id' => Edicao::factory()->create(['ano' => 2026])->id, 'email' => 'ana@ex.com', 'titulo' => marcaDe($tenant),
        ]));
    }

    ($this->noApp)('b')->withToken($token)->getJson('http://plataforma.test/api/app/certificados')->assertUnauthorized();

    $resposta = ($this->noApp)('a')->withToken($token)->getJson('http://plataforma.test/api/app/certificados')->assertOk();
    expect($resposta->getContent())->toContain(marcaDe($this->a))->not->toContain(marcaDe($this->b));
});

test('sem X-Tenant o app responde 400 e tenant inexistente 404', function () {
    $this->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(400);
    ($this->noApp)('nao-existe')->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertNotFound();
});

test('os limites do app incluem o tenant na chave', function () {
    foreach (range(1, 5) as $i) {
        ($this->noApp)('a')->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(202);
    }

    ($this->noApp)('a')->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(429);
    ($this->noApp)('b')->postJson('http://plataforma.test/api/app/acesso', ['email' => 'ana@ex.com'])->assertStatus(202);

    RateLimiter::clear('x');
    expect(EnviaCodigoDeAcesso::class)->toBeString();
});
