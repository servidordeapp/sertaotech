<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Rollback é a rota de fuga de um deploy ruim: uma migration cujo down() quebra só
 * aparece na hora do aperto. Este teste sobe tudo, faz o caminho de produção da
 * contração (backfill + NOT NULL) e desce tudo até o banco ficar vazio. Roda na
 * pipeline junto com a suíte. Sem RefreshDatabase de propósito: ele mexe no esquema
 * (DDL no MySQL confirma a transação sozinho) e devolve o banco migrado no fim.
 */

const CONTRACAO = 'database/migrations/2026_12_18_100000_contrair_tenant_id.php';

function migra(string $comando, array $opcoes = []): void
{
    $opcoes += str_starts_with($comando, 'migrate') ? ['--force' => true] : [];

    expect(Artisan::call($comando, $opcoes))->toBe(0, $comando.' falhou: '.Artisan::output());
}

/** @return list<string> */
function tabelasDoBanco(): array
{
    return collect(Schema::getTables(DB::getDatabaseName()))->pluck('name')->reject('migrations')->values()->all();
}

test('todas as migrations descem até o banco ficar vazio e voltam a subir', function () {
    try {
        migra('migrate:fresh');

        // Caminho de produção: desfaz só a contração, preenche o dono e contrai com tenants presentes.
        migra('migrate:rollback', ['--path' => CONTRACAO]);
        migra('tenancy:migrar-sertaotech');
        migra('migrate', ['--path' => CONTRACAO]);

        $nulaveis = collect(Schema::getColumns('pessoas'))->firstWhere('name', 'tenant_id');
        expect($nulaveis['nullable'])->toBeFalse();

        // Tudo para baixo, na ordem inversa.
        migra('migrate:reset');
        expect(tabelasDoBanco())->toBe([]);

        // E de novo para cima, para provar que o banco limpo sobe.
        migra('migrate');
        expect(tabelasDoBanco())->not->toBeEmpty();
    } finally {
        // Os outros testes esperam o banco migrado e sem o tenant do backfill.
        Artisan::call('migrate:fresh', ['--force' => true]);
    }
});
