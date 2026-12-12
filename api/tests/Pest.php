<?php

declare(strict_types=1);

use App\Console\Commands\TenancyMigrarSertaoTech;
use App\Models\AvisoCertificado;
use App\Models\Certificado;
use App\Models\Despesa;
use App\Models\Dominio;
use App\Models\Edicao;
use App\Models\EmailEnviado;
use App\Models\Ideia;
use App\Models\IdeiaComentario;
use App\Models\Palestrante;
use App\Models\Participante;
use App\Models\Perfil;
use App\Models\Pessoa;
use App\Models\Receita;
use App\Models\Slot;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Tenancy\TenantAtual;
use Database\Seeders\PerfisPermissoesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

// A suíte de tenancy roda com o escopo ligado e monta os próprios tenants.
pest()->beforeEach(fn () => config(['tenancy.escopo_ativo' => true]))
    ->in('Feature/Tenancy', 'Feature/Isolamento', 'Feature/Plataforma', 'Feature/Painel');

// O resto da suíte roda "como o Sertão Tech": escopo ligado, tenant 1 ativo e o host
// `localhost` (API e Origin do painel) registrado para ele.
pest()->beforeEach(function (): void {
    if (! in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
        return;
    }

    config(['tenancy.escopo_ativo' => true]);
    $tenant = criaTenant(['slug' => 'sertaotech', 'prefixo_certificado' => 'ST']);
    Dominio::query()->create(['tenant_id' => $tenant->id, 'host' => 'localhost', 'tipo' => 'painel', 'principal' => true]);
    // Linhas que as migrations semeiam (edições, perfis...) ganham dono, como o backfill de produção.
    foreach (TenancyMigrarSertaoTech::TABELAS as $tabela) {
        DB::table($tabela)->whereNull('tenant_id')->update(['tenant_id' => $tenant->id]);
    }
    app(TenantAtual::class)->definir($tenant);
})->in('Feature/*.php');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** @param array<string, mixed> $atributos */
function criaTenant(array $atributos = []): Tenant
{
    return Tenant::factory()->create($atributos);
}

/**
 * @template T
 *
 * @param  Closure(): T  $fn
 * @return T
 */
function comTenant(Tenant $tenant, Closure $fn): mixed
{
    return app(TenantAtual::class)->executarComo($tenant, $fn);
}

/** Produtor completo para os testes de isolamento: tenant, hosts (api, painel, site) e perfis. */
function criaProdutor(string $slug): Tenant
{
    $tenant = criaTenant(['slug' => $slug]);

    foreach (['api', 'painel', 'site'] as $tipo) {
        Dominio::query()->create(['tenant_id' => $tenant->id, 'host' => "{$tipo}.{$slug}.test", 'tipo' => $tipo, 'principal' => true]);
    }

    comTenant($tenant, fn () => (new PerfisPermissoesSeeder())->run());

    return $tenant;
}

/** Marca que aparece em todo dado semeado: se vazar para a resposta de outro tenant, o teste pega. */
function marcaDe(Tenant $tenant): string
{
    return 'SEGREDO-'.$tenant->slug;
}

/**
 * Semeia um dado de cada tipo no tenant e devolve os valores de cada parâmetro de rota.
 *
 * @return array<string, int|string>
 */
function semeiaProdutor(Tenant $tenant, int $ano): array
{
    $marca = marcaDe($tenant);

    return comTenant($tenant, function () use ($tenant, $ano, $marca): array {
        $edicao = Edicao::factory()->create(['ano' => $ano]);
        $admin  = User::factory()->create(['name' => $marca, 'email' => "admin@{$tenant->slug}.test"]);
        EmailEnviado::query()->create(['para' => "cert@{$tenant->slug}.test", 'assunto' => $marca, 'enviado_em' => now()]);
        Participante::factory()->create(['edicao_id' => $edicao->id, 'nome' => $marca, 'email' => "cert@{$tenant->slug}.test"]);
        AvisoCertificado::query()->create(['edicao_id' => $edicao->id, 'email' => "cert@{$tenant->slug}.test"]);
        $ideia = Ideia::query()->create(['edicao_id' => $edicao->id, 'titulo' => $marca]);

        return [
            'ano'         => $ano,
            'edicao'      => $ano,
            'receita'     => Receita::query()->create(['edicao_id' => $edicao->id, 'cota' => 'ouro', 'patrocinador' => $marca, 'valor_centavos' => 100])->id,
            'despesa'     => Despesa::query()->create(['edicao_id' => $edicao->id, 'categoria' => 'outros', 'descricao' => $marca, 'orcado_centavos' => 100])->id,
            'palestrante' => Palestrante::query()->create(['edicao_id' => $edicao->id, 'nome' => $marca])->id,
            'slot'        => Slot::query()->create(['edicao_id' => $edicao->id, 'dia' => '2027-10-15', 'inicio' => '09:00', 'fim' => '10:00', 'local' => $marca])->id,
            'ideia'       => $ideia->id,
            'comentario'  => IdeiaComentario::query()->create(['ideia_id' => $ideia->id, 'user_id' => $admin->id, 'corpo' => $marca])->id,
            'pessoa'      => Pessoa::factory()->create(['nome' => $marca, 'email' => "pessoa@{$tenant->slug}.test"])->id,
            'certificado' => Certificado::factory()->emitido()->create(['edicao_id' => $edicao->id, 'nome' => $marca, 'email' => "cert@{$tenant->slug}.test"])->id,
            'perfil'      => Perfil::query()->create(['nome' => $marca])->id,
            'usuario'     => $admin->id,
            'admin'       => $admin->id,
        ];
    });
}

/**
 * Insert cru que dá o tenant ativo às linhas (o escopo esconde linha sem dono).
 *
 * @param  array<int|string, mixed>  $linhas  uma linha ou uma lista de linhas
 */
function insereDoTenant(string $tabela, array $linhas): bool
{
    $dono  = ['tenant_id' => app(TenantAtual::class)->exigir()->id];
    $lista = array_is_list($linhas) ? $linhas : [$linhas];

    return DB::table($tabela)->insert(array_map(fn (array $linha): array => [...$dono, ...$linha], $lista));
}

/** @param array<string, mixed> $linha */
function insereIdDoTenant(string $tabela, array $linha): int
{
    return (int) DB::table($tabela)->insertGetId(['tenant_id' => app(TenantAtual::class)->exigir()->id, ...$linha]);
}

/** Endereço da plataforma (tenant nulo): onde o app e o site embutível chamam, escolhendo o tenant por cabeçalho ou prefixo. */
function criaHostDaPlataforma(): void
{
    Dominio::query()->create(['tenant_id' => null, 'host' => 'plataforma.test', 'tipo' => 'api', 'principal' => true]);
}

/** Conta da plataforma: sem tenant, só entra no host da plataforma. */
function criaSuperadmin(string $email = 'root@plataforma.test'): User
{
    return User::factory()->perfil('')->create(['tenant_id' => null, 'superadmin' => true, 'email' => $email]);
}

/** @return array<string, mixed> */
function corpoDeInscricao(string $email): array
{
    return [
        'email' => $email, 'whatsapp' => '86999999999', 'lgpd' => true, 'lgpd_versao' => WaitlistEntry::LGPD_VERSAO,
        'nome'  => 'Fulano', 'cidade' => 'Parnaíba', 'perfil' => 'Estudante',
    ];
}
