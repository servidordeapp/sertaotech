<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use App\Jobs\AvisaCertificado;
use App\Models\EmailEnviado;
use Closure;

/**
 * Segura o aviso de certificado quando as últimas 24h já gastaram o teto menos
 * a reserva. A conta vem de `emails_enviados`, o que de fato saiu, e não de um
 * contador próprio: a cota que a lista de espera usou hoje entra na conta.
 */
class ReservaListaDeEspera
{
    public const RESERVA = 30;

    public const ESPERA_SEGUNDOS = 600;

    /**
     * @param  AvisaCertificado  $job
     */
    public function handle(object $job, Closure $next): mixed
    {
        $teto = max(1, config()->integer('mail.limite_diario') - self::RESERVA);

        $enviados = EmailEnviado::query()->where('enviado_em', '>=', now()->subDay())->count();

        if ($enviados >= $teto) {
            $job->release(self::ESPERA_SEGUNDOS);

            return null;
        }

        return $next($job);
    }
}
