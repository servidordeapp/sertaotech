<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => test()->withHeader('Origin', 'http://localhost:5173'));

test('troca o nome de exibição', function () {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)->putJson('/api/painel/perfil', ['nome' => 'Joana Silva'])
        ->assertOk()->assertJson(['nome' => 'Joana Silva']);

    expect($usuario->fresh()->name)->toBe('Joana Silva');
    $this->actingAs($usuario)->putJson('/api/painel/perfil', ['nome' => ''])->assertUnprocessable();
});

test('troca a senha só com a atual certa', function () {
    $usuario = User::factory()->create();
    $nova    = ['senha' => 'nova-senha-123', 'senha_confirmation' => 'nova-senha-123'];

    $this->actingAs($usuario)->putJson('/api/painel/perfil/senha', ['senha_atual' => 'errada'] + $nova)
        ->assertUnprocessable()->assertJsonValidationErrors('senha_atual');

    $this->actingAs($usuario)->putJson('/api/painel/perfil/senha', ['senha_atual' => 'password', 'senha' => 'curta', 'senha_confirmation' => 'curta'])
        ->assertUnprocessable()->assertJsonValidationErrors('senha');

    $this->actingAs($usuario)->putJson('/api/painel/perfil/senha', ['senha_atual' => 'password'] + $nova)->assertOk();

    expect(Hash::check('nova-senha-123', $usuario->fresh()->password))->toBeTrue();
});

test('foto vai para pessoas/ no bucket, troca apaga a anterior e remover limpa', function () {
    Storage::fake('s3');
    $usuario = User::factory()->create();
    // PNG de 1px em vez de `image()`: não depende da extensão GD.
    $png   = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==', true);
    $envia = fn () => $this->actingAs($usuario)->post('/api/painel/perfil/foto', ['arquivo' => UploadedFile::fake()->createWithContent('a.png', $png)], ['Accept' => 'application/json']);

    $envia()->assertOk()->assertJsonStructure(['foto_url']);
    $primeira = $usuario->fresh()->foto_caminho;
    expect($primeira)->toStartWith('pessoas/');
    Storage::disk('s3')->assertExists($primeira);

    $envia()->assertOk();
    Storage::disk('s3')->assertMissing($primeira);

    $this->actingAs($usuario)->deleteJson('/api/painel/perfil/foto')->assertOk()->assertJson(['foto_url' => null]);
    expect($usuario->fresh()->foto_caminho)->toBeNull();

    $this->actingAs($usuario)->post('/api/painel/perfil/foto', ['arquivo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

test('sem sessão responde 401', function () {
    $this->putJson('/api/painel/perfil', ['nome' => 'X'])->assertUnauthorized();
});
