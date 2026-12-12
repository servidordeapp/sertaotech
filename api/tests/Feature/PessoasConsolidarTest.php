<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Certificado;
use App\Models\Palestrante;
use App\Models\Participante;
use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const PERGUNTA = 'Como tratar este e-mail?';
const OPCOES   = ['Uma pessoa só', 'Pessoas diferentes (uma por nome)', 'Decidir depois'];

beforeEach(function () {
    $this->admin = User::factory()->create(['email' => 'admin@ex.com']);

    // O mesmo e-mail com dois nomes: ingresso abreviado e ingresso completo.
    $this->abreviado = Participante::factory()->create(['email' => 'casa@ex.com', 'nome' => 'Mayk Douglas']);
    $this->completo  = Participante::factory()->create(['email' => 'casa@ex.com', 'nome' => 'Mayk Douglas dos Santos Lima']);
});

function consolida(array $opcoes = []): Illuminate\Testing\PendingCommand
{
    return test()->artisan('pessoas:consolidar', ['--tenant' => 'sertaotech', '--por' => 'admin@ex.com', ...$opcoes]);
}

test('uma pessoa só: o nome mais completo vem pré-selecionado e todas as fichas vinculam', function () {
    consolida()
        ->expectsChoice(PERGUNTA, 'Uma pessoa só', OPCOES)
        ->expectsChoice('Qual nome usar?', 'Mayk Douglas dos Santos Lima', ['Mayk Douglas', 'Mayk Douglas dos Santos Lima', 'Digitar outro nome'])
        ->assertSuccessful();

    $pessoa = Pessoa::sole();
    expect($pessoa->nome)->toBe('Mayk Douglas dos Santos Lima')
        ->and($this->abreviado->fresh()?->pessoa_id)->toBe($pessoa->id)
        ->and($this->completo->fresh()?->pessoa_id)->toBe($pessoa->id);

    $registro = Auditoria::sole();
    expect($registro->acao)->toBe('pessoas.consolidacao')
        ->and($registro->user_id)->toBe($this->admin->id)
        ->and($registro->alvo)->toBe('casa@ex.com Uma pessoa só');
});

test('pessoas diferentes: cria uma por nome e vincula cada ficha à sua', function () {
    consolida()->expectsChoice(PERGUNTA, 'Pessoas diferentes (uma por nome)', OPCOES)->assertSuccessful();

    expect(Pessoa::count())->toBe(2)
        ->and($this->abreviado->fresh()?->pessoa_id)->not->toBe($this->completo->fresh()?->pessoa_id)
        ->and($this->abreviado->fresh()?->pessoa->nome)->toBe('Mayk Douglas');
});

test('decidir depois não cria nada e volta a perguntar na próxima execução', function () {
    consolida()->expectsChoice(PERGUNTA, 'Decidir depois', OPCOES)->assertSuccessful();

    expect(Pessoa::count())->toBe(0)->and($this->abreviado->fresh()?->pessoa_id)->toBeNull();

    consolida()->expectsChoice(PERGUNTA, 'Pessoas diferentes (uma por nome)', OPCOES)->assertSuccessful();

    expect(Pessoa::count())->toBe(2);
});

test('rodar de novo não pergunta o que já foi decidido nem cria pessoa', function () {
    consolida()->expectsChoice(PERGUNTA, 'Pessoas diferentes (uma por nome)', OPCOES)->assertSuccessful();

    consolida()->doesntExpectOutputToContain('casa@ex.com')->assertSuccessful();

    expect(Pessoa::count())->toBe(2);
});

test('--dry-run pergunta, mas não grava', function () {
    consolida(['--dry-run' => true])
        ->expectsChoice(PERGUNTA, 'Pessoas diferentes (uma por nome)', OPCOES)
        ->expectsOutputToContain('Simulação: nada foi gravado.')
        ->assertSuccessful();

    expect(Pessoa::count())->toBe(0)->and(Auditoria::count())->toBe(0)->and($this->abreviado->fresh()?->pessoa_id)->toBeNull();
});

test('--sem-perguntar decide só quando um nome contém o outro e adia o ambíguo', function () {
    Participante::factory()->create(['email' => 'ambiguo@ex.com', 'nome' => 'Maria José']);
    Participante::factory()->create(['email' => 'ambiguo@ex.com', 'nome' => 'João Pedro']);

    consolida(['--sem-perguntar' => true])->assertSuccessful();

    expect(Pessoa::query()->where('email', 'casa@ex.com')->sole()->nome)->toBe('Mayk Douglas dos Santos Lima')
        ->and(Pessoa::query()->where('email', 'ambiguo@ex.com')->exists())->toBeFalse()
        ->and(Auditoria::sole()->alvo)->toContain('casa@ex.com');
});

test('sem terminal e sem --sem-perguntar o comando recusa rodar', function () {
    $this->artisan('pessoas:consolidar', ['--tenant' => 'sertaotech', '--por' => 'admin@ex.com', '--no-interaction' => true])->assertFailed();

    expect(Pessoa::count())->toBe(0);
});

test('só admin responde pela consolidação', function () {
    User::factory()->perfil('curadoria')->create(['email' => 'cur@ex.com']);

    $this->artisan('pessoas:consolidar', ['--tenant' => 'sertaotech', '--por' => 'cur@ex.com', '--sem-perguntar' => true])->assertFailed();

    expect(Pessoa::count())->toBe(0);
});

test('e-mail com um nome só vira uma pessoa com o perfil da fonte mais confiável', function () {
    $edicao = Participante::query()->first()?->edicao;
    $edicao?->palestrantes()->create([
        'nome' => 'Ana Lima', 'email' => 'ana@ex.com', 'whatsapp' => '86911112222', 'cidade' => 'Teresina',
        'uf'   => 'PI', 'foto_caminho' => 'pessoas/ana.png', 'genero' => 'feminino',
    ]);
    WaitlistEntry::factory()->create(['email' => 'ana@ex.com', 'nome' => 'ana  lima', 'whatsapp' => '86900000000', 'dados' => ['cidade' => 'Parnaíba', 'empresa' => 'ACME']]);
    $ingresso = Participante::factory()->create(['email' => 'ana@ex.com', 'nome' => 'ANA LIMA', 'telefone' => '86955554444']);

    consolida(['--sem-perguntar' => true])->assertSuccessful();

    $pessoa = Pessoa::query()->where('email', 'ana@ex.com')->sole();
    expect($pessoa->whatsapp)->toBe('86911112222')
        ->and($pessoa->cidade)->toBe('Teresina')
        ->and($pessoa->empresa)->toBe('ACME')
        ->and($pessoa->uf)->toBe('PI')
        ->and($pessoa->genero)->toBe('feminino')
        ->and($pessoa->foto_caminho)->toBe('pessoas/ana.png')
        ->and($ingresso->fresh()?->pessoa_id)->toBe($pessoa->id)
        ->and(Palestrante::sole()->pessoa_id)->toBe($pessoa->id)
        ->and(WaitlistEntry::sole()->pessoa_id)->toBe($pessoa->id);
});

test('certificado emitido herda a pessoa do ingresso sem quebrar a trava', function () {
    $certificado = Certificado::factory()->emitido()->create(['participante_id' => $this->completo->id, 'email' => 'casa@ex.com']);

    consolida()->expectsChoice(PERGUNTA, 'Uma pessoa só', OPCOES)
        ->expectsChoice('Qual nome usar?', 'Mayk Douglas dos Santos Lima', ['Mayk Douglas', 'Mayk Douglas dos Santos Lima', 'Digitar outro nome'])
        ->assertSuccessful();

    expect($certificado->fresh()?->pessoa_id)->toBe(Pessoa::sole()->id);
});

test('ficha anonimizada fica sem vínculo e não cria pessoa', function () {
    Participante::factory()->create(['email' => 'anonimizado+9@anonimizado.invalid', 'nome' => 'anonimizado', 'anonimizado_em' => now()]);

    consolida(['--sem-perguntar' => true])->assertSuccessful();

    expect(Pessoa::query()->where('email', 'like', 'anonimizado%')->exists())->toBeFalse();
});
