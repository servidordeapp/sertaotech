<?php

declare(strict_types=1);

use App\Tenancy\PertenceAoTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** Tabela com `tenant_id` que não usa o escopo, e por quê. */
const SEM_ESCOPO = [
    'dominios' => 'é por ela que o tenant é descoberto (tenant_id nulo = plataforma)',
];

/**
 * Arquivos que ainda usam `DB::table()` numa tabela de tenant. Saem da lista na
 * T040, quando viram modelos escopados. Lista só encolhe.
 */
const PENDENTES_DA_T040 = [
    'Http/Controllers/Painel/CertificadosController.php',
    'Http/Controllers/Painel/DashboardAdminController.php',
    'Http/Controllers/Painel/EmailsController.php',
    'Http/Controllers/Painel/LgpdController.php',
    'Http/Controllers/Painel/MetricasController.php',
    'Http/Controllers/Painel/ParticipantesController.php',
    'Http/Controllers/Painel/PessoasController.php',
    'Jobs/AvisaCertificado.php',
    'Jobs/Middleware/ReservaListaDeEspera.php',
    'Listeners/RegistraEmailEnviado.php',
];

/** Rotinas da plataforma: enxergam todos os tenants de propósito. */
const EXCECOES = [
    'Jobs/BackupBanco.php',
    'Jobs/RestauraBackup.php',
];

/** @return array<string, class-string<Model>> tabela => modelo */
function modelosPorTabela(): array
{
    $mapa = [];

    foreach (glob(app_path('Models/*.php')) ?: [] as $arquivo) {
        $classe = 'App\\Models\\'.basename($arquivo, '.php');

        if (is_subclass_of($classe, Model::class)) {
            $mapa[(new $classe())->getTable()] = $classe;
        }
    }

    return $mapa;
}

/** @return list<string> */
function tabelasComTenantId(): array
{
    return collect(Schema::getTables(DB::getDatabaseName()))
        ->pluck('name')
        ->filter(fn (string $tabela): bool => Schema::hasColumn($tabela, 'tenant_id'))
        ->values()
        ->all();
}

test('toda tabela com tenant_id tem modelo com PertenceAoTenant', function () {
    $modelos   = modelosPorTabela();
    $semModelo = [];

    foreach (tabelasComTenantId() as $tabela) {
        if (isset(SEM_ESCOPO[$tabela])) {
            continue;
        }

        if (! isset($modelos[$tabela]) || ! in_array(PertenceAoTenant::class, class_uses_recursive($modelos[$tabela]), true)) {
            $semModelo[] = $tabela;
        }
    }

    expect($semModelo)->toBe([]);
});

test('nenhum DB::table de tabela com tenant_id fora das exceções', function () {
    $tabelas = array_diff(tabelasComTenantId(), array_keys(SEM_ESCOPO));
    $achados = [];

    $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));

    foreach ($arquivos as $arquivo) {
        $caminho = str_replace(app_path().'/', '', (string) $arquivo);

        if ($arquivo->getExtension() !== 'php' || in_array($caminho, EXCECOES, true)
            || str_starts_with($caminho, 'Console/Commands/Tenancy')
            || in_array($caminho, PENDENTES_DA_T040, true)) {
            continue;
        }

        preg_match_all("/DB::table\(\s*'([a-z_]+)(?:\s+as\s+\w+)?'/", (string) file_get_contents((string) $arquivo), $m);

        foreach (array_intersect($m[1], $tabelas) as $tabela) {
            $achados[] = "{$caminho}: {$tabela}";
        }
    }

    expect($achados)->toBe([]);
});

test('a lista de pendências da T040 não guarda arquivo que já foi limpo', function () {
    $tabelas = tabelasComTenantId();

    foreach (PENDENTES_DA_T040 as $caminho) {
        preg_match_all("/DB::table\(\s*'([a-z_]+)(?:\s+as\s+\w+)?'/", (string) file_get_contents(app_path($caminho)), $m);

        expect(array_intersect($m[1], $tabelas))->not->toBeEmpty("{$caminho} já não usa DB::table de tenant: tire da lista");
    }
});

test('todo insert por DB::table numa tabela de tenant grava o tenant_id', function () {
    $tabelas = array_diff(tabelasComTenantId(), array_keys(SEM_ESCOPO));
    $achados = [];

    $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));

    foreach ($arquivos as $arquivo) {
        $caminho = str_replace(app_path().'/', '', (string) $arquivo);

        if ($arquivo->getExtension() !== 'php' || in_array($caminho, EXCECOES, true)
            || str_starts_with($caminho, 'Console/Commands/Tenancy')) {
            continue;
        }

        // Do `insert` até o `]);` que fecha a lista de colunas.
        preg_match_all("/DB::table\(\s*'([a-z_]+)'\s*\)\s*->insert\w*\((.*?)\]\);/s", (string) file_get_contents((string) $arquivo), $m, PREG_SET_ORDER);

        foreach ($m as [, $tabela, $corpo]) {
            if (in_array($tabela, $tabelas, true) && ! str_contains($corpo, "'tenant_id'")) {
                $achados[] = "{$caminho}: {$tabela}";
            }
        }
    }

    expect($achados)->toBe([]);
});
