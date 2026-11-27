<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Pessoa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pessoa>
 */
class PessoaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $nome = fake()->name();

        return [
            'nome'             => $nome,
            'nome_normalizado' => Pessoa::normalizaNome($nome),
            'email'            => fake()->unique()->safeEmail(),
        ];
    }

    /** O nome em minúsculas e sem acento tem de acompanhar o nome dado. */
    public function chamada(string $nome): static
    {
        return $this->state(fn (): array => ['nome' => $nome, 'nome_normalizado' => Pessoa::normalizaNome($nome)]);
    }
}
