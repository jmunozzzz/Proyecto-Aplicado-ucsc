<?php

namespace App\Services\Systeme;

/**
 * Firma de los webhooks de desarrolladores de Systeme.io (encabezado X-Webhook-Signature).
 *
 * Según developer.systeme.io/docs/webhooks: SHA-256 en hexadecimal, con el secreto del webhook,
 * sobre el JSON «normalizado» (sin espacios, «/» y caracteres no ASCII escapados: lo que produce
 * json_encode de PHP con sus opciones por defecto). La documentación enlaza a HMAC sin decirlo
 * explícitamente, así que se acepta HMAC-SHA256 sobre el JSON normalizado y, por tolerancia,
 * sobre el cuerpo tal como llegó. Las dos variantes exigen conocer el secreto.
 */
class FirmaWebhookSysteme
{
    public const CABECERA = 'X-Webhook-Signature';

    public function esValida(?string $firma, string $cuerpo, string $secreto): bool
    {
        $firma = strtolower(trim((string) $firma));
        if ($secreto === '' || ! preg_match('/^(sha256=)?[0-9a-f]{64}$/', $firma)) {
            return false;
        }
        $firma = preg_replace('/^sha256=/', '', $firma);

        foreach ($this->candidatos($cuerpo) as $mensaje) {
            if (hash_equals(hash_hmac('sha256', $mensaje, $secreto), $firma)) {
                return true;
            }
        }

        return false;
    }

    /** Firma de un cuerpo (para pruebas y diagnósticos): HMAC-SHA256 sobre el JSON normalizado. */
    public static function firmar(string $cuerpo, string $secreto): string
    {
        $decodificado = json_decode($cuerpo);

        return hash_hmac('sha256', $decodificado === null ? $cuerpo : json_encode($decodificado), $secreto);
    }

    /** @return list<string> */
    private function candidatos(string $cuerpo): array
    {
        $candidatos = [$cuerpo];
        // Objetos (no arreglos asociativos) para conservar {} frente a []
        $decodificado = json_decode($cuerpo);
        if ($decodificado !== null || trim($cuerpo) === 'null') {
            $normalizado = json_encode($decodificado);
            if ($normalizado !== false && $normalizado !== $cuerpo) {
                $candidatos[] = $normalizado;
            }
        }

        return $candidatos;
    }
}
