<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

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

        // Tenant suspenso ou encerrado não envia e-mail (o contexto vale em job e em requisição).
        Event::listen(MessageSending::class, fn (): ?bool => app(TenantAtual::class)->obter()?->estaAtivo() === false ? false : null);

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

        if ($id === null && is_subclass_of($evento->job->resolveName(), JobDaPlataforma::class)) {
            $atual->limpar();

            return;
        }

        if ($id === null) {
            // Escopo desligado (antes de T050): sem dono é o estado normal, nada a restaurar.
            if (! $atual->escopoAtivo()) {
                $atual->limpar();

                return;
            }

            throw new SemTenant('Job sem tenant no payload: '.$evento->job->resolveName());
        }

        $tenant = Tenant::query()->whereKey($id)->first();

        if ($tenant === null) {
            throw new SemTenant("Job do tenant {$id}, que não existe mais.");
        }

        $atual->definir($tenant);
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
