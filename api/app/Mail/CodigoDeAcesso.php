<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\CodigoDeAcesso as Codigo;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * O código de 6 dígitos do app do participante. Não é ShouldQueue: quem
 * enfileira é o EnviaCodigoDeAcesso.
 */
class CodigoDeAcesso extends Mailable
{
    public function __construct(public string $codigo)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Seu código de acesso: '.$this->codigo);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.codigo-de-acesso',
            text: 'mail.codigo-de-acesso-texto',
            with: ['codigo' => $this->codigo, 'minutos' => Codigo::VALIDADE_EM_MINUTOS],
        );
    }
}
