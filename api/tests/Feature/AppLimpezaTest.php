<?php

declare(strict_types=1);

use App\Models\CodigoDeAcesso;
use App\Models\SessaoParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('apaga códigos com mais de 1 dia e sessões inativas há mais de 90 dias, e preserva o resto', function () {
    CodigoDeAcesso::factory()->create(['created_at' => now()->subDays(2)]);
    $codigoNovo = CodigoDeAcesso::factory()->create();
    SessaoParticipante::factory()->create(['ultimo_uso_em' => now()->subDays(91)]);
    $sessaoViva = SessaoParticipante::factory()->create(['ultimo_uso_em' => now()->subDays(10)]);

    $this->artisan('app:limpar-acessos')->assertSuccessful();

    expect(CodigoDeAcesso::query()->pluck('id')->all())->toBe([$codigoNovo->id])
        ->and(SessaoParticipante::query()->pluck('id')->all())->toBe([$sessaoViva->id]);
});
