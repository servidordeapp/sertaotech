<?php

declare(strict_types=1);

use App\Mail\ConviteDeUsuario;
use App\Models\Convite;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

test('o convite do administrador sai na fila com a marca do tenant, link único e validade', function () {
    config(['tenancy.dominio_base' => 'exemplo.test']);
    criaHostDaPlataforma();
    Mail::fake();

    $this->actingAs(criaSuperadmin())->postJson('http://plataforma.test/api/plataforma/tenants', [
        'nome' => 'Nordeste Conf', 'slug' => 'nordeste', 'tipo_pessoa' => 'pj', 'admin_nome' => 'Marta', 'admin_email' => 'marta@nordeste.test',
    ])->assertCreated();

    $enviado = null;
    Mail::assertQueued(ConviteDeUsuario::class, function (ConviteDeUsuario $mail) use (&$enviado): bool {
        $enviado = $mail;

        return $mail->hasTo('marta@nordeste.test');
    });

    $html = $enviado->render();
    expect($html)->toContain('Nordeste Conf')->toContain('://nordeste.exemplo.test/convite/');
    preg_match('#/convite/([A-Za-z0-9]+)#', $html, $achado);

    $tenant  = Tenant::query()->where('slug', 'nordeste')->firstOrFail();
    $convite = comTenant($tenant, fn () => Convite::query()->firstOrFail());

    expect($convite->token_hash)->toBe(hash('sha256', $achado[1]))
        ->and($convite->email)->toBe('marta@nordeste.test')
        ->and($convite->aceito_em)->toBeNull()
        ->and($convite->expira_em->isBetween(now()->addDays(6), now()->addDays(8)))->toBeTrue();
});
