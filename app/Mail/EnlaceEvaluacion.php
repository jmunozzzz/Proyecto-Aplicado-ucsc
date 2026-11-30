<?php

namespace App\Mail;

use App\Models\CuestionarioIntento;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Enlace personal para responder el cuestionario de un módulo. */
class EnlaceEvaluacion extends Mailable
{
    use Queueable;

    public function __construct(
        public CuestionarioIntento $intento,
        public string $enlace,
        public int $dias,
        public bool $recordatorio = false,
    ) {}

    public function envelope(): Envelope
    {
        $modulo = '«' . $this->intento->cuestionario->modulo->titulo . '»';

        return new Envelope(subject: $this->recordatorio
            ? "Recordatorio: tu evaluación del módulo {$modulo} sigue pendiente"
            : "Tu evaluación del módulo {$modulo}");
    }

    public function content(): Content
    {
        return new Content(text: 'emails.enlace-evaluacion');
    }
}
