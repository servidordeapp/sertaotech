<?php

declare(strict_types=1);

use App\Models\Certificado;
use App\Models\Edicao;
use App\Models\SessaoParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function comoParticipante(string $email): void
{
    [, $token] = SessaoParticipante::abre($email, '2026-11', null);
    test()->withToken($token);
}

test('lista os certificados emitidos do e-mail, do mais novo ao mais velho, no formato do contrato', function () {
    $antigo = Certificado::factory()->emitido()->create(['email' => 'ana@ex.com', 'emitido_em' => now()->subDays(3)]);
    $novo   = Certificado::factory()->emitido()->create([
        'email' => 'ana@ex.com', 'tipo' => 'palestrante', 'titulo' => 'Palestra X', 'carga_horaria' => 1,
    ]);
    comoParticipante('ana@ex.com');

    $resposta = $this->getJson('/api/app/certificados')->assertOk();

    expect($resposta->json('data.*.codigo'))->toBe([$novo->codigo, $antigo->codigo]);
    $resposta->assertJsonPath('data.0.tipo', 'palestrante')
        ->assertJsonPath('data.0.titulo', 'Palestra X')
        ->assertJsonPath('data.0.carga_horaria', 1)
        ->assertJsonPath('data.0.edicao', ['ano' => 2026, 'numero' => '2ª', 'data' => '2026-10-09'])
        ->assertJsonPath('data.0.url_validacao', $novo->urlDeValidacao())
        ->assertJsonPath('data.0.pdf_url', $novo->pdfUrl());
    expect(array_keys($resposta->json('data.0')))->not->toContain('email', 'nome');
});

test('rascunho, descartado, revogado e anonimizado não entram', function () {
    Certificado::factory()->create(['email' => 'ana@ex.com']);
    Certificado::factory()->create(['email' => 'ana@ex.com', 'descartado_em' => now()]);
    $revogado = Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);
    $revogado->update(['revogado_em' => now(), 'motivo_revogacao' => 'Erro']);
    $anonimizado = Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);
    Certificado::query()->whereKey($anonimizado->id)->update(['anonimizado_em' => now()]);
    $valido = Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);
    comoParticipante('ana@ex.com');

    $this->getJson('/api/app/certificados')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.codigo', $valido->codigo);
});

test('lista vazia não é erro', function () {
    comoParticipante('ana@ex.com');

    $this->getJson('/api/app/certificados')->assertOk()->assertExactJson(['data' => []]);
});

test('um participante nunca vê o certificado de outro e-mail', function () {
    Certificado::factory()->emitido()->create(['email' => 'outra@ex.com']);
    $minha = Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);
    comoParticipante('ana@ex.com');

    $resposta = $this->getJson('/api/app/certificados')->assertOk();

    expect($resposta->json('data.*.codigo'))->toBe([$minha->codigo]);
});

test('junta as edições do e-mail, sem escolher uma "atual"', function () {
    $edicao25 = Edicao::query()->where('ano', 2025)->value('id');
    Certificado::factory()->emitido()->create(['email' => 'ana@ex.com', 'edicao_id' => $edicao25, 'emitido_em' => now()->subYear()]);
    Certificado::factory()->emitido()->create(['email' => 'ana@ex.com']);
    comoParticipante('ana@ex.com');

    $resposta = $this->getJson('/api/app/certificados')->assertOk();

    expect($resposta->json('data.*.edicao.ano'))->toBe([2026, 2025]);
});
