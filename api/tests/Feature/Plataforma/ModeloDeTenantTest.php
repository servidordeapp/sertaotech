<?php

declare(strict_types=1);

use App\Models\Edicao;
use App\Models\Perfil;
use App\Models\Pessoa;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

test('tenant novo recebe os perfis padrão, eh_admin só no admin, e nenhum dado de outro tenant', function () {
    config(['tenancy.dominio_base' => 'exemplo.test']);
    criaHostDaPlataforma();
    Mail::fake();
    semeiaProdutor(criaProdutor('a'), 2101);

    $this->actingAs(criaSuperadmin())->postJson('http://plataforma.test/api/plataforma/tenants', [
        'nome' => 'Novo', 'slug' => 'novo', 'tipo_pessoa' => 'pj', 'admin_nome' => 'Marta', 'admin_email' => 'marta@novo.test',
    ])->assertCreated();

    comTenant(Tenant::query()->where('slug', 'novo')->firstOrFail(), function () {
        $perfis = Perfil::query()->orderBy('id')->get();

        expect($perfis->pluck('nome')->all())->toBe(['admin', 'comercial', 'curadoria', 'financeiro'])
            ->and($perfis->where('eh_admin', true)->pluck('nome')->all())->toBe(['admin'])
            ->and($perfis->firstWhere('nome', 'financeiro')?->permissoes()->pluck('chave')->sort()->values()->all())
            ->toBe(['despesas.gerir', 'despesas.ver', 'orcamento.ver', 'receitas.gerir', 'receitas.ver'])
            ->and(Edicao::query()->count())->toBe(0)
            ->and(Pessoa::query()->count())->toBe(0)
            ->and(User::query()->count())->toBe(0);
    });
});
