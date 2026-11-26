<?php

namespace App\Http\Controllers;

use App\Services\Calendly\FirmaWebhook;
use App\Services\Calendly\ProcesadorWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/calendly — eventos invitee.created e invitee.canceled de Calendly.
 *
 * Respuestas: 2xx cuando el evento quedó aplicado (o ya lo estaba, o no es de interés); 401 con
 * firma inválida o vencida; 503 si la clave de firma no está configurada; 500 si falla el
 * procesamiento, para que Calendly reintente (reintenta con backoff hasta 24 horas).
 */
class CalendlyWebhookController extends Controller
{
    public function __invoke(Request $request, FirmaWebhook $firma, ProcesadorWebhook $procesador): JsonResponse
    {
        $clave = (string) config('services.calendly.webhook_signing_key');
        if ($clave === '') {
            Log::warning('Webhook de Calendly recibido sin clave de firma configurada');

            return response()->json(['error' => 'Webhook no configurado.'], 503);
        }

        $cuerpo = $request->getContent();
        if (! $firma->esValida($request->header(FirmaWebhook::CABECERA), $cuerpo, $clave, (int) config('services.calendly.webhook_tolerance', 180))) {
            Log::notice('Webhook de Calendly rechazado: firma inválida o vencida');

            return response()->json(['error' => 'Firma inválida.'], 401);
        }

        $evento = json_decode($cuerpo, true);
        if (! is_array($evento)) {
            return response()->json(['error' => 'Cuerpo inválido.'], 400);
        }

        try {
            $resultado = $procesador->procesar($evento);
        } catch (\InvalidArgumentException) {
            // Payload firmado pero sin los datos mínimos: reintentar no lo corregiría.
            return response()->json(['error' => 'Payload incompleto.'], 422);
        } catch (\Throwable) {
            return response()->json(['error' => 'No se pudo procesar el evento.'], 500);
        }

        return response()->json(['resultado' => $resultado['resultado']]);
    }
}
