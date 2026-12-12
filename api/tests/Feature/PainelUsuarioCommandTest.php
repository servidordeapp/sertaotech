<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('cria o usuário do painel com papel e senha guardada em hash', function () {
    $this->artisan('painel:usuario', ['--tenant' => 'sertaotech', '--email' => 'joana@ex.com', '--nome' => 'Joana', '--perfil' => 'comercial'])
        ->expectsQuestion('Senha', 'senha-bem-comprida')
        ->assertSuccessful();

    $usuario = User::sole();
    expect($usuario->perfilPrincipal())->toBe('comercial')
        ->and($usuario->password)->not->toBe('senha-bem-comprida')
        ->and(Hash::check('senha-bem-comprida', $usuario->password))->toBeTrue();
});

test('rodar de novo com o mesmo e-mail troca papel e senha em vez de duplicar', function () {
    User::factory()->perfil('curadoria')->create(['email' => 'joana@ex.com']);

    $this->artisan('painel:usuario', ['--tenant' => 'sertaotech', '--email' => 'joana@ex.com', '--nome' => 'Joana', '--perfil' => 'admin'])
        ->expectsQuestion('Senha', 'outra-senha-comprida')
        ->assertSuccessful();

    expect(User::count())->toBe(1)
        ->and(User::sole()->perfilPrincipal())->toBe('admin');
});

test('recusa senha curta e papel que não existe', function (string $papel, string $senha) {
    $this->artisan('painel:usuario', ['--tenant' => 'sertaotech', '--email' => 'joana@ex.com', '--nome' => 'Joana', '--perfil' => $papel])
        ->expectsQuestion('Senha', $senha)
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'senha curta'       => ['admin', 'curta'],
    'papel inexistente' => ['faxineiro', 'senha-bem-comprida'],
]);
