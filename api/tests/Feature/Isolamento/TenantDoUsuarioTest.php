<?php

declare(strict_types=1);

use App\Models\User;
use App\Tenancy\TenantAtual;
use App\Tenancy\TenantDoUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

function passaPeloTenantDoUsuario(mixed $tenantIdDoUsuario, ?App\Models\Tenant $tenant): int
{
    $usuario = new User();
    $usuario->setRawAttributes(['tenant_id' => $tenantIdDoUsuario]);
    $request = Request::create('/');
    $request->setUserResolver(fn () => $usuario);
    $tenant === null ? app(TenantAtual::class)->limpar() : app(TenantAtual::class)->definir($tenant);

    try {
        return (new TenantDoUsuario())->handle($request, fn () => response('ok'))->getStatusCode();
    } catch (HttpException $e) {
        return $e->getStatusCode();
    }
}

test('tenant_id do usuário como texto (driver do MySQL) não derruba o acesso', function () {
    $tenant = criaTenant();

    expect(passaPeloTenantDoUsuario((string) $tenant->id, $tenant))->toBe(200)
        ->and(passaPeloTenantDoUsuario($tenant->id, $tenant))->toBe(200);
});

test('usuário de outro tenant ou sem tenant leva 401', function () {
    [$a, $b] = [criaTenant(), criaTenant()];

    expect(passaPeloTenantDoUsuario((string) $b->id, $a))->toBe(401)
        ->and(passaPeloTenantDoUsuario(null, $a))->toBe(401);
});

test('host da plataforma: usuário sem tenant passa em request sem tenant', function () {
    expect(passaPeloTenantDoUsuario(null, null))->toBe(200);
});
