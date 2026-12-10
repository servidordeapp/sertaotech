<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => test()->withHeader('Origin', 'http://localhost:5173'));

/** Pessoa com uma inscrição do tipo dado, para o papel alcançá-la. */
function pessoaDe(string $tipo, string $nome = 'Ana Lima'): Pessoa
{
    $pessoa = Pessoa::factory()->chamada($nome)->create();
    WaitlistEntry::factory()->state(['tipo' => $tipo, 'pessoa_id' => $pessoa->id, 'dados' => []])->create();

    return $pessoa;
}

test('financeiro não alcança nada de pessoa', function () {
    $pessoa = pessoaDe('patrocinador');

    $this->actingAs(User::factory()->perfil('financeiro')->create());

    $this->patchJson("/api/painel/pessoas/{$pessoa->id}", ['cidade' => 'X'])->assertForbidden();
    $this->postJson("/api/painel/pessoas/{$pessoa->id}/foto")->assertForbidden();
    $this->deleteJson("/api/painel/pessoas/{$pessoa->id}/foto")->assertForbidden();
});

test('o perfil é editado pela pessoa e a mudança fica auditada', function () {
    $pessoa = pessoaDe('patrocinador');

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->patchJson("/api/painel/pessoas/{$pessoa->id}", ['cidade' => 'Parnaíba', 'cargo' => 'Diretora', 'nome' => 'Ana Lima Souza'])
        ->assertOk()
        ->assertJsonPath('data.cidade', 'Parnaíba');

    $pessoa->refresh();
    expect($pessoa->cargo)->toBe('Diretora')
        ->and($pessoa->nome_normalizado)->toBe('ana lima souza')
        ->and(Auditoria::query()->where('acao', 'pessoa.alterou')->count())->toBe(1);
});

test('erro de validação do perfil volta por campo', function () {
    $pessoa = pessoaDe('patrocinador');

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->patchJson("/api/painel/pessoas/{$pessoa->id}", ['uf' => 'XX', 'linkedin' => 'nao-e-url', 'nome' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uf', 'linkedin', 'nome']);
});

test('quem não vê o tipo da pessoa recebe 404, e o admin alcança qualquer uma', function () {
    $palestrante = pessoaDe('palestrante');

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->patchJson("/api/painel/pessoas/{$palestrante->id}", ['cidade' => 'X'])->assertNotFound();

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/pessoas/{$palestrante->id}", ['cidade' => 'Y'])->assertOk();

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/painel/pessoas/{$palestrante->id}", ['cidade' => 'Z'])->assertOk();

    expect($palestrante->fresh()?->cidade)->toBe('Z');
});

test('pessoa anonimizada não é alcançada', function () {
    $pessoa = pessoaDe('palestrante');
    $pessoa->update(['anonimizado_em' => now()]);

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/painel/pessoas/{$pessoa->id}", ['cidade' => 'X'])->assertNotFound();
});

test('foto: sobe, troca apagando a anterior e remove', function () {
    Storage::fake('s3');
    $pessoa = pessoaDe('palestrante');
    $admin  = User::factory()->create();
    $png    = fn (string $nome): UploadedFile => UploadedFile::fake()->createWithContent(
        $nome,
        (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==', true),
    );

    $this->actingAs($admin)->post("/api/painel/pessoas/{$pessoa->id}/foto", ['arquivo' => $png('a.png')], ['Accept' => 'application/json'])->assertOk();
    $primeira = $pessoa->fresh()?->foto_caminho;
    expect($primeira)->toStartWith('pessoas/');
    Storage::disk('s3')->assertExists($primeira);

    $this->post("/api/painel/pessoas/{$pessoa->id}/foto", ['arquivo' => $png('b.png')], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('s3')->assertMissing($primeira);

    $segunda = $pessoa->fresh()?->foto_caminho;
    $this->deleteJson("/api/painel/pessoas/{$pessoa->id}/foto")->assertOk();
    Storage::disk('s3')->assertMissing($segunda);
    expect($pessoa->fresh()?->foto_caminho)->toBeNull();
});

test('foto recusa arquivo que não é imagem', function () {
    $pessoa = pessoaDe('palestrante');

    $this->actingAs(User::factory()->create())
        ->post("/api/painel/pessoas/{$pessoa->id}/foto", ['arquivo' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('arquivo');
});

/** Uma pessoa que é de tudo: lista de espera, palestrante em 2027, ingresso em 2026 e certificado. */
function pessoaCompleta(): Pessoa
{
    $pessoa = Pessoa::factory()->chamada('Ana Lima')->create(['email' => 'ana@ex.com', 'empresa' => 'ACME']);

    WaitlistEntry::factory()->state(['tipo' => 'palestrante', 'pessoa_id' => $pessoa->id, 'email' => 'ana+p@ex.com', 'nome' => 'Ana Lima'])->create();
    WaitlistEntry::factory()->patrocinador()->create(['pessoa_id' => $pessoa->id, 'email' => 'ana+s@ex.com', 'nome' => 'Ana Lima']);

    $palestrante = App\Models\Edicao::query()->where('ano', 2027)->firstOrFail()->palestrantes()->create([
        'nome' => 'Ana Lima', 'email' => 'ana@ex.com', 'pessoa_id' => $pessoa->id, 'status' => 'confirmado', 'cache_centavos' => 99900,
    ]);
    Auditoria::create(['user_id' => User::factory()->create()->id, 'acao' => 'palestrante.etapa', 'alvo' => "#{$palestrante->id} confirmado"]);

    $ingresso = App\Models\Participante::factory()->create(['pessoa_id' => $pessoa->id, 'email' => 'ana@ex.com', 'nome' => 'Ana L.']);
    App\Models\Certificado::factory()->emitido()->create([
        'pessoa_id' => $pessoa->id, 'participante_id' => $ingresso->id, 'email' => 'ana@ex.com', 'tipo' => 'participante',
    ]);
    Illuminate\Support\Facades\DB::table('emails_enviados')->insert(['para' => 'ana@ex.com', 'assunto' => 'Oi', 'enviado_em' => now()]);

    return $pessoa;
}

test('financeiro não lista nem abre ficha', function () {
    $pessoa = pessoaCompleta();

    $this->actingAs(User::factory()->perfil('financeiro')->create());

    $this->getJson('/api/painel/pessoas')->assertForbidden();
    $this->getJson("/api/painel/pessoas/{$pessoa->id}")->assertForbidden();
});

test('a ficha do admin traz uma linha por edição, a linha do tempo e os nomes usados', function () {
    $pessoa = pessoaCompleta();

    $ficha = $this->actingAs(User::factory()->create())->getJson("/api/painel/pessoas/{$pessoa->id}")->assertOk();

    $edicoes = collect($ficha->json('participacoes'));
    expect($edicoes->pluck('ano')->all())->toBe([2027, 2026])
        ->and($edicoes->firstWhere('ano', 2027)['papeis'][0])->toMatchArray(['tipo' => 'palestrante', 'situacao' => 'confirmado'])
        ->and($edicoes->firstWhere('ano', 2026)['papeis'][0])->toMatchArray(['tipo' => 'participante', 'situacao' => 'compareceu', 'certificado' => 'emitido'])
        ->and($ficha->json('nomes_usados'))->toEqualCanonicalizing(['Ana Lima', 'Ana L.'])
        ->and(collect($ficha->json('linha_do_tempo'))->pluck('tipo')->unique()->sort()->values()->all())
        ->toBe(['certificado', 'email', 'etapa', 'funil', 'ingresso', 'inscricao', 'presenca'])
        ->and($ficha->json('sem_pessoa'))->toBe(0)
        ->and($ficha->json('perfil.empresa'))->toBe('ACME');
});

test('uma edição aparece uma vez, mesmo com mais de um papel nela', function () {
    $pessoa = pessoaCompleta();
    App\Models\Participante::factory()->create([
        'pessoa_id' => $pessoa->id, 'edicao_id' => App\Models\Edicao::query()->where('ano', 2027)->value('id'),
    ]);

    $edicoes = collect($this->actingAs(User::factory()->create())->getJson("/api/painel/pessoas/{$pessoa->id}")->json('participacoes'));

    expect($edicoes)->toHaveCount(2)
        ->and($edicoes->firstWhere('ano', 2027)['papeis'])->toHaveCount(2);
});

test('curadoria só vê palestrante, e comercial só patrocinador, na ficha e na linha do tempo', function () {
    $pessoa = pessoaCompleta();

    $curadoria = $this->actingAs(User::factory()->perfil('curadoria')->create())->getJson("/api/painel/pessoas/{$pessoa->id}")->assertOk();
    $ficha     = json_encode($curadoria->json());

    expect(collect($curadoria->json('participacoes'))->pluck('papeis')->flatten(1)->pluck('tipo')->unique()->all())->toBe(['palestrante'])
        ->and($curadoria->json('nomes_usados'))->toBe(['Ana Lima'])
        ->and(collect($curadoria->json('linha_do_tempo'))->pluck('tipo')->unique()->sort()->values()->all())->toBe(['etapa', 'funil', 'inscricao'])
        ->and($ficha)->not->toContain('patrocinador')->not->toContain('ingresso')->not->toContain('Ana L.')
        // Nem cachê nem e-mail enviado vazam.
        ->and($ficha)->not->toContain('99900')->not->toContain('emails')
        ->and($curadoria->json('sem_pessoa'))->toBeNull();

    $comercial = $this->actingAs(User::factory()->perfil('comercial')->create())->getJson("/api/painel/pessoas/{$pessoa->id}")->assertOk();

    expect($comercial->json('participacoes'))->toBe([])
        ->and(collect($comercial->json('linha_do_tempo'))->pluck('tipo')->all())->toBe(['inscricao'])
        ->and(json_encode($comercial->json()))->not->toContain('palestrante');
});

test('e-mails enviados na linha do tempo são só do admin', function () {
    $pessoa = pessoaCompleta();

    $tipos = fn (string $papel): array => collect(
        $this->actingAs(User::factory()->perfil($papel)->create())->getJson("/api/painel/pessoas/{$pessoa->id}")->json('linha_do_tempo'),
    )->pluck('tipo')->all();

    expect($tipos('admin'))->toContain('email')
        ->and($tipos('curadoria'))->not->toContain('email')
        ->and($tipos('comercial'))->not->toContain('email');
});

test('a ficha de quem o papel não alcança é 404', function () {
    $pessoa = pessoaCompleta();
    $so     = Pessoa::factory()->create();
    WaitlistEntry::factory()->state(['tipo' => 'palestrante', 'pessoa_id' => $so->id])->create();

    $this->actingAs(User::factory()->perfil('comercial')->create())->getJson("/api/painel/pessoas/{$so->id}")->assertNotFound();
    $this->getJson("/api/painel/pessoas/{$pessoa->id}")->assertOk();
});

test('a busca acha por nome, e-mail ou empresa, respeita o papel e esconde anonimizadas', function () {
    $ana  = pessoaCompleta();
    $beto = Pessoa::factory()->chamada('Beto Árvore')->create(['email' => 'beto@ex.com', 'empresa' => 'Globex']);
    WaitlistEntry::factory()->state(['tipo' => 'palestrante', 'pessoa_id' => $beto->id])->create();
    $anonima = Pessoa::factory()->chamada('Ana Apagada')->create(['anonimizado_em' => now()]);
    WaitlistEntry::factory()->state(['pessoa_id' => $anonima->id])->create();

    $achados = fn (string $papel, string $busca): array => collect(
        $this->actingAs(User::factory()->perfil($papel)->create())->getJson('/api/painel/pessoas?busca='.urlencode($busca))->assertOk()->json('data'),
    )->pluck('id')->all();

    expect($achados('admin', 'ana'))->toBe([$ana->id])
        ->and($achados('admin', 'ANA@ex.com'))->toBe([$ana->id])
        ->and($achados('admin', 'globex'))->toBe([$beto->id])
        ->and($achados('admin', 'arvore'))->toBe([$beto->id])
        ->and($achados('admin', ''))->toEqualCanonicalizing([$ana->id, $beto->id])
        ->and($achados('comercial', ''))->toBe([$ana->id])
        ->and($achados('curadoria', ''))->toEqualCanonicalizing([$ana->id, $beto->id]);
});

test('a busca mostra só os papéis que o usuário já vê', function () {
    pessoaCompleta();

    $linha = fn (string $papel): array => $this->actingAs(User::factory()->perfil($papel)->create())->getJson('/api/painel/pessoas')->json('data.0.papeis');

    expect($linha('admin'))->toEqualCanonicalizing(['palestrante', 'patrocinador', 'participante'])
        ->and($linha('curadoria'))->toBe(['palestrante'])
        ->and($linha('comercial'))->toBe(['patrocinador']);
});

test('curinga na busca é texto, não padrão', function () {
    pessoaCompleta();

    $this->actingAs(User::factory()->create())->getJson('/api/painel/pessoas?busca=%25')->assertOk()->assertJsonCount(0, 'data');
});

test('a busca valida os parâmetros', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/painel/pessoas?por_pagina=999')->assertUnprocessable()->assertJsonValidationErrors('por_pagina');
});
