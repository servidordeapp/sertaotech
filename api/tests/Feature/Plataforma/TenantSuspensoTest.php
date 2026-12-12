<?php

declare(strict_types=1);

use App\Models\EmailEnviado;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    criaHostDaPlataforma();
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];
    Tenant::query()->whereKey($this->a->id)->update(['situacao' => Tenant::SUSPENSO]);
});

test('painel e formulário público do tenant suspenso respondem 423; o outro segue', function () {
    $this->withHeader('Origin', 'http://painel.a.test')->getJson('http://api.a.test/api/painel/me')->assertStatus(423);
    $this->postJson('http://plataforma.test/api/p/a/lista-de-espera/participante', corpoDeInscricao('x@ex.com'))->assertStatus(423);
    $this->withHeader('Origin', 'http://painel.b.test')->getJson('http://api.b.test/api/painel/me')->assertUnauthorized();
});

test('job de tenant suspenso não envia e-mail', function () {
    comTenant($this->a->fresh(), fn () => Mail::raw('oi', fn ($m) => $m->to('x@ex.com')->subject('Do A suspenso')));
    comTenant($this->b->fresh(), fn () => Mail::raw('oi', fn ($m) => $m->to('x@ex.com')->subject('Do B ativo')));

    expect(comTenant($this->a, fn () => EmailEnviado::query()->count()))->toBe(0)
        ->and(comTenant($this->b, fn () => EmailEnviado::query()->count()))->toBe(1);
});
