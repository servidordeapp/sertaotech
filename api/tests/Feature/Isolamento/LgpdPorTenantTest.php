<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Pessoa;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')];

    foreach ([$this->a, $this->b] as $tenant) {
        comTenant($tenant, function () use ($tenant) {
            User::factory()->create(['email' => "admin@{$tenant->slug}.test"]);
            WaitlistEntry::factory()->create(['email' => 'ana@ex.com', 'nome' => "Ana {$tenant->slug}"]);
            Pessoa::factory()->create(['email' => 'ana@ex.com', 'nome' => "Ana {$tenant->slug}"]);
        });
    }

    $this->noPainelDe = fn (string $slug) => $this
        ->withHeader('Origin', "http://painel.{$slug}.test")
        ->actingAs(comTenant(Tenant::query()->where('slug', $slug)->firstOrFail(), fn () => User::query()->where('email', "admin@{$slug}.test")->firstOrFail()));
});

test('a consulta por e-mail só enxerga o tenant ativo', function () {
    $resposta = ($this->noPainelDe)('a')->getJson('http://api.a.test/api/painel/lgpd?email=ana@ex.com')->assertOk();

    expect($resposta->json('inscricoes'))->toHaveCount(1)
        ->and(json_encode($resposta->json()))->not->toContain('Ana b');
});

test('anonimizar e excluir no A não toca o B (cenário 1.3)', function () {
    ($this->noPainelDe)('a')->deleteJson('http://api.a.test/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk();

    expect(comTenant($this->a, fn () => WaitlistEntry::query()->whereNotNull('anonimizado_em')->count()))->toBe(1)
        ->and(comTenant($this->b, fn () => WaitlistEntry::query()->where('nome', 'Ana b')->whereNull('anonimizado_em')->count()))->toBe(1)
        ->and(comTenant($this->b, fn () => Pessoa::query()->where('nome', 'Ana b')->count()))->toBe(1);
});

test('a exclusão no A não bloqueia importar o mesmo e-mail no B (RF-033)', function () {
    ($this->noPainelDe)('a')->deleteJson('http://api.a.test/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk();

    // A lista de "quem pediu exclusão" vem da auditoria do tenant: no B ela está vazia.
    expect(comTenant($this->a, fn () => Auditoria::query()->where('acao', 'lgpd.anonimizacao')->count()))->toBeGreaterThan(0)
        ->and(comTenant($this->b, fn () => Auditoria::query()->where('acao', 'lgpd.anonimizacao')->count()))->toBe(0);
});
