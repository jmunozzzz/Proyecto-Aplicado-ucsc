<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Enlace para elegir una contraseña nueva (panel o Portal de RRHH). */
class RestablecerClave extends Mailable
{
    use Queueable;

    public function __construct(
        public string $nombre,
        public string $enlace,
        public int $minutos,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Restablece tu contraseña de NeuroManagement');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.restablecer-clave');
    }
}
