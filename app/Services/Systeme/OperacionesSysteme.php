<?php

namespace App\Services\Systeme;

use App\Jobs\ProcesarOperacionSysteme;
use App\Models\AccesoMovimiento;
use App\Models\Empresa;
use App\Models\Inscripcion;
use App\Models\InscripcionSysteme;
use App\Models\Licencia;
use App\Models\OperacionSysteme;
use App\Models\Persona;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Cola saliente hacia Systeme.io (tabla `operacion_systeme`).
 *
 * - encolar(): registra la operación con una clave idempotente (la misma acción no se encola dos
 *   veces) y despacha el trabajo cuando la transacción se confirma.
 * - ejecutar(): la aplica una vez. Un 429 se reprograma con el Retry-After de Systeme.io; un error
 *   5xx o de conexión, con espera creciente hasta `max_intentos`; un 4xx la deja «fallida».
 *   Dar de baja / quitar etiqueta / eliminar contacto sobre algo que ya no existe (404) cuentan
 *   como completadas.
 * - En `respuesta` solo se guardan ID y códigos, nunca datos personales.
 */
class OperacionesSysteme
{
    /** Operaciones que se consideran hechas si Systeme.io responde 404 (ya no existe lo que se quita). */
    private const IDEMPOTENTES_404 = ['dar_de_baja_matricula', 'quitar_etiqueta', 'eliminar_contacto'];

    /** Reducen el tratamiento de datos: se ejecutan aunque la persona esté bloqueada o anonimizada. */
    private const REDUCTIVAS = ['dar_de_baja_matricula', 'quitar_etiqueta', 'eliminar_contacto'];

    /** Tiempo tras el cual una operación «en_proceso» se considera interrumpida. */
    private const MINUTOS_EN_PROCESO = 10;

    public function __construct(private SystemeClient $client) {}

    /**
     * @param  array{empresa_id?: int|null, persona_id?: int|null, solicitada_por?: int|null, referencia_tipo?: string|null, referencia_id?: int|null, max_intentos?: int}  $contexto
     */
    public function encolar(string $tipo, array $payload, string $clave, array $contexto = []): OperacionSysteme
    {
        if (! array_key_exists($tipo, OperacionSysteme::TIPOS)) {
            throw new InvalidArgumentException("Tipo de operación de Systeme.io desconocido: {$tipo}.");
        }

        $clave = mb_substr($tipo . ':' . $clave, 0, 191);

        $existente = OperacionSysteme::query()->where('clave_idempotencia', $clave)->first();
        if ($existente !== null) {
            return $existente;
        }

        try {
            $operacion = OperacionSysteme::create([
                'tipo'               => $tipo,
                'estado'             => OperacionSysteme::ESTADO_PENDIENTE,
                'clave_idempotencia' => $clave,
                'payload'            => $payload,
                'disponible_en'      => now(),
                'max_intentos'       => $contexto['max_intentos'] ?? 8,
                'empresa_id'         => $contexto['empresa_id'] ?? null,
                'persona_id'         => $contexto['persona_id'] ?? null,
                'solicitada_por'     => $contexto['solicitada_por'] ?? null,
                'referencia_tipo'    => $contexto['referencia_tipo'] ?? null,
                'referencia_id'      => $contexto['referencia_id'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return OperacionSysteme::query()->where('clave_idempotencia', $clave)->firstOrFail();
        }

        ProcesarOperacionSysteme::dispatch($operacion->id);

        return $operacion;
    }

    public function ejecutar(int $operacionId): ?OperacionSysteme
    {
        $operacion = DB::transaction(function () use ($operacionId) {
            $op = OperacionSysteme::query()->lockForUpdate()->find($operacionId);
            if ($op === null || $op->estado !== OperacionSysteme::ESTADO_PENDIENTE
                || ($op->disponible_en !== null && $op->disponible_en->isFuture())
                || $op->intentos >= $op->max_intentos) {
                return null;
            }

            // Ley 21.719: una persona anonimizada o con el tratamiento bloqueado no recibe
            // operaciones que envíen sus datos; las que reducen el tratamiento sí se ejecutan.
            if ($op->persona_id !== null && ! in_array($op->tipo, self::REDUCTIVAS, true)) {
                $persona = Persona::query()->find($op->persona_id, ['id', 'anonimizada_en', 'bloqueada_en']);
                if ($persona?->anonimizada_en !== null) {
                    $op->fill(['estado' => OperacionSysteme::ESTADO_CANCELADA, 'ultimo_error' => 'Cancelada: persona anonimizada.'])->save();

                    return null;
                }
                if ($persona?->bloqueada_en !== null) {
                    // Retenida sin consumir intentos; al desbloquear se libera de inmediato
                    $op->fill(['disponible_en' => now()->addHour(), 'ultimo_error' => 'Retenida: tratamiento bloqueado (Ley 21.719).'])->save();

                    return null;
                }
            }

            $op->estado = OperacionSysteme::ESTADO_EN_PROCESO;
            $op->intentos++;
            $op->save();

            return $op;
        });

        if ($operacion === null) {
            return null;
        }

        try {
            $respuesta = $this->aplicar($operacion);

            $operacion->fill([
                'estado'        => OperacionSysteme::ESTADO_COMPLETADA,
                'respuesta'     => $respuesta,
                'codigo_http'   => 200,
                'ultimo_error'  => null,
                'completada_en' => now(),
            ])->save();
        } catch (SystemeException $e) {
            $this->registrarFallo($operacion, $e);
        } catch (Throwable $e) {
            $operacion->fill([
                'estado'       => OperacionSysteme::ESTADO_FALLIDA,
                'ultimo_error' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 500),
            ])->save();
            Log::warning('Operación de Systeme.io fallida', ['operacion_id' => $operacion->id, 'tipo' => $operacion->tipo, 'error' => class_basename($e)]);
        }

        return $operacion->refresh();
    }

    /** Vuelve a despachar las operaciones vencidas y rescata las interrumpidas (respaldo del programador). */
    public function despacharPendientes(int $limite = 100): int
    {
        OperacionSysteme::query()
            ->where('estado', OperacionSysteme::ESTADO_EN_PROCESO)
            ->where('actualizada_en', '<', now()->subMinutes(self::MINUTOS_EN_PROCESO))
            ->whereColumn('intentos', '<', 'max_intentos')
            ->update(['estado' => OperacionSysteme::ESTADO_PENDIENTE, 'disponible_en' => now()]);

        $ids = OperacionSysteme::query()
            ->where('estado', OperacionSysteme::ESTADO_PENDIENTE)
            ->where('disponible_en', '<=', now())
            ->orderBy('disponible_en')
            ->limit($limite)
            ->pluck('id');

        foreach ($ids as $id) {
            ProcesarOperacionSysteme::dispatch((int) $id);
        }

        return $ids->count();
    }

    /** Al levantar un bloqueo: las operaciones retenidas de la persona se envían de inmediato. */
    public function liberarDePersona(int $personaId): int
    {
        $ids = OperacionSysteme::query()
            ->where('persona_id', $personaId)
            ->where('estado', OperacionSysteme::ESTADO_PENDIENTE)
            ->pluck('id');

        OperacionSysteme::query()->whereIn('id', $ids)->update(['disponible_en' => now(), 'ultimo_error' => null]);
        foreach ($ids as $id) {
            ProcesarOperacionSysteme::dispatch((int) $id);
        }

        return $ids->count();
    }

    public function reintentar(OperacionSysteme $operacion): void
    {
        if ($operacion->estado !== OperacionSysteme::ESTADO_FALLIDA) {
            return;
        }

        $operacion->fill([
            'estado'        => OperacionSysteme::ESTADO_PENDIENTE,
            'max_intentos'  => $operacion->intentos + 3,
            'disponible_en' => now(),
        ])->save();

        ProcesarOperacionSysteme::dispatch($operacion->id);
    }

    public function cancelar(OperacionSysteme $operacion): void
    {
        if (in_array($operacion->estado, [OperacionSysteme::ESTADO_PENDIENTE, OperacionSysteme::ESTADO_FALLIDA], true)) {
            $operacion->update(['estado' => OperacionSysteme::ESTADO_CANCELADA]);
        }
    }

    private function registrarFallo(OperacionSysteme $op, SystemeException $e): void
    {
        $op->codigo_http = $e->status;
        $op->ultimo_error = mb_substr($e->getMessage(), 0, 500);

        if ($e->status === 404 && in_array($op->tipo, self::IDEMPOTENTES_404, true)) {
            if ($op->tipo === 'dar_de_baja_matricula') {
                $this->marcarMatriculaInactiva(trim((string) (((array) $op->payload)['enrollment_id'] ?? '')));
            }
            $op->fill([
                'estado'        => OperacionSysteme::ESTADO_COMPLETADA,
                'respuesta'     => ['ya_no_existia' => true],
                'ultimo_error'  => null,
                'completada_en' => now(),
            ])->save();

            return;
        }

        if ($e->esTransitorio() && $op->intentos < $op->max_intentos) {
            $espera = $e->retryAfter ?? min(3600, 60 * (2 ** max(0, $op->intentos - 1)));
            $op->fill([
                'estado'        => OperacionSysteme::ESTADO_PENDIENTE,
                'disponible_en' => now()->addSeconds($espera),
            ])->save();

            ProcesarOperacionSysteme::dispatch($op->id)->delay(now()->addSeconds($espera));

            return;
        }

        $op->estado = OperacionSysteme::ESTADO_FALLIDA;
        $op->save();
        Log::warning('Operación de Systeme.io fallida', ['operacion_id' => $op->id, 'tipo' => $op->tipo, 'http' => $e->status]);
    }

    /** @return array<string, mixed> respuesta mínima (ID y marcas) */
    private function aplicar(OperacionSysteme $op): array
    {
        $p = (array) $op->payload;

        return match ($op->tipo) {
            'buscar_o_crear_contacto' => $this->buscarOCrearContacto($op, $p),
            'actualizar_contacto'     => $this->sinRespuesta(fn () => $this->client->actualizarContacto($this->contacto($op, $p), (array) ($p['datos'] ?? []))),
            'asignar_etiqueta'        => $this->asignarEtiqueta($op, $p),
            'quitar_etiqueta'         => $this->quitarEtiqueta($op, $p),
            'crear_etiqueta'          => $this->buscarOCrearEtiqueta($op, $p),
            'matricular'              => $this->matricular($op, $p),
            'dar_de_baja_matricula'   => $this->darDeBaja($op, $p),
            'eliminar_contacto'       => $this->sinRespuesta(fn () => $this->client->eliminarContacto($this->contacto($op, $p))),
        };
    }

    private function buscarOCrearContacto(OperacionSysteme $op, array $p): array
    {
        $email = $this->requerido($p, 'email');
        $contacto = $this->client->buscarContactoPorEmail($email);
        $creado = false;

        if ($contacto === null) {
            $contacto = $this->client->crearContacto($email, (array) ($p['campos'] ?? []));
            $creado = true;
        }

        $contactoId = (string) ($contacto['id'] ?? '');
        if ($contactoId === '') {
            throw new SystemeException('Systeme.io no devolvió el ID del contacto.', 502);
        }

        // Vincula la persona local si todavía no tenía contacto
        if ($op->persona_id !== null) {
            Persona::query()->whereKey($op->persona_id)->whereNull('id_systeme_contacto')->update(['id_systeme_contacto' => $contactoId]);
        }

        return ['contact_id' => $contactoId, 'creado' => $creado];
    }

    private function buscarOCrearEtiqueta(OperacionSysteme $op, array $p): array
    {
        $nombre = $this->requerido($p, 'nombre');
        $tag = $this->client->buscarEtiqueta($nombre);
        $creada = false;

        if ($tag === null) {
            $tag = $this->client->crearEtiqueta($nombre);
            $creada = true;
        }

        $tagId = (string) ($tag['id'] ?? '');
        if ($tagId === '') {
            throw new SystemeException('Systeme.io no devolvió el ID de la etiqueta.', 502);
        }

        // Etiqueta corporativa: queda vinculada a la empresa
        if ($op->empresa_id !== null && ($p['vincular_empresa'] ?? false)) {
            Empresa::query()->whereKey($op->empresa_id)->update([
                'systeme_tag_id'       => $tagId,
                'systeme_tag_nombre'   => mb_substr((string) ($tag['name'] ?? $nombre), 0, 255),
                'systeme_vinculada_en' => now(),
            ]);
        }

        return ['tag_id' => $tagId, 'creada' => $creada];
    }

    /**
     * Asigna por `tag_id` o, si no viene, por `tag_nombre` (la etiqueta se crea si no existe; la
     * usan las evaluaciones por módulo, cuyas etiquetas no se guardan localmente).
     */
    private function asignarEtiqueta(OperacionSysteme $op, array $p): array
    {
        $contacto = $this->contacto($op, $p);
        $tagId = trim((string) ($p['tag_id'] ?? ''));
        $creada = false;

        if ($tagId === '') {
            $nombre = $this->requerido($p, 'tag_nombre');
            $tag = $this->client->buscarEtiqueta($nombre);
            if ($tag === null) {
                $tag = $this->client->crearEtiqueta($nombre);
                $creada = true;
            }
            $tagId = (string) ($tag['id'] ?? '');
            if ($tagId === '') {
                throw new SystemeException('Systeme.io no devolvió el ID de la etiqueta.', 502);
            }
        }

        $this->client->asignarEtiqueta($contacto, $tagId);

        return array_filter(['ok' => true, 'tag_id' => $tagId, 'creada' => $creada ?: null]);
    }

    /** Quita por `tag_id` o por `tag_nombre`; si la etiqueta no existe en la cuenta, no hay nada que quitar. */
    private function quitarEtiqueta(OperacionSysteme $op, array $p): array
    {
        $contacto = $this->contacto($op, $p);
        $tagId = trim((string) ($p['tag_id'] ?? ''));

        if ($tagId === '') {
            $tag = $this->client->buscarEtiqueta($this->requerido($p, 'tag_nombre'));
            if ($tag === null || ($tag['id'] ?? '') === '') {
                return ['ok' => true, 'ya_no_existia' => true];
            }
            $tagId = (string) $tag['id'];
        }

        $this->client->quitarEtiqueta($contacto, $tagId);

        return ['ok' => true, 'tag_id' => $tagId];
    }

    private function matricular(OperacionSysteme $op, array $p): array
    {
        $respuesta = $this->client->matricular(
            $this->requerido($p, 'course_id'),
            $this->contacto($op, $p),
            (string) ($p['access_type'] ?? 'full_access')
        );

        $enrollmentId = isset($respuesta['id']) ? (string) $respuesta['id'] : null;

        // Licencia (fase 3): se guarda la matrícula para poder darla de baja después
        if ($enrollmentId !== null && $op->referencia_tipo === 'licencia' && $op->referencia_id !== null) {
            $licencia = Licencia::query()->find($op->referencia_id);
            if ($licencia !== null) {
                $licencia->update(['id_systeme_inscripcion' => $enrollmentId]);
                if ($licencia->inscripcion_id !== null
                    && ! Inscripcion::query()->where('id_systeme_inscripcion', $enrollmentId)->exists()) {
                    Inscripcion::query()->whereKey($licencia->inscripcion_id)->whereNull('id_systeme_inscripcion')
                        ->update(['id_systeme_inscripcion' => $enrollmentId]);
                }
            }
        }

        // Acceso directo dado desde Gestión de accesos: queda registrado sin esperar la sincronización
        if ($enrollmentId !== null && $op->referencia_tipo === 'acceso_movimiento' && $op->referencia_id !== null) {
            $this->registrarMatriculaManual($op, $enrollmentId, (string) $p['course_id'], $this->contacto($op, $p), (string) ($p['access_type'] ?? 'full_access'));
        }

        return array_filter(['enrollment_id' => $enrollmentId]);
    }

    /**
     * Baja de una matrícula. Si la operación no trae el ID (la matrícula de una licencia aún estaba
     * en curso al suspender), lo toma de la licencia; mientras no exista, reintenta más tarde.
     */
    private function darDeBaja(OperacionSysteme $op, array $p): array
    {
        $enrollmentId = trim((string) ($p['enrollment_id'] ?? ''));
        $licencia = $op->referencia_tipo === 'licencia' && $op->referencia_id !== null ? Licencia::query()->find($op->referencia_id) : null;

        if ($enrollmentId === '' && $licencia !== null) {
            $enrollmentId = (string) ($licencia->id_systeme_inscripcion ?? '');
        }
        if ($enrollmentId === '') {
            throw new SystemeException('La matrícula todavía no tiene ID de Systeme.io: se reintentará.');
        }

        $this->client->darDeBajaMatricula($enrollmentId);
        $this->marcarMatriculaInactiva($enrollmentId);

        // La licencia ya no tiene matrícula vigente (salvo que se haya reactivado con otra)
        if ($licencia !== null && $licencia->estado !== Licencia::ESTADO_ACTIVA && $licencia->id_systeme_inscripcion === $enrollmentId) {
            $licencia->update(['id_systeme_inscripcion' => null]);
        }

        return ['ok' => true, 'enrollment_id' => $enrollmentId];
    }

    /**
     * Systeme.io no borra la matrícula dada de baja: la deja con `active: false` (el alumno sigue
     * apareciendo en el curso, sin acceso). Se marca aquí al confirmarse, sin esperar la sincronización.
     */
    private function marcarMatriculaInactiva(string $enrollmentId): void
    {
        if ($enrollmentId !== '' && Schema::hasTable('inscripcion_systeme')) {
            InscripcionSysteme::query()->where('id_systeme_inscripcion', $enrollmentId)->update(['systeme_activo' => false]);
        }
    }

    private function registrarMatriculaManual(OperacionSysteme $op, string $enrollmentId, string $courseId, string $contactId, string $accessType): void
    {
        $movimiento = AccesoMovimiento::query()->with(['persona:id,email', 'programa:id,nombre'])->find($op->referencia_id);
        if ($movimiento === null) {
            return;
        }

        $ahora = now();
        $existente = InscripcionSysteme::query()->where('id_systeme_inscripcion', $enrollmentId)->first();
        if ($existente !== null) {
            $existente->update(['systeme_activo' => true]);

            return;
        }

        InscripcionSysteme::query()->create([
            'id_systeme_inscripcion'    => $enrollmentId,
            'id_systeme_curso'          => $courseId,
            'curso_nombre_systeme'      => $movimiento->programa?->nombre,
            'id_systeme_contacto'       => $contactId,
            'email_contacto'            => (string) $movimiento->persona?->email,
            'access_type'               => $accessType,
            'systeme_activo'            => true,
            'programa_id'               => $movimiento->programa_id,
            'persona_id'                => $movimiento->persona_id,
            'vinculacion_estado'        => InscripcionSysteme::VINCULACION_VINCULADA,
            'persona_vinculacion_via'   => InscripcionSysteme::VIA_ID_CONTACTO,
            'fecha_matricula'           => $ahora,
            'primera_sincronizacion_en' => $ahora,
            'sincronizado_en'           => $ahora,
        ]);
    }

    /** ID de contacto del payload o, si no viene, el de la persona vinculada. */
    private function contacto(OperacionSysteme $op, array $p): string
    {
        $id = trim((string) ($p['contact_id'] ?? ''));
        if ($id === '' && $op->persona_id !== null) {
            $id = (string) Persona::query()->whereKey($op->persona_id)->value('id_systeme_contacto');
        }

        if ($id === '') {
            // Puede depender de un «buscar_o_crear_contacto» aún pendiente: se reintenta más tarde.
            throw new SystemeException('La persona todavía no tiene contacto en Systeme.io.');
        }

        return $id;
    }

    private function requerido(array $p, string $campo): string
    {
        $valor = trim((string) ($p[$campo] ?? ''));
        if ($valor === '') {
            throw new SystemeException("Falta «{$campo}» en la operación.", 422);
        }

        return $valor;
    }

    private function sinRespuesta(callable $accion): array
    {
        $accion();

        return ['ok' => true];
    }
}
