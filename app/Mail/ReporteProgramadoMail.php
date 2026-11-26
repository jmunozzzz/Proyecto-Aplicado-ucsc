<?php

namespace App\Mail;

use App\Models\ContactoEmpresa;
use App\Models\ReporteProgramado;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Reporte programado para un contacto de la empresa (uno por destinatario). */
class ReporteProgramadoMail extends Mailable
{
    use Queueable;

    public function __construct(
        public ReporteProgramado $reporte,
        public ContactoEmpresa $contacto,
        public array $contenido,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->reporte->nombre . ' · ' . ($this->reporte->empresa?->nombreVisible() ?? 'NeuroManagement'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reporte-programado');
    }
}
