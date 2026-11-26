<?php

namespace App\Mail;

use App\Models\ContactoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invitación a crear la contraseña del Portal de RRHH. */
class InvitacionPortal extends Mailable
{
    use Queueable;

    public function __construct(
        public ContactoEmpresa $contacto,
        public string $enlace,
        public int $horas,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Tu acceso al Portal de RRHH de NeuroManagement');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.invitacion-portal');
    }
}
