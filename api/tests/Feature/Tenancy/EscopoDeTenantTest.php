<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\Evento;
use App\Tenancy\SemTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('com o escopo ligado, o modelo só enxerga o próprio tenant', function () {
    [$a, $b] = [criaTenant(), criaTenant()];
    $daA     = comTenant($a, fn () => Edicao::factory()->create());
    $daB     = comTenant($b, fn () => Edicao::factory()->create());

    comTenant($a, function () use ($daA, $daB) {
        expect(Edicao::query()->pluck('id')->all())->toBe([$daA->id])
            ->and(Edicao::query()->find($daB->id))->toBeNull()
            ->and(Edicao::query()->whereKey($daB->id)->exists())->toBeFalse();
    });
});

test('creating preenche o tenant_id com o ativo', function () {
    $tenant = criaTenant();

    $evento = comTenant($tenant, fn () => Evento::query()->create(['slug' => 'sertao', 'nome' => 'Sertão']));

    expect($evento->tenant_id)->toBe($tenant->id);
});

test('criar com tenant diferente do ativo é recusado', function () {
    [$a, $b] = [criaTenant(), criaTenant()];

    expect(fn () => comTenant($a, fn () => Evento::query()->create(['tenant_id' => $b->id, 'slug' => 'x', 'nome' => 'X'])))
        ->toThrow(SemTenant::class);

    expect(Evento::semTenant(fn () => Evento::query()->count()))->toBe(0);
});

test('criar sem tenant ativo é recusado', function () {
    expect(fn () => Evento::query()->create(['slug' => 'x', 'nome' => 'X']))->toThrow(SemTenant::class);
});

test('com o escopo desligado, criar sem tenant passa e o tenant ativo ainda vira dono', function () {
    config(['tenancy.escopo_ativo' => false]);

    $semDono = Evento::query()->create(['tenant_id' => criaTenant()->id, 'slug' => 'a', 'nome' => 'A']);
    $tenant  = criaTenant();
    $comDono = comTenant($tenant, fn () => Evento::query()->create(['slug' => 'b', 'nome' => 'B']));

    expect($semDono->exists)->toBeTrue()
        ->and($comDono->tenant_id)->toBe($tenant->id);
});

test('o documento do tenant (CPF ou CNPJ) fica cifrado no banco e legível no modelo', function () {
    $tenant = criaTenant(['tipo_pessoa' => 'pf', 'documento' => '12345678909']);

    $bruto = (string) DB::table('tenants')->where('id', $tenant->id)->value('documento');

    expect($bruto)->not->toContain('12345678909')
        ->and($tenant->fresh()?->documento)->toBe('12345678909')
        ->and($tenant->fresh()?->ehPessoaFisica())->toBeTrue()
        ->and(criaTenant()->fresh()?->tipo_pessoa)->toBe('pj');
});
