<?php

declare(strict_types=1);

use App\Jobs\AvisaCertificado;
use App\Models\AvisoCertificado;
use App\Models\Edicao;
use App\Models\EmailEnviado;
use App\Models\Pessoa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(fn () => [$this->a, $this->b] = [criaProdutor('a'), criaProdutor('b')]);

test('o e-mail enviado no contexto do A é registrado no A', function () {
    comTenant($this->a, fn () => Mail::raw('oi', fn ($m) => $m->to('x@ex.com')->subject('Oi do A')));

    expect(comTenant($this->a, fn () => EmailEnviado::query()->where('assunto', 'Oi do A')->count()))->toBe(1)
        ->and(comTenant($this->b, fn () => EmailEnviado::query()->count()))->toBe(0);
});

test('o aviso de certificado do A não é enxergado por um job rodando no B', function () {
    $avisoId = comTenant($this->a, function () {
        $edicao = Edicao::factory()->create(['ano' => 2101]);

        return AvisoCertificado::query()->create(['edicao_id' => $edicao->id, 'email' => 'ana@ex.com'])->id;
    });

    comTenant($this->b, fn () => (new AvisaCertificado($avisoId))->handle());
    expect(comTenant($this->a, fn () => AvisoCertificado::query()->whereKey($avisoId)->value('enviado_em')))->toBeNull();
});

test('os comandos de tenant exigem --tenant (cenário 1.5)', function (string $comando, array $opcoes) {
    $this->artisan($comando, $opcoes)->expectsOutputToContain('Informe --tenant')->assertFailed();
    $this->artisan($comando, [...$opcoes, '--tenant' => 'nao-existe'])->expectsOutputToContain('não encontrado')->assertFailed();
})->with([
    'painel:usuario'         => ['painel:usuario', ['--email' => 'x@ex.com', '--nome' => 'X', '--perfil' => 'admin']],
    'pessoas:consolidar'     => ['pessoas:consolidar', ['--por' => 'x@ex.com', '--sem-perguntar' => true]],
    'participantes:importar' => ['participantes:importar', ['arquivo' => 'x.xlsx', '--edicao' => '2026', '--por' => 'x@ex.com']],
]);

test('o comando age só no tenant informado', function () {
    $this->artisan('pessoas:consolidar', ['--tenant' => 'a', '--por' => 'x@ex.com', '--sem-perguntar' => true])->assertFailed();

    expect(Pessoa::semTenant(fn () => Pessoa::query()->count()))->toBe(0);
});
