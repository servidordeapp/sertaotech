<?php

declare(strict_types=1);

use App\Tenancy\TenantAtual;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

class JobQueRegistraOTenant implements ShouldQueue
{
    use Queueable;

    /** @var list<int|null> */
    public static array $viu = [];

    public function handle(): void
    {
        self::$viu[] = app(TenantAtual::class)->obter()?->id;
    }
}

beforeEach(function () {
    JobQueRegistraOTenant::$viu = [];
    config(['queue.default' => 'database']);
});

function rodaUmJob(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertExitCode(0);
}

test('o job enfileirado dentro de um tenant leva o tenant_id e o restaura no handle', function () {
    $tenant = criaTenant();

    comTenant($tenant, fn () => Queue::connection('database')->push(new JobQueRegistraOTenant()));

    $payload = json_decode((string) DB::table('jobs')->value('payload'), true);
    expect($payload['tenant_id'])->toBe($tenant->id);

    rodaUmJob();

    expect(JobQueRegistraOTenant::$viu)->toBe([$tenant->id])
        ->and(app(TenantAtual::class)->obter())->toBeNull();
});

test('o tenant de quem chamou volta depois do job (driver sync roda dentro da requisição)', function () {
    config(['queue.default' => 'sync']);
    [$a, $b] = [criaTenant(), criaTenant()];

    comTenant($a, function () use ($a, $b) {
        comTenant($b, fn () => app(Dispatcher::class)->dispatch(new JobQueRegistraOTenant()));
        expect(app(TenantAtual::class)->obter()?->is($a))->toBeTrue();
    });

    expect(JobQueRegistraOTenant::$viu)->toBe([$b->id]);
});

test('job sem tenant roda como o tenant legado, com aviso, em modo transição', function () {
    $legado = criaTenant(['slug' => 'sertaotech']);
    Log::spy();

    Queue::connection('database')->push(new JobQueRegistraOTenant());
    rodaUmJob();

    expect(JobQueRegistraOTenant::$viu)->toBe([$legado->id]);
    Log::shouldHaveReceived('warning')->once();
});

test('job sem tenant falha fora do modo transição', function () {
    config(['tenancy.modo' => 'normal']);
    criaTenant(['slug' => 'sertaotech']);

    Queue::connection('database')->push(new JobQueRegistraOTenant());
    rodaUmJob();

    expect(JobQueRegistraOTenant::$viu)->toBe([])
        ->and(app(TenantAtual::class)->obter())->toBeNull();
});

test('job sem tenant roda sem tenant, e sem erro, se a tabela tenants ainda não existe', function () {
    criaTenant(['slug' => 'sertaotech']);
    Schema::partialMock()->shouldReceive('hasTable')->with('tenants')->andReturn(false);

    Queue::connection('database')->push(new JobQueRegistraOTenant());
    rodaUmJob();

    expect(JobQueRegistraOTenant::$viu)->toBe([null])
        ->and(app(TenantAtual::class)->obter())->toBeNull();
});
