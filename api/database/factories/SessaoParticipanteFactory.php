<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SessaoParticipante;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SessaoParticipante>
 */
class SessaoParticipanteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email'         => fake()->unique()->safeEmail(),
            'token_hash'    => SessaoParticipante::hash(Str::random(40)),
            'aceite_versao' => '2026-11',
            'aceite_em'     => now(),
            'ultimo_uso_em' => now(),
        ];
    }
}
