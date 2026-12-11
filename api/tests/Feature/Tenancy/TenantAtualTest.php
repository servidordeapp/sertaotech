<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\User;
use App\Tenancy\SemTenant;
use App\Tenancy\TenantAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('define, troca e limpa o tenant', function () {
    $atual   = app(TenantAtual::class);
    [$a, $b] = [criaTenant(), criaTenant()];

    expect($atual->obter())->toBeNull();

    $atual->definir($a);
    expect($atual->exigir()->is($a))->toBeTrue();

    $atual->definir($b);
    expect($atual->obter()?->is($b))->toBeTrue();

    $atual->limpar();
    expect($atual->obter())->toBeNull()
        ->and(fn () => $atual->exigir())->toThrow(SemTenant::class);
});

test('executarComo troca só durante o bloco e restaura mesmo se lançar', function () {
    $atual   = app(TenantAtual::class);
    [$a, $b] = [criaTenant(), criaTenant()];
    $atual->definir($a);

    expect(comTenant($b, fn () => $atual->obter()?->is($b)))->toBeTrue()
        ->and($atual->obter()?->is($a))->toBeTrue();

    try {
        comTenant($b, fn () => throw new RuntimeException('falhou'));
    } catch (RuntimeException) {
    }

    expect($atual->obter()?->is($a))->toBeTrue();
});

test('consulta sem tenant com o escopo ligado lança, e com ele desligado não', function () {
    expect(fn () => Edicao::query()->count())->toThrow(SemTenant::class);

    config(['tenancy.escopo_ativo' => false]);

    expect(Edicao::query()->count())->toBeInt();
});

test('semTenant enxerga tudo e restaura o contexto, inclusive se lançar', function () {
    [$a, $b] = [criaTenant(), criaTenant()];
    comTenant($a, fn () => Edicao::factory()->create());
    comTenant($b, fn () => Edicao::factory()->create());

    expect(Edicao::semTenant(fn () => Edicao::query()->count()))->toBeGreaterThanOrEqual(2);

    try {
        Edicao::semTenant(fn () => throw new RuntimeException('falhou'));
    } catch (RuntimeException) {
    }

    expect(fn () => Edicao::query()->count())->toThrow(SemTenant::class);
});

test('o contexto da plataforma só vale para User e vê só quem não tem tenant', function () {
    $tenant     = criaTenant();
    $superadmin = User::factory()->perfil('')->create(['tenant_id' => null, 'superadmin' => true]);
    comTenant($tenant, fn () => User::factory()->create());

    expect(User::query()->pluck('id')->all())->toBe([$superadmin->id])
        ->and(fn () => Edicao::query()->count())->toThrow(SemTenant::class);
});
