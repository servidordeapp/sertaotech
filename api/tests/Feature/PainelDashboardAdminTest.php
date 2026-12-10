<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->withHeader('Origin', 'http://localhost:5173');
});

test('só o admin vê o dashboard do admin', function (string $papel, int $status) {
    $this->actingAs(User::factory()->perfil($papel)->create());

    $this->getJson('/api/painel/dashboard/admin/2027')->assertStatus($status);
})->with([
    'admin'      => ['admin', 200],
    'curadoria'  => ['curadoria', 403],
    'comercial'  => ['comercial', 403],
    'financeiro' => ['financeiro', 403],
]);

test('junta as pendências de cada área, com os mesmos números dos outros dashboards', function () {
    $ed = Edicao::query()->where('ano', 2027)->firstOrFail();
    $ed->palestrantes()->create(['nome' => 'Bia', 'email' => 'b@x.com', 'status' => 'conversando', 'proximo_contato' => '2020-01-01']);
    $ed->palestrantes()->create(['nome' => 'Ana', 'email' => 'a@x.com', 'status' => 'confirmado']);
    $ed->receitas()->create(['patrocinador' => 'Fria', 'cota' => 'Ouro', 'valor_centavos' => 100, 'status' => 'proposta']);
    $ed->receitas()->toBase()->update(['updated_at' => now()->subDays(30)]);
    $ed->receitas()->create(['patrocinador' => 'Atrasada', 'cota' => 'Ouro', 'valor_centavos' => 500, 'status' => 'assinado', 'pagamento_previsto' => '2020-01-01']);
    $ed->update(['meta_palestrantes' => 18]);

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->getJson('/api/painel/dashboard/admin/2027')
        ->assertOk()
        ->assertJsonPath('areas.curadoria.contatos_atrasados', 1)
        ->assertJsonPath('areas.comercial.negociacoes_paradas', 1)
        ->assertJsonPath('areas.financeiro.receitas_atrasadas', 1)
        ->assertJsonPath('metas.palestrantes', 18)
        ->assertJsonPath('metas.no_palco', 1)
        ->assertJsonPath('metas.contratado', 500);
});

test('acesso, inscrições e auditoria só do admin', function () {
    WaitlistEntry::query()->create(['tipo' => 'participante', 'nome' => 'X', 'email' => 'x@x.com', 'whatsapp' => '1', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => []]);
    User::factory()->perfil('')->create();

    $this->actingAs(User::factory()->perfil('admin')->create())
        ->getJson('/api/painel/dashboard/admin/2027')
        ->assertJsonPath('inscricoes.total', 1)
        ->assertJsonPath('inscricoes.por_tipo.participante', 1)
        ->assertJsonPath('inscricoes.ultimos_7_dias', 1)
        ->assertJsonPath('acesso.usuarios', 2)
        ->assertJsonPath('acesso.sem_perfil', 1)
        ->assertJsonStructure(['emails' => ['hoje', 'limite_diario'], 'auditoria']);
});

test('meta de inscritos conta participantes e só o admin define', function () {
    WaitlistEntry::query()->create(['tipo' => 'participante', 'nome' => 'X', 'email' => 'x@x.com', 'whatsapp' => '1', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => []]);
    WaitlistEntry::query()->create(['tipo' => 'palestrante', 'nome' => 'Y', 'email' => 'y@x.com', 'whatsapp' => '2', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => now(), 'dados' => []]);

    $this->actingAs(User::factory()->perfil('comercial')->create())
        ->putJson('/api/painel/edicoes/2027/metas', ['meta_inscritos' => 500])
        ->assertForbidden();

    $this->actingAs(User::factory()->perfil('admin')->create());
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_inscritos' => 500])->assertOk()->assertJsonPath('meta_inscritos', 500);
    $this->putJson('/api/painel/edicoes/2027/metas', ['meta_inscritos' => 0])->assertUnprocessable();
    $this->getJson('/api/painel/dashboard/admin/2027')
        ->assertJsonPath('metas.inscritos', 500)
        ->assertJsonPath('metas.participantes', 1);
});
