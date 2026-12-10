<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Perfil;
use App\Models\Permissao;
use App\Models\User;
use Database\Seeders\PerfisPermissoesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(fn () => test()->withHeader('Origin', 'http://localhost:5173'));

function admin(): User
{
    return User::factory()->create();
}

describe('quem alcança', function () {
    test('só o admin mexe em perfis, permissões e usuários', function (string $perfil) {
        $this->actingAs(User::factory()->perfil($perfil)->create());

        $this->getJson('/api/painel/perfis')->assertForbidden();
        $this->postJson('/api/painel/perfis', ['nome' => 'x'])->assertForbidden();
        $this->getJson('/api/painel/permissoes')->assertForbidden();
        $this->getJson('/api/painel/usuarios')->assertForbidden();
    })->with(['comercial', 'curadoria', 'financeiro']);

    test('perfil com todas as permissões ainda não é admin', function () {
        $perfil = Perfil::create(['nome' => 'quase']);
        $perfil->permissoes()->sync(Permissao::pluck('id'));

        $usuario = User::factory()->perfil('')->create();
        $usuario->sincronizaPerfis([$perfil->id]);

        $this->actingAs($usuario)->getJson('/api/painel/perfis')->assertForbidden();
    });
});

describe('perfis', function () {
    test('lista com permissões, usuários e o admin marcado como protegido', function () {
        $this->actingAs(admin())->getJson('/api/painel/perfis')
            ->assertOk()
            ->assertJsonPath('data.0.nome', 'admin')
            ->assertJsonPath('data.0.protegido', true)
            ->assertJsonPath('data.0.usuarios', 1)
            ->assertJsonFragment(['nome' => 'financeiro', 'protegido' => false]);
    });

    test('cria, edita e apaga, e registra na auditoria', function () {
        $this->actingAs($admin = admin());

        $id = $this->postJson('/api/painel/perfis', ['nome' => 'apoio', 'descricao' => 'Apoio', 'permissoes' => ['pessoas.ver']])
            ->assertCreated()->assertJsonPath('permissoes', ['pessoas.ver'])->json('id');

        $this->putJson("/api/painel/perfis/{$id}", ['nome' => 'apoio', 'permissoes' => ['pessoas.ver', 'ideias.ver']])
            ->assertOk()->assertJsonPath('permissoes', ['ideias.ver', 'pessoas.ver']);

        $this->deleteJson("/api/painel/perfis/{$id}")->assertOk();

        expect(Perfil::where('nome', 'apoio')->exists())->toBeFalse()
            ->and(Auditoria::where('user_id', $admin->id)->pluck('acao')->all())->toBe(['perfis.criou', 'perfis.editou', 'perfis.apagou']);
    });

    test('recusa nome repetido, nome fora do padrão e permissão que não existe', function () {
        $this->actingAs(admin());

        $this->postJson('/api/painel/perfis', ['nome' => 'admin'])->assertJsonValidationErrors('nome');
        $this->postJson('/api/painel/perfis', ['nome' => 'Com Espaço'])->assertJsonValidationErrors('nome');
        $this->postJson('/api/painel/perfis', ['nome' => 'novo', 'permissoes' => ['inventada.ver']])->assertJsonValidationErrors('permissoes.0');
    });

    test('o admin não se edita nem se apaga', function () {
        $this->actingAs(admin());
        $id = Perfil::where('nome', 'admin')->value('id');

        $this->putJson("/api/painel/perfis/{$id}", ['nome' => 'admin', 'permissoes' => []])->assertForbidden();
        $this->deleteJson("/api/painel/perfis/{$id}")->assertForbidden();
    });

    test('perfil com usuário não se apaga', function () {
        $this->actingAs(admin());
        User::factory()->perfil('curadoria')->create();

        $this->deleteJson('/api/painel/perfis/'.Perfil::where('nome', 'curadoria')->value('id'))->assertStatus(409);
        expect(Perfil::where('nome', 'curadoria')->exists())->toBeTrue();
    });

    test('a mudança vale na próxima requisição, sem cache', function () {
        $admin   = admin();
        $usuario = User::factory()->perfil('financeiro')->create();

        $this->actingAs($usuario)->getJson('/api/painel/pessoas')->assertForbidden();

        $this->actingAs($admin)->putJson('/api/painel/perfis/'.Perfil::where('nome', 'financeiro')->value('id'), [
            'nome' => 'financeiro', 'permissoes' => ['pessoas.ver'],
        ])->assertOk();

        $this->actingAs(User::find($usuario->id))->getJson('/api/painel/pessoas')->assertOk();
    });
});

describe('usuários', function () {
    test('cria com perfis, edita sem trocar a senha e lista', function () {
        $this->actingAs(admin());
        $perfis = Perfil::whereIn('nome', ['comercial', 'curadoria'])->orderBy('id')->pluck('id')->all();

        $id = $this->postJson('/api/painel/usuarios', ['name' => 'Joana', 'email' => 'joana@ex.com', 'password' => 'senha-bem-comprida', 'perfis' => $perfis])
            ->assertCreated()->assertJsonPath('perfis.0.nome', 'comercial')->json('id');

        $this->putJson("/api/painel/usuarios/{$id}", ['name' => 'Joana S.', 'email' => 'joana@ex.com', 'perfis' => [$perfis[0]]])
            ->assertOk()->assertJsonCount(1, 'perfis');

        expect(password_verify('senha-bem-comprida', User::find($id)->password))->toBeTrue();
        $this->getJson('/api/painel/usuarios')->assertOk()->assertJsonFragment(['email' => 'joana@ex.com']);
    });

    test('exige perfil, senha forte e e-mail único', function () {
        $this->actingAs(admin());

        $this->postJson('/api/painel/usuarios', ['name' => 'J', 'email' => 'j@ex.com', 'password' => 'curta', 'perfis' => []])
            ->assertJsonValidationErrors(['password', 'perfis']);
        $this->postJson('/api/painel/usuarios', ['name' => 'J', 'email' => 'j@ex.com', 'password' => 'senha-bem-comprida', 'perfis' => [999]])
            ->assertJsonValidationErrors('perfis.0');
    });

    test('admin não troca os próprios perfis nem se apaga', function () {
        $admin = admin();
        $this->actingAs($admin);
        $financeiro = Perfil::where('nome', 'financeiro')->value('id');

        $this->putJson("/api/painel/usuarios/{$admin->id}", ['name' => 'X', 'email' => $admin->email, 'perfis' => [$financeiro]])
            ->assertJsonValidationErrors('perfis');
        $this->deleteJson("/api/painel/usuarios/{$admin->id}")->assertForbidden();
        expect($admin->fresh()->ehAdmin())->toBeTrue();
    });

    test('apaga quem não deixou rastro e recusa quem já agiu no painel', function () {
        $admin = admin();
        $this->actingAs($admin);
        $limpo = User::factory()->perfil('financeiro')->create();
        $ativo = User::factory()->perfil('financeiro')->create();
        Auditoria::create(['user_id' => $ativo->id, 'acao' => 'x']);

        $this->deleteJson("/api/painel/usuarios/{$limpo->id}")->assertOk();
        $this->deleteJson("/api/painel/usuarios/{$ativo->id}")->assertStatus(409);
    });
});

describe('permissões do usuário', function () {
    test('vários perfis somam as permissões', function () {
        $usuario = User::factory()->perfil('comercial')->create();
        $usuario->sincronizaPerfis(Perfil::whereIn('nome', ['comercial', 'financeiro'])->pluck('id')->all());

        expect($usuario->temPermissao('feedbacks.ver'))->toBeTrue()
            ->and($usuario->temPermissao('despesas.gerir'))->toBeTrue()
            ->and($usuario->temPermissao('palestrantes.ver'))->toBeFalse()
            ->and($usuario->ehAdmin())->toBeFalse();
    });

    test('admin tem todas, inclusive as que nascerem', function () {
        $admin = admin();

        expect($admin->permissoes())->toEqualCanonicalizing(array_keys(config('permissoes.permissoes')))
            ->and($admin->can('qualquer.coisa'))->toBeTrue();
    });

    test('carrega perfis e permissões em uma consulta só, por mais checagens que haja', function () {
        $usuario = User::factory()->perfil('curadoria')->create();
        $usuario = User::find($usuario->id);

        DB::enableQueryLog();
        foreach (['pessoas.ver', 'ideias.gerir', 'orcamento.ver', 'cronograma.ver'] as $chave) {
            $usuario->can($chave);
        }
        $usuario->tiposVisiveis();
        $usuario->permissoes();

        expect(DB::getQueryLog())->toHaveCount(1);
    });
});

describe('config/permissoes.php', function () {
    test('toda rota `can:modulo.acao` aponta para permissão que existe', function () {
        $existentes = Permissao::pluck('chave')->all();

        $usadas = collect(Route::getRoutes()->getRoutes())
            ->flatMap(fn ($rota) => $rota->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'can:') && str_contains($m, '.'))
            ->map(fn (string $m) => substr($m, 4))
            ->unique();

        expect($usadas)->not->toBeEmpty()
            ->and($usadas->diff($existentes)->values()->all())->toBe([]);
    });

    test('o seeder é idempotente, apaga permissão que saiu do arquivo e não sobrescreve perfil', function () {
        Permissao::create(['chave' => 'velha.ver', 'modulo' => 'velha', 'descricao' => 'x']);
        $perfil = Perfil::where('nome', 'financeiro')->first();
        $perfil->permissoes()->sync([]);

        (new PerfisPermissoesSeeder())->run();

        expect(Permissao::where('chave', 'velha.ver')->exists())->toBeFalse()
            ->and(Permissao::count())->toBe(count(config('permissoes.permissoes')))
            ->and(Perfil::count())->toBe(count(config('permissoes.perfis')))
            ->and($perfil->permissoes()->count())->toBe(0);
    });
});
