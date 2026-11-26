<?php

namespace App\Http\Controllers;

use App\Services\Automatizacion\ProcesadorEventosSysteme;
use App\Services\Systeme\FirmaWebhookSysteme;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /webhooks/systeme/eventos — webhooks de desarrolladores de Systeme.io, firmados
 * (X-Webhook-Signature con SYSTEME_WEBHOOK_SECRET) e idempotentes por X-Webhook-Message-Id.
 *
 * Respuestas: 200 procesado, duplicado o pendiente · 401 firma inválida · 400 cuerpo inválido ·
 * 422 datos insuficientes (no se reintentará con éxito) · 503 sin secreto configurado ·
 * 500 error al procesar (Systeme.io reintenta hasta 12 veces en ~5 días).
 */
class SystemeEventosController extends Controller
{
    public function __invoke(Request $request, FirmaWebhookSysteme $firma, ProcesadorEventosSysteme $procesador): JsonResponse
    {
        $secreto = (string) config('services.systeme.eventos_secret');
        if ($secreto === '') {
            Log::warning('Webhook de Systeme.io recibido sin SYSTEME_WEBHOOK_SECRET configurado');

            return response()->json(['error' => 'Webhook no configurado.'], 503);
        }

        $cuerpo = $request->getContent();
        if (! $firma->esValida($request->header(FirmaWebhookSysteme::CABECERA), $cuerpo, $secreto)) {
            Log::notice('Webhook de Systeme.io rechazado: firma inválida');

            return response()->json(['error' => 'Firma inválida.'], 401);
        }

        $payload = json_decode($cuerpo, true);
        if (! is_array($payload)) {
            return response()->json(['error' => 'Cuerpo inválido.'], 400);
        }

        try {
            $resultado = $procesador->procesar(
                (string) $request->header('X-Webhook-Event', ''),
                (string) $request->header('X-Webhook-Message-Id', ''),
                $payload,
                (string) $request->header('X-Webhook-Schema-Version', '')
            );
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (Throwable) {
            return response()->json(['error' => 'No se pudo procesar el evento.'], 500);
        }

        return response()->json(['resultado' => $resultado['resultado']], $resultado['http']);
    }
}
