<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Edicao;
use App\Models\FeedbackPatrocinador;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedbackPatrocinador>
 */
class FeedbackPatrocinadorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // A edição de 2026 que a migration do orçamento cria; sem ela (tenant novo), cria uma.
            'edicao_id'  => fn (): mixed => Edicao::query()->where('ano', 2026)->value('id') ?? Edicao::factory()->create()->getKey(),
            'empresa'    => fake()->randomElement(FeedbackPatrocinador::PATROCINADORES[2026]),
            'nota'       => fake()->numberBetween(0, 10),
            'retorno'    => fake()->randomElement(FeedbackPatrocinador::RETORNOS),
            'mais_valor' => [fake()->randomElement(FeedbackPatrocinador::MAIS_VALOR)],
            'interesse'  => fake()->randomElement(FeedbackPatrocinador::INTERESSES),
        ];
    }
}
