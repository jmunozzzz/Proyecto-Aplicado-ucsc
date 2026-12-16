<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Correo de prueba enviado desde Configuración para comprobar que el envío funciona. */
class CorreoPrueba extends Mailable
{
    use Queueable;

    public function __construct(
        public string $nombre,
        public string $enviadoEn,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Correo de prueba de NeuroManagement');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.correo-prueba');
    }
}
