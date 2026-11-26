<?php

namespace App\Services\Auditoria;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Registro de accesos y operaciones sobre datos personales en `auditoria_acceso`
 * (quién, qué acción, sobre qué recurso y registro, en qué empresa y cuándo).
 *
 * - Acción de una persona: el usuario es la cuenta de dominio (`usuario`) del usuario indicado o
 *   autenticado. Si no se puede resolver de forma inequívoca, no se registra y queda un aviso en el log.
 * - Acción automática (sin ninguna cuenta: reglas, reportes programados, webhooks): se registra con
 *   origen «sistema» y sin usuario (fase 6).
 * La auditoría nunca interrumpe la operación.
 */
class RegistroAuditoria
{
    public const ACCIONES = ['consulta', 'exportacion', 'creacion', 'modificacion', 'eliminacion'];

    public function registrar(string $accion, string $recurso, int|string|null $registroId = null, ?int $empresaId = null, ?User $user = null): bool
    {
        $this->validarAccion($accion);

        $user ??= Auth::user();
        if ($user === null) {
            return $this->registrarSistema($accion, $recurso, $registroId, $empresaId);
        }

        $usuario = $user->usuarioDominio();
        if ($usuario === null) {
            Log::notice('Auditoría omitida: sin cuenta de dominio', ['accion' => $accion, 'recurso' => $recurso]);

            return false;
        }

        return $this->insertar($this->fila($accion, $recurso, $registroId, $empresaId) + ['usuario_id' => $usuario->id]);
    }

    /** Acción automática, sin usuario (origen «sistema»). */
    public function registrarSistema(string $accion, string $recurso, int|string|null $registroId = null, ?int $empresaId = null): bool
    {
        $this->validarAccion($accion);

        return $this->insertar($this->fila($accion, $recurso, $registroId, $empresaId) + ['origen' => 'sistema', 'usuario_id' => null]);
    }

    private function fila(string $accion, string $recurso, int|string|null $registroId, ?int $empresaId): array
    {
        return [
            'empresa_id'  => $empresaId,
            'accion'      => $accion,
            'recurso'     => mb_substr($recurso, 0, 255),
            'registro_id' => $registroId !== null ? mb_substr((string) $registroId, 0, 255) : null,
            'ocurrido_en' => now(),
        ];
    }

    private function insertar(array $fila): bool
    {
        // Entornos sin la columna «origen» (anterior a la fase 6): solo acciones de usuarios
        if (! Schema::hasColumn('auditoria_acceso', 'origen')) {
            if (($fila['origen'] ?? 'usuario') === 'sistema') {
                Log::notice('Auditoría de sistema omitida: falta la columna origen', ['recurso' => $fila['recurso']]);

                return false;
            }
            unset($fila['origen']);
        }

        try {
            DB::table('auditoria_acceso')->insert($fila);
        } catch (Throwable $e) {
            Log::warning('No se pudo registrar la auditoría', ['accion' => $fila['accion'], 'recurso' => $fila['recurso'], 'error' => class_basename($e)]);

            return false;
        }

        return true;
    }

    private function validarAccion(string $accion): void
    {
        if (! in_array($accion, self::ACCIONES, true)) {
            throw new InvalidArgumentException("Acción de auditoría desconocida: {$accion}.");
        }
    }
}
