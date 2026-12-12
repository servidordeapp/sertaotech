<?php

declare(strict_types=1);

use App\Mail\ConviteDeUsuario;
use App\Models\Auditoria;
use App\Models\Dominio;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['tenancy.dominio_base' => 'exemplo.test']);
    criaHostDaPlataforma();
    Mail::fake();
    $this->super = criaSuperadmin();
    $this->corpo = [
        'nome'      => 'Nordeste Conf', 'slug' => 'nordeste', 'tipo_pessoa' => 'pj', 'razao_social' => 'Nordeste Eventos LTDA',
        'documento' => '11.222.333/0001-81', 'admin_nome' => 'Marta', 'admin_email' => 'marta@nordeste.test',
    ];
    $this->naPlataforma = fn () => $this->actingAs($this->super);
});

test('superadmin cria o tenant, registra o endereço e convida o administrador', function () {
    ($this->naPlataforma)()->postJson('http://plataforma.test/api/plataforma/tenants', $this->corpo)
        ->assertCreated()->assertJsonPath('slug', 'nordeste')->assertJsonPath('situacao', 'ativo');

    $tenant = Tenant::query()->where('slug', 'nordeste')->firstOrFail();

    expect($tenant->documento)->toBe('11222333000181')
        ->and(Dominio::query()->where('host', 'nordeste.exemplo.test')->value('tenant_id'))->toBe($tenant->id);
    Mail::assertQueued(ConviteDeUsuario::class, fn (ConviteDeUsuario $m): bool => $m->hasTo('marta@nordeste.test'));
});

test('valida slug, documento e tipo de pessoa', function (array $troca, string $campo) {
    criaTenant(['slug' => 'ocupado']);

    ($this->naPlataforma)()->postJson('http://plataforma.test/api/plataforma/tenants', [...$this->corpo, ...$troca])
        ->assertUnprocessable()->assertJsonValidationErrors($campo);
})->with([
    'slug repetido'            => [['slug' => 'ocupado'], 'slug'],
    'slug com maiúscula'       => [['slug' => 'Nordeste'], 'slug'],
    'slug com espaço'          => [['slug' => 'nor deste'], 'slug'],
    'slug reservado'           => [['slug' => 'api'], 'slug'],
    'CNPJ com dígito errado'   => [['documento' => '11.222.333/0001-82'], 'documento'],
    'CNPJ para pessoa física'  => [['tipo_pessoa' => 'pf'], 'documento'],
    'CPF para pessoa jurídica' => [['documento' => '529.982.247-25'], 'documento'],
    'e-mail inválido'          => [['admin_email' => 'marta'], 'admin_email'],
]);

test('pessoa física com CPF válido é aceita', function () {
    ($this->naPlataforma)()->postJson('http://plataforma.test/api/plataforma/tenants', [...$this->corpo, 'tipo_pessoa' => 'pf', 'documento' => '529.982.247-25'])
        ->assertCreated();
});

test('lista os tenants com situação e contagens', function () {
    $a = criaProdutor('a');
    comTenant($a, fn () => User::factory()->create());

    $linha = collect(($this->naPlataforma)()->getJson('http://plataforma.test/api/plataforma/tenants')->assertOk()->json('data'))->firstWhere('slug', 'a');

    expect($linha)->toMatchArray(['situacao' => 'ativo', 'usuarios' => 1, 'edicoes' => 0]);
});

test('edita, suspende e encerra; encerrado não volta e o slug não muda', function () {
    $a   = criaProdutor('a');
    $url = "http://plataforma.test/api/plataforma/tenants/{$a->id}";

    ($this->naPlataforma)()->patchJson($url, ['nome' => 'Novo nome', 'slug' => 'outro'])->assertOk()->assertJsonPath('slug', 'a')->assertJsonPath('nome', 'Novo nome');
    ($this->naPlataforma)()->patchJson($url, ['situacao' => 'suspenso'])->assertOk();
    expect($a->fresh()->situacao)->toBe('suspenso');
    ($this->naPlataforma)()->patchJson($url, ['situacao' => 'ativo'])->assertOk();
    ($this->naPlataforma)()->patchJson($url, ['situacao' => 'encerrado'])->assertOk();
    expect($a->fresh()->encerrado_em)->not->toBeNull();
    ($this->naPlataforma)()->patchJson($url, ['situacao' => 'ativo'])->assertUnprocessable();
    ($this->naPlataforma)()->patchJson($url, ['situacao' => 'qualquer'])->assertUnprocessable();
});

test('só superadmin: anônimo 401 e administrador de tenant 403', function () {
    $a     = criaProdutor('a');
    $admin = comTenant($a, fn () => User::factory()->create());

    $this->getJson('http://plataforma.test/api/plataforma/tenants')->assertUnauthorized();
    $this->actingAs($admin)->withHeader('Origin', 'http://painel.a.test')->getJson('http://api.a.test/api/plataforma/tenants')->assertForbidden();
    $this->actingAs($admin)->withHeader('Origin', 'http://painel.a.test')->postJson('http://api.a.test/api/plataforma/tenants', $this->corpo)->assertForbidden();
    expect(Tenant::query()->where('slug', 'nordeste')->exists())->toBeFalse();
});

test('a ação da plataforma fica na auditoria com via_plataforma', function () {
    ($this->naPlataforma)()->postJson('http://plataforma.test/api/plataforma/tenants', $this->corpo)->assertCreated();

    $linha = Auditoria::query()->where('acao', 'tenants.criou')->firstOrFail();

    expect($linha->alvo)->toBe('nordeste')->and($linha->via_plataforma)->toBeTrue()->and($linha->user_id)->toBe($this->super->id);
});

test('superadmin dentro de um tenant só com X-Tenant explícito, e fica auditado', function () {
    $a = criaProdutor('a');

    ($this->naPlataforma)()->getJson('http://plataforma.test/api/painel/me')->assertStatus(200)->assertJsonPath('tenant', null)->assertJsonPath('superadmin', true);
    ($this->naPlataforma)()->getJson('http://plataforma.test/api/painel/edicoes')->assertStatus(400);

    // O mesmo objeto serve às requisições do teste; em produção cada uma carrega o usuário de novo.
    $this->super->refresh();
    ($this->naPlataforma)()->withHeader('X-Tenant', 'a')->putJson('http://plataforma.test/api/painel/perfil', ['nome' => 'Root em A'])
        ->assertOk()->assertJsonPath('tenant.slug', 'a')->assertJsonPath('admin', true);

    $linha = comTenant($a, fn () => Auditoria::query()->where('acao', 'perfil.alterou')->firstOrFail());
    expect($linha->via_plataforma)->toBeTrue();
});

test('conta de tenant não usa o host da plataforma com X-Tenant', function () {
    $a     = criaProdutor('a');
    $admin = comTenant($a, fn () => User::factory()->create());

    $this->actingAs($admin)->withHeader('X-Tenant', 'a')->getJson('http://plataforma.test/api/painel/me')->assertUnauthorized();
});

test('painel:usuario --superadmin cria a conta da plataforma, sem tenant', function () {
    $this->artisan('painel:usuario', ['--superadmin' => true, '--email' => 'dono@plataforma.test', '--nome' => 'Dono'])
        ->expectsQuestion('Senha', 'senha-bem-comprida')->assertSuccessful();

    $conta = User::query()->where('email', 'dono@plataforma.test')->firstOrFail();
    expect($conta->superadmin)->toBeTrue()->and($conta->tenant_id)->toBeNull();
});
