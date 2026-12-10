<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\CodigoDeAcesso;
use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\Participante;
use App\Models\Pessoa;
use App\Models\SessaoParticipante;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => test()->withHeader('Origin', 'http://localhost:5173'));

test('só admin alcança e-mails, LGPD e auditoria', function (string $papel) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/emails')->assertForbidden();
    $this->getJson('/api/painel/lgpd?email=ana@ex.com')->assertForbidden();
    $this->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertForbidden();
    $this->getJson('/api/painel/auditorias')->assertForbidden();
})->with(['comercial', 'curadoria']);

test('a consulta devolve tudo que temos da pessoa e fica registrada', function () {
    WaitlistEntry::factory()->create(['email' => 'ana@ex.com']);
    WaitlistEntry::factory()->palestrante()->create(['email' => 'ana@ex.com']);
    WaitlistEntry::factory()->create(['email' => 'outra@ex.com']);
    DB::table('emails_enviados')->insert([
        ['para' => 'ana@ex.com', 'assunto' => 'Inscrição recebida', 'enviado_em' => now()],
        ['para' => 'outra@ex.com', 'assunto' => 'Inscrição recebida', 'enviado_em' => now()],
    ]);

    $usuario  = User::factory()->create();
    $resposta = $this->actingAs($usuario)->getJson('/api/painel/lgpd?email=ANA@ex.com')->assertOk();

    expect($resposta->json('inscricoes'))->toHaveCount(2)
        ->and($resposta->json('emails'))->toHaveCount(1);

    $registro = Auditoria::sole();
    expect($registro->acao)->toBe('lgpd.consulta')
        ->and($registro->alvo)->toBe('ana@ex.com')
        ->and($registro->user_id)->toBe($usuario->id);
});

test('anonimizar apaga quem era e guarda a prova do consentimento', function () {
    $inscricao = WaitlistEntry::factory()->create([
        'email' => 'ana@ex.com', 'nome' => 'Ana', 'whatsapp' => '86999998888',
    ]);
    DB::table('emails_enviados')->insert(['para' => 'ana@ex.com', 'assunto' => 'Oi', 'enviado_em' => now()]);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])
        ->assertOk()
        ->assertJson(['inscricoes' => 1, 'emails' => 1]);

    $inscricao->refresh();
    expect($inscricao->nome)->toBe(WaitlistEntry::ANONIMO)
        ->and($inscricao->email)->not->toContain('ana@ex.com')
        ->and($inscricao->whatsapp)->toBe('')
        ->and($inscricao->dados)->toBe([])
        ->and($inscricao->anonimizado_em)->not->toBeNull()
        // A prova de que houve consentimento continua de pé.
        ->and($inscricao->lgpd_versao)->toBe(WaitlistEntry::LGPD_VERSAO)
        ->and($inscricao->lgpd_aceito_em)->not->toBeNull();

    $registro = DB::table('emails_enviados')->sole();
    expect($registro->para)->toBe('sha256:'.hash('sha256', 'ana@ex.com'))
        ->and($registro->assunto)->toBe('Oi');

    expect(Auditoria::sole()->acao)->toBe('lgpd.anonimizacao');
});

test('anonimizar as duas inscrições da mesma pessoa não colide no índice único', function () {
    WaitlistEntry::factory()->create(['email' => 'ana@ex.com']);
    WaitlistEntry::factory()->palestrante()->create(['email' => 'ana@ex.com']);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])
        ->assertOk()
        ->assertJson(['inscricoes' => 2]);

    expect(WaitlistEntry::query()->whereNotNull('anonimizado_em')->count())->toBe(2);
});

test('a consulta inclui os ingressos da pessoa nas edições', function () {
    Participante::factory()->create(['email' => 'ana@ex.com']);
    Participante::factory()->create(['email' => 'outra@ex.com']);

    $resposta = $this->actingAs(User::factory()->create())
        ->getJson('/api/painel/lgpd?email=ana@ex.com')
        ->assertOk();

    expect($resposta->json('participantes'))->toHaveCount(1)
        ->and($resposta->json('participantes.0.email'))->toBe('ana@ex.com');
});

test('anonimizar tira quem era do ingresso e mantém a presença na conta do evento', function () {
    $participante = Participante::factory()->create([
        'email'    => 'ana@ex.com',
        'nome'     => 'Ana',
        'telefone' => '86999998888',
        'ingresso' => 'AAAA-01-0001',
        'pedido'   => 'PED1',
        'cupom'    => 'PALESTRANTE',
    ]);
    $outro = Participante::factory()->create(['email' => 'outra@ex.com']);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])
        ->assertOk()
        ->assertJson(['inscricoes' => 0, 'participantes' => 1]);

    $participante->refresh();
    expect($participante->nome)->toBe(WaitlistEntry::ANONIMO)
        ->and($participante->email)->not->toContain('ana@ex.com')
        ->and($participante->telefone)->toBeNull()
        ->and($participante->ingresso)->not->toBe('AAAA-01-0001')
        ->and($participante->pedido)->not->toBe('PED1')
        ->and($participante->anonimizado_em)->not->toBeNull()
        ->and($participante->compareceu)->toBeTrue()
        ->and($participante->cupom)->toBe('PALESTRANTE');

    expect($outro->fresh()->email)->toBe('outra@ex.com');
});

test('anonimizar dois ingressos do mesmo e-mail não colide no índice único', function () {
    Participante::factory()->count(2)->create(['email' => 'ana@ex.com']);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])
        ->assertOk()
        ->assertJson(['participantes' => 2]);

    expect(Participante::query()->whereNotNull('anonimizado_em')->count())->toBe(2);
});

test('e-mail inválido não passa', function () {
    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'nao-e-email'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    expect(Auditoria::count())->toBe(0);
});

test('o export da lista vira linha de auditoria', function () {
    WaitlistEntry::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get('/api/painel/inscricoes/export?tipo=participante')
        ->assertOk();

    $registro = Auditoria::sole();
    expect($registro->acao)->toBe('inscricoes.export')
        ->and($registro->alvo)->toBe('tipo=participante');
});

test('a auditoria lista do mais novo para o mais velho, com quem fez', function () {
    $usuario = User::factory()->create(['name' => 'Joana']);

    $this->actingAs($usuario)->getJson('/api/painel/lgpd?email=ana@ex.com')->assertOk();
    $this->getJson('/api/painel/lgpd?email=bia@ex.com')->assertOk();

    $resposta = $this->getJson('/api/painel/auditorias')->assertOk();

    expect($resposta->json('data.0.alvo'))->toBe('bia@ex.com')
        ->and($resposta->json('data.0.user.name'))->toBe('Joana')
        ->and($resposta->json('total'))->toBe(2);
});

test('a exclusão por e-mail anonimiza a pessoa do cadastro e tira a foto do bucket', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('pessoas/ana.png', 'x');

    $pessoa = Pessoa::factory()->chamada('Ana Lima')->create([
        'email' => 'ana@ex.com', 'whatsapp' => '86999998888', 'cidade' => 'Parnaíba', 'uf' => 'PI', 'empresa' => 'ACME',
        'cargo' => 'Dev', 'linkedin' => 'https://ex.com/ana', 'minibio' => 'Oi', 'foto_caminho' => 'pessoas/ana.png',
    ]);
    $inscricao = WaitlistEntry::factory()->create(['email' => 'ana@ex.com', 'pessoa_id' => $pessoa->id]);
    $ingresso  = Participante::factory()->create(['email' => 'ana@ex.com', 'pessoa_id' => $pessoa->id]);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk();

    $pessoa->refresh();
    expect($pessoa->nome)->toBe(WaitlistEntry::ANONIMO)
        ->and($pessoa->email)->toBe('anonimizado+'.$pessoa->id.'@anonimizado.invalid')
        ->and($pessoa->whatsapp)->toBeNull()
        ->and($pessoa->cidade)->toBeNull()
        ->and($pessoa->empresa)->toBeNull()
        ->and($pessoa->cargo)->toBeNull()
        ->and($pessoa->linkedin)->toBeNull()
        ->and($pessoa->minibio)->toBeNull()
        ->and($pessoa->foto_caminho)->toBeNull()
        ->and($pessoa->anonimizado_em)->not->toBeNull()
        // O vínculo e a prova de consentimento seguem de pé.
        ->and($inscricao->fresh()?->pessoa_id)->toBe($pessoa->id)
        ->and($inscricao->fresh()?->lgpd_aceito_em)->not->toBeNull()
        ->and($ingresso->fresh()?->anonimizado_em)->not->toBeNull();

    Storage::disk('s3')->assertMissing('pessoas/ana.png');
});

test('foto que a ficha de palestrante e a pessoa dividem sai uma vez só do bucket', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('pessoas/ana.png', 'x');

    $pessoa = Pessoa::factory()->create(['email' => 'ana@ex.com', 'foto_caminho' => 'pessoas/ana.png']);
    Edicao::query()->where('ano', 2027)->firstOrFail()->palestrantes()->create([
        'nome' => 'Ana', 'email' => 'ana@ex.com', 'pessoa_id' => $pessoa->id, 'foto_caminho' => 'pessoas/ana.png',
    ]);

    $this->actingAs(User::factory()->create())->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk();

    Storage::disk('s3')->assertMissing('pessoas/ana.png');
    expect(Palestrante::sole()->foto_caminho)->toBeNull();
});

test('e-mail dividido exige escolher a pessoa e não apaga ninguém sem isso', function () {
    $mae   = Pessoa::factory()->chamada('Maria José')->create(['email' => 'casa@ex.com']);
    $filho = Pessoa::factory()->chamada('João Pedro')->create(['email' => 'casa@ex.com']);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'casa@ex.com'])
        ->assertUnprocessable()
        ->assertJsonPath('pessoas.0.nome', 'Maria José')
        ->assertJsonPath('pessoas.1.nome', 'João Pedro');

    expect($mae->fresh()?->anonimizado_em)->toBeNull()->and($filho->fresh()?->anonimizado_em)->toBeNull();
});

test('excluir uma pessoa do e-mail dividido não toca a outra nem o histórico dela', function () {
    $mae   = Pessoa::factory()->chamada('Maria José')->create(['email' => 'casa@ex.com', 'cidade' => 'Parnaíba']);
    $filho = Pessoa::factory()->chamada('João Pedro')->create(['email' => 'casa@ex.com']);

    $deMae   = Participante::factory()->create(['email' => 'casa@ex.com', 'nome' => 'Maria José', 'pessoa_id' => $mae->id]);
    $doFilho = Participante::factory()->create(['email' => 'casa@ex.com', 'nome' => 'João Pedro', 'pessoa_id' => $filho->id]);
    $orfa    = WaitlistEntry::factory()->create(['email' => 'casa@ex.com', 'pessoa_id' => null]);
    DB::table('emails_enviados')->insert(['para' => 'casa@ex.com', 'assunto' => 'Oi', 'enviado_em' => now()]);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'casa@ex.com', 'pessoa_id' => $filho->id])
        ->assertOk()
        ->assertJson(['participantes' => 1, 'inscricoes' => 0, 'emails' => 0]);

    expect($filho->fresh()?->anonimizado_em)->not->toBeNull()
        ->and($doFilho->fresh()?->anonimizado_em)->not->toBeNull()
        ->and($mae->fresh()?->anonimizado_em)->toBeNull()
        ->and($mae->fresh()?->cidade)->toBe('Parnaíba')
        ->and($deMae->fresh()?->anonimizado_em)->toBeNull()
        ->and($deMae->fresh()?->nome)->toBe('Maria José')
        // A ficha sem pessoa não é de ninguém que se saiba: fica, e o log de envio também.
        ->and($orfa->fresh()?->anonimizado_em)->toBeNull()
        ->and(DB::table('emails_enviados')->sole()->para)->toBe('casa@ex.com');

    // Sobrou uma só: agora o e-mail já não é dividido e a exclusão por e-mail vale para ela.
    $this->deleteJson('/api/painel/lgpd', ['email' => 'casa@ex.com'])->assertOk();
    expect($mae->fresh()?->anonimizado_em)->not->toBeNull()
        ->and(DB::table('emails_enviados')->sole()->para)->toBe('sha256:'.hash('sha256', 'casa@ex.com'));
});

test('pessoa de outro e-mail não passa como escolha', function () {
    $outra = Pessoa::factory()->create(['email' => 'outra@ex.com']);

    $this->actingAs(User::factory()->create())
        ->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com', 'pessoa_id' => $outra->id])
        ->assertUnprocessable()->assertJsonValidationErrors('pessoa_id');

    expect($outra->fresh()?->anonimizado_em)->toBeNull();
});

test('a consulta traz a pessoa, lista as do e-mail dividido e conta as fichas sem pessoa', function () {
    $mae = Pessoa::factory()->chamada('Maria José')->create(['email' => 'casa@ex.com']);
    Pessoa::factory()->chamada('João Pedro')->create(['email' => 'casa@ex.com']);
    Participante::factory()->create(['email' => 'casa@ex.com', 'pessoa_id' => $mae->id]);
    WaitlistEntry::factory()->create(['email' => 'casa@ex.com']);

    $admin = User::factory()->create();

    $dividido = $this->actingAs($admin)->getJson('/api/painel/lgpd?email=casa@ex.com')->assertOk();
    expect($dividido->json('pessoas'))->toHaveCount(2)
        ->and($dividido->json('pessoa'))->toBeNull()
        ->and($dividido->json('participantes'))->toHaveCount(1 + 0)
        ->and($dividido->json('sem_pessoa'))->toBe(0);

    $escolhida = $this->getJson('/api/painel/lgpd?email=casa@ex.com&pessoa_id='.$mae->id)->assertOk();
    expect($escolhida->json('pessoa.nome'))->toBe('Maria José')
        ->and($escolhida->json('inscricoes'))->toHaveCount(0)
        ->and($escolhida->json('sem_pessoa'))->toBe(1);

    expect(Auditoria::query()->where('alvo', 'casa@ex.com pessoa #'.$mae->id)->exists())->toBeTrue();
});

test('só admin escolhe pessoa na LGPD', function (string $papel) {
    $pessoa = Pessoa::factory()->create(['email' => 'ana@ex.com']);
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/lgpd?email=ana@ex.com&pessoa_id='.$pessoa->id)->assertForbidden();
    $this->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com', 'pessoa_id' => $pessoa->id])->assertForbidden();

    expect($pessoa->fresh()?->anonimizado_em)->toBeNull();
})->with(['comercial', 'curadoria', 'financeiro']);

test('a exclusão derruba as sessões e apaga os códigos do app do participante', function () {
    [, $token] = SessaoParticipante::abre('ana@ex.com', '2026-11', null);
    SessaoParticipante::abre('outra@ex.com', '2026-11', null);
    CodigoDeAcesso::factory()->create(['email' => 'ana@ex.com']);
    CodigoDeAcesso::factory()->create(['email' => 'outra@ex.com']);

    $admin = User::factory()->create();
    $this->actingAs($admin)->getJson('/api/painel/lgpd?email=ana@ex.com')->assertOk()
        ->assertJsonPath('app', ['sessoes' => 1, 'codigos' => 1]);

    $this->actingAs($admin)->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk();

    expect(SessaoParticipante::query()->pluck('email')->all())->toBe(['outra@ex.com'])
        ->and(CodigoDeAcesso::query()->pluck('email')->all())->toBe(['outra@ex.com']);

    // O token deixa de valer (o middleware só consulta esta tabela).
    expect(SessaoParticipante::doToken($token))->toBeNull();
});
