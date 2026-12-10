<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\IdeiaComentario;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdeiaComentario>
 */
class IdeiaComentarioFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'corpo' => fake()->sentence()];
    }
}
