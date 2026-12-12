<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Convite para entrar no painel de um tenant. A marca é o nome do tenant até a US6 (identidade visual). */
class ConviteDeUsuario extends Mailable
{
    use Queueable;

    public function __construct(
        public string $nomeMarca,
        public string $nome,
        public string $url,
        public int $dias,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Você foi convidado para o painel de {$this->nomeMarca}");
    }

    public function content(): Content
    {
        return new Content(html: 'mail.convite-usuario', text: 'mail.convite-usuario-texto');
    }
}
