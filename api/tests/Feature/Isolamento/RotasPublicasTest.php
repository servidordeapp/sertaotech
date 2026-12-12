<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\FeedbackPatrocinador;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    criaHostDaPlataforma();
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];
});

test('lista de espera com o mesmo e-mail em dois tenants não sobrescreve (cenário 1.1)', function () {
    $this->postJson('http://plataforma.test/api/p/a/lista-de-espera/participante', [...corpoDeInscricao('ana@ex.com'), 'nome' => 'Ana do A'])->assertCreated();
    $this->postJson('http://plataforma.test/api/p/b/lista-de-espera/participante', [...corpoDeInscricao('ana@ex.com'), 'nome' => 'Ana do B'])->assertCreated();

    expect(comTenant($this->a, fn () => WaitlistEntry::query()->pluck('nome')->all()))->toBe(['Ana do A'])
        ->and(comTenant($this->b, fn () => WaitlistEntry::query()->pluck('nome')->all()))->toBe(['Ana do B']);
});

test('o prefixo manda no tenant e o parâmetro dele não vaza para o controller', function () {
    $this->postJson('http://plataforma.test/api/p/a/lista-de-espera/palestrante', corpoDeInscricao('x@ex.com'))->assertUnprocessable();
    $this->postJson('http://plataforma.test/api/p/a/lista-de-espera/tipo-que-nao-existe', corpoDeInscricao('x@ex.com'))->assertNotFound();
});

test('feedback só vale para a edição do tenant do prefixo', function () {
    comTenant($this->a, fn () => Edicao::factory()->create(['ano' => 2026]));

    $corpo = [
        'empresa'    => FeedbackPatrocinador::PATROCINADORES[2026][0], 'nota' => 8, 'retorno' => FeedbackPatrocinador::RETORNOS[0],
        'mais_valor' => [FeedbackPatrocinador::MAIS_VALOR[0]], 'interesse' => FeedbackPatrocinador::INTERESSES[0],
    ];

    $this->postJson('http://plataforma.test/api/p/b/feedback-patrocinador/2026', $corpo)->assertNotFound();
    $this->postJson('http://plataforma.test/api/p/a/feedback-patrocinador/2026', $corpo)->assertCreated();

    expect(comTenant($this->a, fn () => FeedbackPatrocinador::query()->count()))->toBe(1)
        ->and(comTenant($this->b, fn () => FeedbackPatrocinador::query()->count()))->toBe(0);
});

test('o cronograma só abre no tenant do prefixo ou do host', function () {
    comTenant($this->a, fn () => Edicao::factory()->create(['ano' => 2101, 'token_cronograma' => 'token-do-a']));

    $this->get('http://plataforma.test/api/p/b/cronograma/token-do-a')->assertNotFound();
    $this->get('http://plataforma.test/api/p/a/cronograma/token-do-a')->assertOk();
    $this->get('http://api.b.test/cronograma/token-do-a')->assertNotFound();
    $this->get('http://api.a.test/cronograma/token-do-a')->assertOk();
});

test('sem tenant identificável a rota pública responde 404', function () {
    $this->postJson('http://plataforma.test/api/p/inexistente/lista-de-espera/participante', corpoDeInscricao('x@ex.com'))->assertNotFound();
    $this->postJson('http://desconhecido.test/api/lista-de-espera/participante', corpoDeInscricao('x@ex.com'))->assertNotFound();
});
