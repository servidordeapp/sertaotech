<?php

declare(strict_types=1);

use App\Models\Certificado;
use App\Models\Edicao;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a busca por código acha o certificado do tenant dele, em qualquer endereço', function () {
    criaHostDaPlataforma();
    [$a, $b] = [criaProdutor('a'), criaProdutor('b')];
    $codigo  = comTenant($a, function () {
        $edicao = Edicao::factory()->create(['ano' => 2026]);

        return Certificado::factory()->emitido()->create(['edicao_id' => $edicao->id, 'nome' => marcaDe(app(App\Tenancy\TenantAtual::class)->exigir())])->codigo;
    });

    foreach (['http://plataforma.test', 'http://api.b.test', 'http://api.a.test'] as $base) {
        $this->getJson("{$base}/api/certificados/{$codigo}")->assertOk()->assertJsonPath('data.nome', 'SEGREDO-a');
    }

    $this->getJson('http://api.b.test/api/certificados/ZZZZ-NAO-EXISTE')->assertNotFound();
});

test('semTenant não é usado em nenhuma outra rota pública', function () {
    $usos = [];

    foreach (glob(app_path('Http/Controllers/*.php')) ?: [] as $arquivo) {
        if (str_contains((string) file_get_contents($arquivo), 'semTenant') && ! str_ends_with($arquivo, 'CertificadoPublicoController.php')) {
            $usos[] = basename($arquivo);
        }
    }

    expect($usos)->toBe([]);
});
