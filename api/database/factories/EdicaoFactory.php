<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Edicao;
use App\Models\Evento;
use App\Models\Tenant;
use App\Tenancy\TenantAtual;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Edicao>
 */
class EdicaoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): mixed => app(TenantAtual::class)->obter()?->getKey() ?? Tenant::factory()->create()->getKey(),
            'evento_id' => fn (array $atributos): mixed => Evento::factory()->create(['tenant_id' => $atributos['tenant_id']])->getKey(),
            // `ano` ainda é único no banco (até a contração) e as edições reais ficam até 2027.
            'ano' => fake()->unique()->numberBetween(2100, 9999),
        ];
    }
}
