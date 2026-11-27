<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CodigoDeAcesso;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<CodigoDeAcesso>
 */
class CodigoDeAcessoFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email'       => fake()->unique()->safeEmail(),
            'codigo_hash' => Hash::make('123456'),
            'expira_em'   => now()->addMinutes(CodigoDeAcesso::VALIDADE_EM_MINUTOS),
        ];
    }
}
