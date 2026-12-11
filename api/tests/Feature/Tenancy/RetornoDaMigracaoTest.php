<?php

declare(strict_types=1);

use App\Models\Certificado;
use App\Models\Edicao;
use App\Models\Participante;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['tenancy.escopo_ativo' => false]));

test('com o escopo desligado, o código novo lê e grava sobre dados sem tenant_id', function () {
    $edicao = Edicao::factory()->create(['tenant_id' => null, 'evento_id' => null, 'ano' => 2999]);
    Participante::factory()->create(['edicao_id' => $edicao->id]);
    DB::table('participantes')->update(['tenant_id' => null]);

    expect(Participante::query()->count())->toBe(1)
        ->and(Edicao::query()->where('ano', 2999)->exists())->toBeTrue();

    $this->postJson('/api/lista-de-espera/participante', corpoDeInscricao('a@x.com'))->assertCreated();

    expect(WaitlistEntry::query()->count())->toBe(1);
});

test('durante o backfill, a inscrição nova pelo host do Sertão Tech já nasce com dono', function () {
    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);
    $tenantId = (int) DB::table('tenants')->where('slug', 'sertaotech')->value('id');

    $this->postJson('/api/lista-de-espera/participante', corpoDeInscricao('novo@x.com'), ['Host' => 'api.osertaotech.com.br'])
        ->assertCreated();

    expect(WaitlistEntry::query()->where('email', 'novo@x.com')->value('tenant_id'))->toBe($tenantId);
});

test('host desconhecido em transição cai no tenant legado; em modo normal é 404', function () {
    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);
    $tenantId = (int) DB::table('tenants')->where('slug', 'sertaotech')->value('id');

    $this->postJson('/api/lista-de-espera/participante', corpoDeInscricao('dev@x.com'), ['Host' => 'localhost'])->assertCreated();
    expect(WaitlistEntry::query()->where('email', 'dev@x.com')->value('tenant_id'))->toBe($tenantId);

    config(['tenancy.modo' => 'normal']);
    $this->postJson('/api/lista-de-espera/participante', corpoDeInscricao('x@x.com'), ['Host' => 'desconhecido.com'])->assertNotFound();
});

test('os certificados preparados levam o tenant da edição', function () {
    $this->artisan('tenancy:migrar-sertaotech')->assertExitCode(0);
    $edicao = Edicao::query()->where('ano', 2026)->firstOrFail();
    Participante::factory()->create(['edicao_id' => $edicao->id, 'compareceu' => true]);

    Certificado::prepara($edicao, config()->array('certificados.edicoes.2026'), false);

    expect(DB::table('certificados')->whereNull('tenant_id')->count())->toBe(0)
        ->and(DB::table('certificados')->count())->toBeGreaterThan(0);
});

/** @return array<string, mixed> */
function corpoDeInscricao(string $email): array
{
    return [
        'email' => $email, 'whatsapp' => '86999999999', 'lgpd' => true, 'lgpd_versao' => WaitlistEntry::LGPD_VERSAO,
        'nome'  => 'Fulano', 'cidade' => 'Parnaíba', 'perfil' => 'Estudante',
    ];
}
