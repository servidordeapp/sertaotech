<?php

declare(strict_types=1);

use App\Models\Receita;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as Rota;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/** Rotas do painel que cuidam do próprio usuário ou da sessão, não de dado do tenant. */
const ROTAS_DO_USUARIO = ['api/painel/login', 'api/painel/logout', 'api/painel/me', 'api/painel/perfil', 'api/painel/perfil/senha', 'api/painel/perfil/foto'];

/** @return list<Rota> */
function rotasDoPainel(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        fn (Rota $rota): bool => str_starts_with($rota->uri(), 'api/painel/') && ! in_array($rota->uri(), ROTAS_DO_USUARIO, true),
    ));
}

test('o usuário do tenant B, com ids do tenant A, não lê nem escreve nada do A (CS-001)', function () {
    [$a, $b] = [criaProdutor('a'), criaProdutor('b')];
    $idsDoA  = semeiaProdutor($a, 2101);
    semeiaProdutor($b, 2102);
    $admin = comTenant($b, fn () => App\Models\User::query()->where('email', 'admin@b.test')->firstOrFail());

    expect(Receita::semTenant(fn () => Receita::query()->count()))->toBe(2);

    $rotas    = rotasDoPainel();
    $vazou    = [];
    $chamadas = 0;

    foreach ($rotas as $rota) {
        $parametros = $rota->parameterNames();
        $metodos    = array_values(array_diff($rota->methods(), ['HEAD']));

        foreach ($metodos as $metodo) {
            // Sem parâmetro só a leitura é segura de chamar sem corpo; com parâmetro, qualquer verbo cai no 404 do binding.
            if ($parametros === [] && $metodo !== 'GET') {
                continue;
            }

            $uri = preg_replace_callback('/\{(\w+)(?::\w+)?\}/', fn (array $m): string => (string) ($idsDoA[$m[1]] ?? 0), $rota->uri());

            $resposta = $this->withHeader('Origin', 'http://painel.b.test')
                ->actingAs($admin)
                ->json($metodo, 'http://api.b.test/'.$uri);
            $chamadas++;

            $corpo = $resposta->getContent() ?: '';

            if ($parametros !== [] && $resposta->status() < 400) {
                $vazou[] = "{$metodo} {$uri} respondeu {$resposta->status()}";
            }

            if (str_contains($corpo, marcaDe($a))) {
                $vazou[] = "{$metodo} {$uri} devolveu dado do A";
            }
        }
    }

    expect($chamadas)->toBeGreaterThan(60)
        ->and($vazou)->toBe([]);
});

test('o dado do A continua intacto depois das escritas do B', function () {
    [$a, $b] = [criaProdutor('a'), criaProdutor('b')];
    $idsDoA  = semeiaProdutor($a, 2101);
    semeiaProdutor($b, 2102);
    $admin = comTenant($b, fn () => App\Models\User::query()->where('email', 'admin@b.test')->firstOrFail());

    $this->withHeader('Origin', 'http://painel.b.test')->actingAs($admin)
        ->deleteJson("http://api.b.test/api/painel/orcamento/receitas/{$idsDoA['receita']}")->assertNotFound();
    $this->withHeader('Origin', 'http://painel.b.test')->actingAs($admin)
        ->deleteJson("http://api.b.test/api/painel/usuarios/{$idsDoA['usuario']}")->assertNotFound();

    expect(comTenant($a, fn () => Receita::query()->count()))->toBe(1);
});
