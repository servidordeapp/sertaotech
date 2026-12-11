<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\EmailEnviado;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailEnviado>
 */
class EmailEnviadoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'para'       => fake()->safeEmail(),
            'assunto'    => fake()->sentence(3),
            'enviado_em' => now(),
        ];
    }
}
