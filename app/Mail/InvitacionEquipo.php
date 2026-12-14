<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invitación a crear la contraseña del panel de administración (equipo interno). */
class InvitacionEquipo extends Mailable
{
    use Queueable;

    public function __construct(
        public string $nombre,
        public string $rol,
        public string $enlace,
        public int $horas,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Tu acceso al panel de NeuroManagement');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.invitacion-equipo');
    }
}
