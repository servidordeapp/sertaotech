<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Perfil;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    public string $perfilNome = Perfil::ADMIN;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'              => fake()->name(),
            'email'             => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password'          => static::$password ??= Hash::make('password'),
            'remember_token'    => Str::random(10),
        ];
    }

    /** Perfil do painel. Sem chamar, o usuário nasce admin; '' nasce sem perfil e sem acesso. */
    public function perfil(string $nome): static
    {
        $nova = $this->newInstance();

        $nova->perfilNome = $nome;

        return $nova;
    }

    /**
     * Vincula o perfil depois de criar. Feito aqui, e não em `configure()`, porque
     * o callback de lá ficaria preso à primeira instância, antes de `perfil()`.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create($attributes = [], ?Model $parent = null)
    {
        $criado = parent::create($attributes, $parent);

        $perfil = $this->perfilNome === '' ? null : Perfil::query()->where('nome', $this->perfilNome)->first();

        if ($perfil !== null) {
            collect($criado instanceof Model ? [$criado] : $criado)->each(fn (User $usuario) => $usuario->sincronizaPerfis([$perfil->id]));
        }

        return $criado;
    }

    /** @param array<string, mixed> $arguments */
    protected function newInstance(array $arguments = []): static
    {
        $nova = parent::newInstance($arguments);

        $nova->perfilNome = $this->perfilNome;

        return $nova;
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
