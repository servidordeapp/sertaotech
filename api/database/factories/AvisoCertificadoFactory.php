<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AvisoCertificado;
use App\Models\Edicao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AvisoCertificado>
 */
class AvisoCertificadoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'edicao_id' => fn (): mixed => Edicao::factory()->create()->getKey(),
            'email'     => fake()->unique()->safeEmail(),
        ];
    }
}
