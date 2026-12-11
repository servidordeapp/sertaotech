<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Evento;
use App\Models\Tenant;
use App\Tenancy\TenantAtual;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Evento>
 */
class EventoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // O tenant ativo, se houver; senão cria um.
            'tenant_id' => fn (): mixed => app(TenantAtual::class)->obter()?->getKey() ?? Tenant::factory()->create()->getKey(),
            'slug'      => fake()->unique()->slug(2),
            'nome'      => fake()->words(2, true),
        ];
    }
}
