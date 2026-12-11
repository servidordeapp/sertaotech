<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'slug'                => 'tenant-'.fake()->unique()->bothify('????##'),
            'nome'                => fake()->company(),
            'situacao'            => Tenant::ATIVO,
            'fuso'                => 'America/Sao_Paulo',
            'prefixo_certificado' => 'TT',
        ];
    }

    public function suspenso(): static
    {
        return $this->state(['situacao' => Tenant::SUSPENSO]);
    }
}
