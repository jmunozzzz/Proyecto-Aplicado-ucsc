<?php

namespace App\Services\Automatizacion;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Eventos de los webhooks de desarrolladores de Systeme.io (ya con la firma verificada).
 *
 * Idempotencia: cada mensaje se registra en evento_integracion (proveedor «systeme_api») con el
 * X-Webhook-Message-Id como clave; un reintento de un mensaje ya procesado no se aplica de nuevo.
 * Ahí solo quedan el tipo y los ID (contacto, etiqueta, pedido), nunca correos ni nombres.
 *
 * CONTACT_TAG_ADDED / CONTACT_TAG_REMOVED → reglas automáticas; SALE_NEW / SALE_CANCELED → ventas.
 * Otros eventos se guardan como «pendiente» (respuesta 2xx para que Systeme.io no los reintente).
 */
class ProcesadorEventosSysteme
{
    public const PROVEEDOR = 'systeme_api';

    public const EVENTOS = ['CONTACT_TAG_ADDED', 'CONTACT_TAG_REMOVED', 'SALE_NEW', 'SALE_CANCELED'];

    public function __construct(
        private MotorReglas $reglas,
        private ProcesadorVentas $ventas,
    ) {}

    /**
     * @return array{resultado: string, http: int}  resultado: procesado | duplicado | pendiente
     *
     * @throws Throwable si falla el procesamiento (el controlador responde 500 y Systeme.io reintenta)
     */
    public function procesar(string $evento, string $mensajeId, array $payload, string $version = ''): array
    {
        $evento = mb_substr(strtoupper(trim($evento)), 0, 60);
        $clave = $mensajeId !== '' ? mb_substr($mensajeId, 0, 191) : 'sin-id:' . hash('sha256', $evento . json_encode($payload));

        try {
            return DB::transaction(function () use ($evento, $clave, $payload, $version) {
                DB::table('evento_integracion')->insertOrIgnore([
                    'proveedor'          => self::PROVEEDOR,
                    'clave_idempotencia' => $clave,
                    'tipo'               => $evento !== '' ? $evento : '(sin tipo)',
                    'payload'            => json_encode($this->diagnostico($evento, $payload, $version), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'recibido_en'        => now(),
                    'intentos'           => 0,
                    'estado'             => 'pendiente',
                ]);
                $registro = DB::table('evento_integracion')->where('proveedor', self::PROVEEDOR)->where('clave_idempotencia', $clave)->lockForUpdate()->first();

                if ($registro->estado === 'procesado') {
                    return ['resultado' => 'duplicado', 'http' => 200];
                }

                $detalle = match ($evento) {
                    'CONTACT_TAG_ADDED', 'CONTACT_TAG_REMOVED' => ['reglas' => count($this->reglas->procesarEvento($evento, $payload, (int) $registro->id))],
                    'SALE_NEW'      => $this->ventas->nueva($payload),
                    'SALE_CANCELED' => $this->ventas->cancelada($payload),
                    default         => null,
                };

                DB::table('evento_integracion')->where('id', $registro->id)->update([
                    'estado'       => $detalle === null ? 'pendiente' : 'procesado',
                    'procesado_en' => $detalle === null ? null : now(),
                    'intentos'     => $registro->intentos + 1,
                    'error'        => $detalle === null ? 'Evento sin procesador: revisar.' : null,
                ]);

                Log::info('Evento de Systeme.io (webhook firmado)', ['evento' => $evento, 'evento_id' => $registro->id] + (array) $detalle);

                return ['resultado' => $detalle === null ? 'pendiente' : 'procesado', 'http' => 200];
            });
        } catch (UniqueConstraintViolationException) {
            return ['resultado' => 'duplicado', 'http' => 200];
        } catch (Throwable $e) {
            $this->registrarError($evento, $clave, $payload, $e, $version);
            throw $e;
        }
    }

    private function registrarError(string $evento, string $clave, array $payload, Throwable $e, string $version = ''): void
    {
        $mensaje = mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 500);
        try {
            $existente = DB::table('evento_integracion')->where('proveedor', self::PROVEEDOR)->where('clave_idempotencia', $clave)->first();
            if ($existente === null) {
                DB::table('evento_integracion')->insert([
                    'proveedor' => self::PROVEEDOR, 'clave_idempotencia' => $clave, 'tipo' => $evento !== '' ? $evento : '(sin tipo)',
                    'payload' => json_encode($this->diagnostico($evento, $payload, $version), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'recibido_en' => now(), 'intentos' => 1, 'estado' => 'error', 'error' => $mensaje,
                ]);
            } elseif ($existente->estado !== 'procesado') {
                DB::table('evento_integracion')->where('id', $existente->id)->update(['intentos' => $existente->intentos + 1, 'estado' => 'error', 'error' => $mensaje]);
            }
        } catch (Throwable) {
            // el diagnóstico nunca oculta el error original
        }
        Log::warning('Error al procesar evento de Systeme.io', ['evento' => $evento, 'error' => class_basename($e)]);
    }

    /**
     * Solo tipo, versión de esquema, ID y la estructura de claves (sin valores): sin correos, nombres ni
     * montos. La estructura permite ajustar el procesador si una versión de esquema cambia el formato.
     */
    private function diagnostico(string $evento, array $p, string $version = ''): array
    {
        $contacto = is_array($p['contact'] ?? null) ? (is_array($p['contact']['contact'] ?? null) ? $p['contact']['contact'] : $p['contact']) : [];

        return array_filter([
            'event'      => $evento,
            'schema_version' => $version !== '' ? mb_substr($version, 0, 10) : null,
            'contact_id' => isset($contacto['id']) ? (string) $contacto['id'] : (data_get($p, 'customer.contactId') !== null ? (string) data_get($p, 'customer.contactId') : null),
            'tag_id'     => data_get($p, 'tag.id') !== null ? (string) data_get($p, 'tag.id') : null,
            'tag_name'   => is_string(data_get($p, 'tag.name')) ? mb_substr(data_get($p, 'tag.name'), 0, 100) : null,
            'order_id'   => data_get($p, 'order.id') !== null ? (string) data_get($p, 'order.id') : null,
            'estructura' => $this->estructura($p),
        ], fn ($v) => $v !== null && $v !== []);
    }

    /** Rutas de claves (hasta 3 niveles; en listas, solo el primer elemento), sin valores. */
    private function estructura(array $datos, string $prefijo = '', int $nivel = 0): array
    {
        $rutas = [];
        if (array_is_list($datos)) {
            $datos = isset($datos[0]) && is_array($datos[0]) ? ['0' => $datos[0]] : [];
        }
        foreach ($datos as $clave => $valor) {
            $ruta = $prefijo === '' ? (string) $clave : $prefijo . '.' . $clave;
            if (is_array($valor) && $valor !== [] && $nivel < 3) {
                array_push($rutas, ...$this->estructura($valor, $ruta, $nivel + 1));
            } else {
                $rutas[] = $ruta;
            }
        }

        return array_slice($rutas, 0, 120);
    }
}
