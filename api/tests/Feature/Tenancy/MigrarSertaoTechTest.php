<?php

declare(strict_types=1);

use App\Console\Commands\TenancyMigrarSertaoTech;
use App\Models\Perfil;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Dados "de antes": linhas sem dono em várias tabelas, como a produção. */
function semeiaDadosLegados(): void
{
    config(['tenancy.escopo_ativo' => false]);

    $agora = now();
    DB::table('users')->insert([
        ['name' => 'A', 'email' => 'a@x.com', 'password' => 'x', 'created_at' => $agora, 'updated_at' => $agora],
        ['name' => 'B', 'email' => 'b@x.com', 'password' => 'x', 'created_at' => $agora, 'updated_at' => $agora],
    ]);
    DB::table('waitlist_entries')->insert([
        'tipo'  => 'participante', 'email' => 'p@x.com', 'nome' => 'P', 'whatsapp' => '86999999999',
        'dados' => '{}', 'lgpd_versao' => 'v1', 'lgpd_aceito_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
}

test('cria o tenant 1, o evento, 3 edições e 4 domínios, e dá dono a tudo', function () {
    semeiaDadosLegados();

    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);

    $tenant = Tenant::query()->where('slug', 'sertaotech')->sole();
    expect($tenant->prefixo_certificado)->toBe('ST')
        ->and(DB::table('eventos')->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(DB::table('edicoes')->whereIn('ano', [2025, 2026, 2027])->where('slug', DB::raw('ano'))->count())->toBe(3)
        ->and(DB::table('dominios')->where('tenant_id', $tenant->id)->count())->toBe(4)
        ->and(DB::table('users')->where('tenant_id', $tenant->id)->count())->toBe(2)
        ->and(DB::table('waitlist_entries')->where('tenant_id', $tenant->id)->count())->toBe(1);

    foreach (TenancyMigrarSertaoTech::TABELAS as $tabela) {
        expect(DB::table($tabela)->whereNull('tenant_id')->count())->toBe(0, $tabela);
    }

    expect(DB::table('perfis')->where('nome', 'admin')->value('eh_admin'))->toBe(1)
        ->and(DB::table('perfis')->where('nome', 'comercial')->value('eh_admin'))->toBe(0);
});

test('é idempotente: rodar duas vezes não duplica nada', function () {
    semeiaDadosLegados();

    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);
    $depois = collect(['tenants', 'eventos', 'edicoes', 'dominios', 'perfis', 'users'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);

    expect(collect(['tenants', 'eventos', 'edicoes', 'dominios', 'perfis', 'users'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]))
        ->toEqual($depois);
});

test('--dry-run não grava nada', function () {
    semeiaDadosLegados();

    $this->artisan('tenancy:migrar-sertaotech --dry-run')->assertExitCode(0);

    expect(Tenant::query()->count())->toBe(0)
        ->and(DB::table('users')->whereNotNull('tenant_id')->count())->toBe(0)
        ->and(DB::table('dominios')->count())->toBe(0);
});

test('lote pequeno preenche tudo do mesmo jeito', function () {
    semeiaDadosLegados();

    $this->artisan('tenancy:migrar-sertaotech --lote=1')->assertExitCode(0);

    expect(DB::table('users')->whereNull('tenant_id')->count())->toBe(0)
        ->and(Perfil::semTenant(fn () => Perfil::query()->whereNull('tenant_id')->count()))->toBe(0);
});
