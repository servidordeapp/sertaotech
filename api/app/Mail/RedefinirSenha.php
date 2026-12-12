<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\RedefinicaoSenha;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Link para escolher uma senha nova. A marca é o nome do tenant até a US6. */
class RedefinirSenha extends Mailable
{
    use Queueable;

    public int $minutos = RedefinicaoSenha::VALIDADE_EM_MINUTOS;

    public function __construct(public string $nomeMarca, public string $url)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Redefinir a senha do painel de {$this->nomeMarca}");
    }

    public function content(): Content
    {
        return new Content(html: 'mail.redefinir-senha', text: 'mail.redefinir-senha-texto');
    }
}
