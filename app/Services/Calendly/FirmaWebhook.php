<?php

namespace App\Services\Calendly;

/**
 * Verificación de la firma de los webhooks de Calendly.
 *
 * Documentación oficial (developer.calendly.com › Webhook signatures): cabecera
 * `Calendly-Webhook-Signature: t=<marca de tiempo>,v1=<firma>`; la firma es HMAC-SHA256 en
 * hexadecimal de `t + "." + cuerpo`, con la clave de firma de la suscripción. Se usa el cuerpo
 * crudo de la petición y una tolerancia de marca de tiempo (los ejemplos oficiales usan 3 minutos)
 * para rechazar reenvíos antiguos.
 */
class FirmaWebhook
{
    public const CABECERA = 'Calendly-Webhook-Signature';

    public function esValida(?string $cabecera, string $cuerpo, string $clave, int $toleranciaSegundos, ?int $ahora = null): bool
    {
        if ($cabecera === null || $cabecera === '' || $clave === '') {
            return false;
        }

        $marca = null;
        $firmas = [];
        foreach (explode(',', $cabecera) as $parte) {
            [$k, $v] = array_pad(explode('=', trim($parte), 2), 2, '');
            if ($k === 't') {
                $marca = $v;
            } elseif ($k === 'v1' && $v !== '') {
                $firmas[] = strtolower($v);
            }
        }

        if ($marca === null || ! ctype_digit($marca) || $firmas === []) {
            return false;
        }

        $ahora ??= time();
        if (abs($ahora - (int) $marca) > $toleranciaSegundos) {
            return false;
        }

        $esperada = hash_hmac('sha256', $marca . '.' . $cuerpo, $clave);
        foreach ($firmas as $firma) {
            if (hash_equals($esperada, $firma)) {
                return true;
            }
        }

        return false;
    }

    /** Genera una cabecera válida (para pruebas y para el comando de diagnóstico). */
    public static function firmar(string $cuerpo, string $clave, ?int $marca = null): string
    {
        $marca ??= time();

        return 't=' . $marca . ',v1=' . hash_hmac('sha256', $marca . '.' . $cuerpo, $clave);
    }
}
