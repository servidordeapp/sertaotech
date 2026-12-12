<?php

declare(strict_types=1);

use App\Models\Perfil;
use Database\Seeders\PerfisPermissoesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** O `db:seed` do deploy roda sem tenant ativo e com o escopo ligado. */
test('sem tenant ativo, o seeder dá os perfis a cada tenant e é idempotente', function () {
    [$a, $b]   = [criaTenant(), criaTenant()];
    $esperados = count(config()->array('permissoes.perfis'));

    (new PerfisPermissoesSeeder())->run();
    (new PerfisPermissoesSeeder())->run();

    foreach ([$a, $b] as $tenant) {
        expect(comTenant($tenant, fn () => Perfil::query()->count()))->toBe($esperados)
            ->and(comTenant($tenant, fn () => Perfil::query()->where('nome', Perfil::ADMIN)->value('eh_admin')))->toBeTruthy();
    }
});

test('com tenant ativo, só ele recebe os perfis', function () {
    [$a, $b] = [criaTenant(), criaTenant()];

    comTenant($a, fn () => (new PerfisPermissoesSeeder())->run());

    expect(comTenant($a, fn () => Perfil::query()->count()))->toBeGreaterThan(0)
        ->and(comTenant($b, fn () => Perfil::query()->count()))->toBe(0);
});
