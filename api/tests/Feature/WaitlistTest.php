<?php

declare(strict_types=1);

use App\Mail\InscricaoRecebida;
use App\Mail\NovaInscricao;
use App\Models\Pessoa;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function participante(array $extra = []): array
{
    return [
        'nome'   => 'Ana', 'email' => 'Ana@Ex.com', 'whatsapp' => '(86) 99999-9999',
        'cidade' => 'Parnaíba', 'perfil' => 'Estudante',
        'lgpd'   => true, 'lgpd_versao' => WaitlistEntry::LGPD_VERSAO,
        ...$extra,
    ];
}

test('participante entra na lista e o aceite da LGPD fica registrado', function () {
    $this->postJson('/api/lista-de-espera/participante', participante())->assertCreated();

    $e = WaitlistEntry::sole();
    expect($e->email)->toBe('ana@ex.com')
        ->and($e->whatsapp)->toBe('86999999999')
        ->and($e->lgpd_versao)->toBe(WaitlistEntry::LGPD_VERSAO)
        ->and($e->compartilhamento_aceito_em)->toBeNull()
        ->and($e->dados)->toBe(['cidade' => 'Parnaíba', 'perfil' => 'Estudante']);
});

test('compartilhamento desmarcado não bloqueia; marcado grava versão e data', function () {
    $this->postJson('/api/lista-de-espera/participante', participante(['compartilhamento' => false]))->assertCreated();
    $this->postJson('/api/lista-de-espera/participante', participante([
        'compartilhamento' => true, 'compartilhamento_versao' => WaitlistEntry::COMPARTILHAMENTO_VERSAO,
    ]))->assertCreated();

    expect(WaitlistEntry::count())->toBe(1)
        ->and(WaitlistEntry::sole()->compartilhamento_versao)->toBe(WaitlistEntry::COMPARTILHAMENTO_VERSAO);
});

test('sem consentimento de LGPD rejeita', function () {
    $this->postJson('/api/lista-de-espera/participante', participante(['lgpd' => false]))
        ->assertUnprocessable()->assertJsonValidationErrors('lgpd');
});

test('palestrante e patrocinador têm campos próprios', function () {
    $base = ['email' => 'a@b.co', 'whatsapp' => '86999999999', 'lgpd' => true, 'lgpd_versao' => WaitlistEntry::LGPD_VERSAO];

    $this->postJson('/api/lista-de-espera/palestrante', $base + [
        'nome' => 'Bia', 'tema' => 'PHP', 'experiencia' => 'Nunca palestrei', 'perfil_online' => 'https://github.com/bia',
    ])->assertCreated();
    $this->postJson('/api/lista-de-espera/patrocinador', $base + [
        'empresa' => 'ACME', 'contato' => 'Caio', 'cota' => 'Ouro',
    ])->assertCreated();

    expect(WaitlistEntry::where('nome', 'Caio')->count())->toBe(1);
});

test('tipo desconhecido dá 404', function () {
    $this->postJson('/api/lista-de-espera/outro', participante())->assertNotFound();
});

test('primeira inscrição enfileira confirmação e um e-mail por admin; reenvio não repete', function () {
    Mail::fake();
    config(['mail.admins' => ['a@adm.co', 'b@adm.co']]);

    $this->postJson('/api/lista-de-espera/participante', participante())->assertCreated();
    $this->postJson('/api/lista-de-espera/participante', participante())->assertCreated();

    Mail::assertQueued(InscricaoRecebida::class, 1);
    Mail::assertQueued(InscricaoRecebida::class, fn ($m) => $m->hasTo('ana@ex.com'));
    Mail::assertQueued(NovaInscricao::class, 2);
    Mail::assertQueued(NovaInscricao::class, fn ($m) => $m->hasTo('a@adm.co'));
    Mail::assertQueued(NovaInscricao::class, fn ($m) => $m->hasTo('b@adm.co'));
});

test('e-mails renderizam', function () {
    $e = WaitlistEntry::create([
        'tipo'  => 'participante', 'nome' => 'Ana & Cia', 'email' => 'ana@ex.com', 'whatsapp' => '86999999999',
        'dados' => ['cidade' => 'Parnaíba'], 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(),
    ]);

    // No HTML o nome sai escapado: é texto que a pessoa digitou.
    (new InscricaoRecebida($e))
        ->assertSeeInHtml('Ana &amp; Cia', false)
        ->assertSeeInHtml('lista de espera de participantes')
        ->assertSeeInText('Ana & Cia');

    expect((new NovaInscricao($e))->render())->toContain('cidade: Parnaíba');
});

test('a inscrição cria a pessoa, e outra inscrição do mesmo e-mail reaproveita', function () {
    $this->postJson('/api/lista-de-espera/participante', participante())->assertCreated();
    $this->postJson('/api/lista-de-espera/palestrante', [
        'nome'        => 'Ana Souza', 'email' => 'ana@ex.com', 'whatsapp' => '86999999999', 'tema' => 'PHP',
        'experiencia' => 'Nunca palestrei', 'lgpd' => true, 'lgpd_versao' => WaitlistEntry::LGPD_VERSAO,
    ])->assertCreated();

    $pessoa = Pessoa::sole();

    expect($pessoa->email)->toBe('ana@ex.com')
        ->and($pessoa->whatsapp)->toBe('86999999999')
        ->and($pessoa->cidade)->toBe('Parnaíba')
        ->and(WaitlistEntry::query()->where('pessoa_id', $pessoa->id)->count())->toBe(2);
});
