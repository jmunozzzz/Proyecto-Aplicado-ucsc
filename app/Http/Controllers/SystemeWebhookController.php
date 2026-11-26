<?php

namespace App\Http\Controllers;

use App\Services\Systeme\ConflictoPersonaException;
use App\Services\Systeme\ProcesadorWebhookAutomatizacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * POST /webhooks/systeme?token=… — acción «Enviar webhook» de las automatizaciones de Systeme.io
 * (matrícula en curso, módulo completado y cualquier otro disparador que se configure).
 *
 * Systeme.io no firma estos webhooks: se autentican con un token secreto en la URL y,
 * opcionalmente, con la lista de IPs de origen que publica Systeme.io.
 *
 * Respuestas: 200 procesado, duplicado o ignorado (otro curso) · 202 guardado como pendiente de
 * revisión · 403 token o IP no autorizados · 409 conflicto de vinculación de la persona ·
 * 422 faltan datos obligatorios · 500 error al procesar (Systeme.io puede reintentar).
 */
class SystemeWebhookController extends Controller
{
    public function __invoke(Request $request, ProcesadorWebhookAutomatizacion $procesador): JsonResponse
    {
        $claveEsperada = (string) config('services.systeme.webhook_token');
        $claveRecibida = (string) $request->query('token', '');

        if ($claveEsperada === '' || ! hash_equals($claveEsperada, $claveRecibida)) {
            return response()->json(['error' => 'Webhook no autorizado.'], 403);
        }

        if (config('services.systeme.webhook_validar_ip')
            && ! in_array($request->ip(), (array) config('services.systeme.webhook_ips', []), true)) {
            Log::notice('Webhook de Systeme.io rechazado: IP de origen no permitida');

            return response()->json(['error' => 'Webhook no autorizado.'], 403);
        }

        $evento = json_decode($request->getContent(), true);
        if (! is_array($evento)) {
            return response()->json(['error' => 'Cuerpo inválido.'], 400);
        }

        try {
            $resultado = $procesador->procesar($evento);
        } catch (ConflictoPersonaException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (Throwable) {
            return response()->json(['error' => 'No se pudo procesar el evento.'], 500);
        }

        $http = $resultado['http'];
        unset($resultado['http']);

        return response()->json($resultado + ['recibido' => true], $http);
    }
}
