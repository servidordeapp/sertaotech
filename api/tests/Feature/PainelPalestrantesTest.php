<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Edicao;
use App\Models\Palestrante;
use App\Models\Pessoa;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

/** @param array<string, mixed> $campos */
function palestrante(array $campos = [], int $ano = 2027): Palestrante
{
    return Edicao::query()->where('ano', $ano)->firstOrFail()->palestrantes()->create([
        'nome'  => 'Ana Lima',
        'email' => 'ana@ex.com',
        ...$campos,
    ]);
}

/**
 * PNG de 1x1 pixel. `UploadedFile::fake()->image()` exige a extensão GD, que a
 * imagem Docker da api não tem; o validador `mimes` olha o conteúdo, não o nome.
 */
function imagemFalsa(string $nome): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $nome,
        (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/iZk9HQAAAABJRU5ErkJggg==', true),
    );
}

test('quem vê o funil de palestrantes', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/palestrantes/2027')->assertStatus($status);
    $this->getJson('/api/painel/palestrantes/2027/lista-de-espera')->assertStatus($status);
    $this->getJson('/api/painel/palestrantes/responsaveis')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 200],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('cria com padrões, normaliza o e-mail e audita', function () {
    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->postJson('/api/painel/palestrantes/2027', [
            'nome'           => 'Ana Lima',
            'email'          => 'ANA@Ex.com',
            'uf'             => 'PI',
            'trilha'         => 'senior',
            'cache_centavos' => 150_000,
        ])
        ->assertCreated()
        ->assertJson(['data' => [
            'email'  => 'ana@ex.com', 'status' => 'prospeccao', 'genero' => 'nao_informado',
            'origem' => 'convite', 'cache_centavos' => 150_000, 'noites' => 0,
        ]]);

    expect(Auditoria::query()->where('acao', 'palestrante.criou')->count())->toBe(1);
});

test('valida UF, trilha, etapa e dinheiro negativo', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/painel/palestrantes/2027', [
            'nome'   => 'Ana', 'email' => 'ana@ex.com', 'uf' => 'XX', 'trilha' => 'x',
            'status' => 'x', 'hospedagem_centavos' => -1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uf', 'trilha', 'status', 'hospedagem_centavos']);
});

test('o erro de tamanho chama o campo pelo nome da tela', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/painel/palestrantes/2027', ['nome' => 'Ana', 'email' => 'ana@ex.com', 'titulo_proposta' => str_repeat('a', 201)])
        ->assertUnprocessable()
        ->assertJsonPath('errors.titulo_proposta.0', 'O campo título da proposta não pode ser superior a 200 caracteres.');
});

test('a mesma pessoa não entra duas vezes na mesma edição, mas entra em outra', function () {
    palestrante();
    $this->actingAs(User::factory()->create());

    $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'Ana', 'email' => 'ANA@ex.com'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->postJson('/api/painel/palestrantes/2026', ['nome' => 'Ana', 'email' => 'ana@ex.com'])->assertCreated();
});

test('mover de etapa manda só o status; sair guarda o motivo e voltar limpa', function () {
    $p = palestrante();
    $this->actingAs(User::factory()->create());

    $this->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'recusou', 'motivo_saida' => 'agenda'])
        ->assertOk()->assertJson(['data' => ['status' => 'recusou', 'motivo_saida' => 'agenda']]);

    $this->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'conversando'])
        ->assertOk()->assertJson(['data' => ['status' => 'conversando', 'motivo_saida' => null]]);

    expect($p->fresh()?->nome)->toBe('Ana Lima');
});

test('edição encerrada é só leitura, menos para o admin', function () {
    $p = palestrante([], 2026);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'palestrou'])->assertForbidden();

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'palestrou'])->assertOk();
});

test('apaga', function () {
    $p = palestrante();

    $this->actingAs(User::factory()->create())->deleteJson("/api/painel/palestrantes/{$p->id}")->assertOk();

    expect(Palestrante::query()->count())->toBe(0);
});

test('a lista de espera traz candidatos e marca quem já está no funil', function () {
    $entra = WaitlistEntry::factory()->palestrante()->create(['nome' => 'Bia']);
    $fora  = WaitlistEntry::factory()->palestrante()->create(['nome' => 'Caio']);
    WaitlistEntry::factory()->patrocinador()->create();

    $this->actingAs(User::factory()->create());
    $this->postJson('/api/painel/palestrantes/2027', [
        'nome' => 'Bia', 'email' => 'bia@ex.com', 'waitlist_entry_id' => $entra->id, 'origem' => 'lista_de_espera',
    ])->assertCreated();

    // Mesma inscrição não entra duas vezes.
    $this->postJson('/api/painel/palestrantes/2027', [
        'nome' => 'Bia', 'email' => 'outra@ex.com', 'waitlist_entry_id' => $entra->id,
    ])->assertUnprocessable();

    $resposta = $this->getJson('/api/painel/palestrantes/2027/lista-de-espera')->assertOk();

    expect($resposta->json('data'))->toHaveCount(2)
        ->and(collect($resposta->json('data'))->firstWhere('id', $entra->id)['etapa'])->toBe('prospeccao')
        ->and(collect($resposta->json('data'))->firstWhere('id', $fora->id)['etapa'])->toBeNull();

    $this->getJson('/api/painel/palestrantes/2026/lista-de-espera')->assertOk()->assertExactJson(['data' => []]);
});

test('LGPD: anonimizar tira a pessoa e deixa etapa e valores', function () {
    $p = palestrante(['whatsapp' => '86999998888', 'cache_centavos' => 100_000, 'status' => 'confirmado', 'uf' => 'PI']);

    $this->actingAs(User::factory()->create());

    $this->getJson('/api/painel/lgpd?email=ana@ex.com')->assertOk()->assertJsonCount(1, 'palestrantes');

    $this->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk()->assertJson(['palestrantes' => 1]);

    $p->refresh();
    expect($p->nome)->toBe(WaitlistEntry::ANONIMO)
        ->and($p->email)->not->toContain('ana@ex.com')
        ->and($p->whatsapp)->toBeNull()
        ->and($p->anonimizado_em)->not->toBeNull()
        ->and($p->cache_centavos)->toBe(100_000)
        ->and($p->status)->toBe('confirmado')
        ->and($p->uf)->toBe('PI');
});

describe('foto', function () {
    beforeEach(function () {
        Storage::fake('s3', ['url' => 'https://arquivos.test']);
    });

    test('vai para a pasta pessoas/ do bucket, e nada fica no disco do servidor', function () {
        Storage::fake('local');
        Storage::fake('public');
        $p = palestrante();

        $resposta = $this->actingAs(User::factory()->perfil('curadoria')->create())
            ->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => imagemFalsa('ana.jpg')], ['Accept' => 'application/json'])
            ->assertOk();

        $caminho = (string) $p->fresh()?->foto_caminho;

        expect($caminho)->toStartWith('pessoas/')
            ->and(Storage::disk('s3')->allFiles())->toBe([$caminho])
            ->and(Storage::disk('local')->allFiles())->toBe([])
            ->and(Storage::disk('public')->allFiles())->toBe([])
            ->and($resposta->json('data.foto_url'))->toBe('https://arquivos.test/'.$caminho)
            ->and($resposta->json('data'))->not->toHaveKey('foto_caminho');
    });

    test('a foto de uma edição passada também vai para a pasta pessoas/', function () {
        $p = palestrante([], 2026);

        $this->actingAs(User::factory()->create())
            ->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => imagemFalsa('a.png')], ['Accept' => 'application/json'])
            ->assertOk();

        expect($p->fresh()?->foto_caminho)->toStartWith('pessoas/');
    });

    test('a foto nova substitui a antiga', function () {
        $p = palestrante();
        $this->actingAs(User::factory()->create());

        foreach (['a.jpg', 'b.webp'] as $nome) {
            $this->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => imagemFalsa($nome)], ['Accept' => 'application/json'])->assertOk();
        }

        expect(Storage::disk('s3')->allFiles())->toHaveCount(1);
    });

    test('só imagem de até 5 MB; PDF e SVG não passam', function (UploadedFile $arquivo) {
        $p = palestrante();

        $this->actingAs(User::factory()->create())
            ->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => $arquivo], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('arquivo');

        expect(Storage::disk('s3')->allFiles())->toBe([]);
    })->with([
        'pdf'    => fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        'svg'    => fn () => UploadedFile::fake()->create('a.svg', 1, 'image/svg+xml'),
        'grande' => fn () => imagemFalsa('a.jpg')->size(6000),
    ]);

    test('comercial não sobe foto, e edição encerrada é só leitura para a curadoria', function () {
        $p       = palestrante();
        $passada = palestrante(['email' => 'b@ex.com'], 2026);
        $envio   = fn (int $id) => $this->post("/api/painel/palestrantes/{$id}/foto", ['arquivo' => imagemFalsa('a.jpg')], ['Accept' => 'application/json']);

        $this->actingAs(User::factory()->perfil('comercial')->create());
        $envio($p->id)->assertForbidden();

        $this->actingAs(User::factory()->perfil('curadoria')->create());
        $envio($passada->id)->assertForbidden();
    });

    test('remover e apagar o palestrante tiram a foto do bucket', function () {
        $p = palestrante();
        $this->actingAs(User::factory()->create());
        $envio = fn () => $this->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => imagemFalsa('a.jpg')], ['Accept' => 'application/json'])->assertOk();

        $envio();
        $this->deleteJson("/api/painel/palestrantes/{$p->id}/foto")->assertOk()->assertJsonPath('data.foto_url', null);
        expect(Storage::disk('s3')->allFiles())->toBe([]);

        $envio();
        $this->deleteJson("/api/painel/palestrantes/{$p->id}")->assertOk();
        expect(Storage::disk('s3')->allFiles())->toBe([]);
    });

    test('LGPD: anonimizar apaga a foto', function () {
        $p = palestrante();
        $this->actingAs(User::factory()->create());
        $this->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => imagemFalsa('a.jpg')], ['Accept' => 'application/json'])->assertOk();

        $this->deleteJson('/api/painel/lgpd', ['email' => 'ana@ex.com'])->assertOk();

        expect(Storage::disk('s3')->allFiles())->toBe([])
            ->and($p->fresh()?->foto_caminho)->toBeNull();
    });
});

describe('responsável', function () {
    test('só admin e curadoria aparecem como opção, em ordem de nome', function () {
        User::factory()->perfil('curadoria')->create(['name' => 'Bia']);
        User::factory()->perfil('comercial')->create(['name' => 'Caio']);
        User::factory()->perfil('financeiro')->create(['name' => 'Dani']);
        $ana = User::factory()->create(['name' => 'Ana']);

        $resposta = $this->actingAs($ana)->getJson('/api/painel/palestrantes/responsaveis')->assertOk();

        expect(collect($resposta->json('data'))->pluck('nome')->all())->toBe(['Ana', 'Bia']);
    });

    test('quem cadastra fica como responsável, a menos que escolha outro ou ninguém', function () {
        $ana = User::factory()->perfil('curadoria')->create();
        $bia = User::factory()->create();
        $this->actingAs($ana);

        $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'A', 'email' => 'a@ex.com'])
            ->assertCreated()->assertJsonPath('data.responsavel_id', $ana->id);

        $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'B', 'email' => 'b@ex.com', 'responsavel_id' => $bia->id])
            ->assertCreated()->assertJsonPath('data.responsavel_id', $bia->id);

        $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'C', 'email' => 'c@ex.com', 'responsavel_id' => null])
            ->assertCreated()->assertJsonPath('data.responsavel_id', null);
    });

    test('troca e limpa o responsável; comercial e usuário inexistente não passam', function () {
        $p   = palestrante();
        $bia = User::factory()->perfil('curadoria')->create();
        $this->actingAs(User::factory()->create());

        $this->patchJson("/api/painel/palestrantes/{$p->id}", ['responsavel_id' => $bia->id])
            ->assertOk()->assertJsonPath('data.responsavel_id', $bia->id);

        $this->patchJson("/api/painel/palestrantes/{$p->id}", ['responsavel_id' => null])
            ->assertOk()->assertJsonPath('data.responsavel_id', null);

        $comercial = User::factory()->perfil('comercial')->create();
        foreach ([$comercial->id, 99999] as $invalido) {
            $this->patchJson("/api/painel/palestrantes/{$p->id}", ['responsavel_id' => $invalido])
                ->assertUnprocessable()->assertJsonValidationErrors('responsavel_id');
        }
    });

    test('apagar o usuário deixa a ficha, sem responsável', function () {
        $bia = User::factory()->perfil('curadoria')->create();
        $p   = palestrante(['responsavel_id' => $bia->id]);

        $bia->delete();

        expect($p->fresh()?->responsavel_id)->toBeNull();
    });
});

test('cadastrar vincula a pessoa e grava o perfil nela', function () {
    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->postJson('/api/painel/palestrantes/2027', [
            'nome' => 'Ana Lima', 'email' => 'ANA@ex.com', 'cidade' => 'Teresina', 'uf' => 'PI',
        ])->assertCreated()
        ->assertJsonPath('data.cidade', 'Teresina');

    $pessoa = Pessoa::sole();

    expect($pessoa->email)->toBe('ana@ex.com')
        ->and($pessoa->cidade)->toBe('Teresina')
        ->and(Palestrante::sole()->pessoa_id)->toBe($pessoa->id);
});

test('o formulário edita a pessoa, não a ficha, e a mudança é auditada', function () {
    $pessoa = Pessoa::factory()->chamada('Ana Lima')->create(['email' => 'ana@ex.com']);
    $p      = palestrante(['pessoa_id' => $pessoa->id, 'cidade' => 'Antiga']);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['cidade' => 'Parnaíba', 'nome' => 'Ana Lima Souza', 'cache_centavos' => 5000])
        ->assertOk()
        ->assertJsonPath('data.cidade', 'Parnaíba')
        ->assertJsonPath('data.nome', 'Ana Lima Souza');

    $pessoa->refresh();
    expect($pessoa->cidade)->toBe('Parnaíba')
        ->and($pessoa->nome_normalizado)->toBe('ana lima souza')
        ->and($p->fresh()?->cidade)->toBe('Antiga')
        ->and($p->fresh()?->cache_centavos)->toBe(5000)
        ->and(Auditoria::query()->where('acao', 'pessoa.alterou')->count())->toBe(1);
});

test('erro de validação do perfil volta por campo', function () {
    $pessoa = Pessoa::factory()->create(['email' => 'ana@ex.com']);
    $p      = palestrante(['pessoa_id' => $pessoa->id]);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['uf' => 'XX', 'linkedin' => 'nao-e-url'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uf', 'linkedin']);
});

test('mudar de etapa registra a etapa para a linha do tempo da pessoa', function () {
    $p = palestrante();

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['status' => 'convidado'])->assertOk();

    expect(Auditoria::query()->where('acao', 'palestrante.etapa')->sole()->alvo)->toBe("#{$p->id} convidado");
});

test('a foto vai para a pessoa e sobrevive à exclusão da ficha', function () {
    Storage::fake('s3');
    $pessoa = Pessoa::factory()->create(['email' => 'ana@ex.com']);
    $p      = palestrante(['pessoa_id' => $pessoa->id]);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->post("/api/painel/palestrantes/{$p->id}/foto", ['arquivo' => imagemFalsa('a.png')], ['Accept' => 'application/json'])
        ->assertOk();

    $caminho = $pessoa->fresh()?->foto_caminho;
    expect($caminho)->not->toBeNull();
    Storage::disk('s3')->assertExists($caminho);

    $this->deleteJson("/api/painel/palestrantes/{$p->id}")->assertOk();

    Storage::disk('s3')->assertExists($caminho);
});

test('quem só vê o próprio tipo e edição encerrada continuam travados no perfil', function () {
    $pessoa = Pessoa::factory()->create(['email' => 'ana@ex.com']);
    $p      = palestrante(['pessoa_id' => $pessoa->id], 2026);

    $this->actingAs(User::factory()->perfil('curadoria')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['cidade' => 'X'])->assertForbidden();
    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->patchJson("/api/painel/palestrantes/{$p->id}", ['cidade' => 'X'])->assertForbidden();

    expect($pessoa->fresh()?->cidade)->toBeNull();
});

test('o e-mail é opcional no cadastro, inclusive para duas fichas na mesma edição', function () {
    $this->actingAs(User::factory()->create());

    $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'Sem Email'])->assertCreated()->assertJsonPath('data.email', null);
    $this->postJson('/api/painel/palestrantes/2027', ['nome' => 'Outro', 'email' => null])->assertCreated();
});
