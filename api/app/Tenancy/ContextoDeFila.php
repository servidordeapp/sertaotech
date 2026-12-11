<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/**
 * O job nasce no tenant que o enfileirou e roda nele. O payload leva `tenant_id`;
 * antes do job o contexto é restaurado e depois volta ao que era (no driver
 * `sync` o job roda dentro da requisição, que não pode perder o próprio tenant).
 */
class ContextoDeFila
{
    /** Tenant de antes de cada job em andamento, por objeto do job (falha dispara dois eventos).
     *
     * @var array<int, Tenant|null>
     */
    private static array $anteriores = [];

    public static function registrar(): void
    {
        Queue::createPayloadUsing(fn (): array => [
            'tenant_id' => app(TenantAtual::class)->obter()?->getKey(),
        ]);

        Event::listen(JobProcessing::class, self::restaurar(...));
        Event::listen(JobProcessed::class, self::devolver(...));
        Event::listen(JobFailed::class, self::devolver(...));
        Event::listen(JobExceptionOccurred::class, self::devolver(...));
    }

    private static function restaurar(JobProcessing $evento): void
    {
        $atual                                         = app(TenantAtual::class);
        self::$anteriores[spl_object_id($evento->job)] = $atual->obter();

        $bruto = $evento->job->payload()['tenant_id'] ?? null;
        $id    = is_int($bruto) ? $bruto : null;

        if ($id === null) {
            self::semDono($evento, $atual);

            return;
        }

        $tenant = Tenant::query()->whereKey($id)->first();

        if ($tenant === null) {
            throw new SemTenant("Job do tenant {$id}, que não existe mais.");
        }

        $atual->definir($tenant);
    }

    /** Job enfileirado antes da migração: em transição roda como o tenant legado. */
    private static function semDono(JobProcessing $evento, TenantAtual $atual): void
    {
        if (config()->string('tenancy.modo') !== 'transicao') {
            throw new SemTenant('Job sem tenant no payload: '.$evento->job->resolveName());
        }

        Log::warning('Job sem tenant no payload; rodando como o tenant legado.', ['job' => $evento->job->resolveName()]);

        // Antes da migration "expandir" (deploy do código na frente do banco, ou backup
        // sendo restaurado num esquema antigo) a tabela ainda não existe: sem tenant, sem erro.
        $legado = Schema::hasTable('tenants')
            ? Tenant::query()->where('slug', config()->string('tenancy.tenant_legado'))->first()
            : null;

        if ($legado !== null) {
            $atual->definir($legado);
        } else {
            $atual->limpar();
        }
    }

    private static function devolver(JobProcessed|JobFailed|JobExceptionOccurred $evento): void
    {
        $atual = app(TenantAtual::class);

        $chave = spl_object_id($evento->job);

        if (! array_key_exists($chave, self::$anteriores)) {
            return;
        }

        $anterior = self::$anteriores[$chave];
        unset(self::$anteriores[$chave]);

        if ($anterior === null) {
            $atual->limpar();
        } else {
            $atual->definir($anterior);
        }
    }
}
