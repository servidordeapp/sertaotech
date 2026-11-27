<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\CodigoDeAcesso as CodigoMail;
use App\Models\Certificado;
use App\Models\CodigoDeAcesso;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Mail;

/**
 * Gera e envia o código, só se o e-mail tem certificado emitido e não
 * anonimizado. Roda na fila de propósito: a resposta do pedido não pode
 * demorar mais para e-mail conhecido do que para desconhecido.
 */
class EnviaCodigoDeAcesso implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $email)
    {
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new RateLimited('smtp')];
    }

    public function handle(): void
    {
        $conhecido = Certificado::query()
            ->where('email', $this->email)
            ->whereNotNull('emitido_em')
            ->whereNull('anonimizado_em')
            ->exists();

        if (! $conhecido) {
            return;
        }

        Mail::to($this->email)->send(new CodigoMail(CodigoDeAcesso::emite($this->email)));
    }
}
