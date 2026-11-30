<?php

namespace App\Services\Systeme;

use App\Models\Cuestionario;
use App\Models\Modulo;
use App\Services\Cuestionarios\GestionIntentos;
use App\Models\Persona;
use App\Models\Programa;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

/**
 * Procesa los webhooks de las automatizaciones de Systeme.io (acción «Enviar webhook» de una regla
 * o workflow) que llegan a POST /webhooks/systeme.
 *
 * Eventos:
 *  - contact.course.enrolled: crea o actualiza la Persona (la lógica histórica del receptor).
 *  - module.completed: registra el módulo terminado y recalcula inscripcion.avance_pct. Si el módulo
 *    tiene un cuestionario publicado, envía el enlace personal de la evaluación (una sola vez).
 *    Formato real capturado el 2026-11-25: {type, data: {module: {id, name}, contact: {id, email,
 *    fields}}, account, created_at}. No informa el curso: se deduce del módulo sincronizado en Programas.
 *  - Cualquier otro tipo: se guarda como «pendiente» en evento_integracion para revisarlo, sin descartarlo.
 *
 * Idempotencia: cada entrega se registra en evento_integracion (proveedor «systeme») con una clave
 * derivada del tipo, el contacto, el curso o módulo y el created_at. Un reintento ya procesado no se
 * vuelve a aplicar. Ahí solo se guardan los ID y la estructura del evento, nunca nombres ni correos.
 */
class ProcesadorWebhookAutomatizacion
{
    public const PROVEEDOR = 'systeme';
    public const TIPO_MATRICULA = 'contact.course.enrolled';
    public const TIPO_MODULO = 'module.completed';

    public function __construct(
        private AvanceInscripcion $avance,
        private GestionIntentos $intentos,
    ) {}

    /**
     * @return array{resultado: string, http: int, persona_id?: int, modulo_completado_id?: int, avance_pct?: string|null}
     *   resultado: procesado | duplicado | ignorado | pendiente
     *
     * @throws ConflictoPersonaException  el correo pertenece a varias personas o a otro contacto (409)
     * @throws InvalidArgumentException   faltan datos obligatorios del evento (422)
     */
    public function procesar(array $evento): array
    {
        $tipo = is_string($evento['type'] ?? null) ? mb_substr($evento['type'], 0, 100) : '';

        if ($tipo === self::TIPO_MATRICULA && ! $this->cursoAceptado($this->texto(data_get($evento, 'data.course.id')))) {
            return ['resultado' => 'ignorado', 'http' => 200];
        }

        $clave = $this->clave($tipo, $evento);

        try {
            return DB::transaction(function () use ($tipo, $evento, $clave) {
                $registro = $this->registrar($tipo, $evento, $clave);

                if ($registro->estado === 'procesado') {
                    return ['resultado' => 'duplicado', 'http' => 200];
                }

                $resultado = match ($tipo) {
                    self::TIPO_MATRICULA => $this->aplicarMatricula($evento),
                    self::TIPO_MODULO    => $this->aplicarModulo($evento, (int) $registro->id),
                    default              => ['resultado' => 'pendiente', 'http' => 202],
                };

                if ($resultado['resultado'] === 'ignorado') {
                    // Módulo de un curso no aceptado: no queda registro del evento.
                    DB::table('evento_integracion')->where('id', $registro->id)->delete();

                    return $resultado;
                }

                DB::table('evento_integracion')->where('id', $registro->id)->update([
                    'estado'       => $resultado['resultado'] === 'pendiente' ? 'pendiente' : 'procesado',
                    'procesado_en' => $resultado['resultado'] === 'pendiente' ? null : now(),
                    'intentos'     => $registro->intentos + 1,
                    'error'        => $resultado['resultado'] === 'pendiente' ? 'Tipo de evento sin procesador: revisar.' : null,
                ]);

                Log::info('Webhook de Systeme.io recibido', array_filter([
                    'tipo'      => $tipo !== '' ? $tipo : '(sin tipo)',
                    'resultado' => $resultado['resultado'],
                    'evento_id' => $registro->id,
                    'persona_id' => $resultado['persona_id'] ?? null,
                ], fn ($v) => $v !== null));

                return $resultado;
            });
        } catch (UniqueConstraintViolationException) {
            // Entrega concurrente del mismo evento: la otra la procesa.
            return ['resultado' => 'duplicado', 'http' => 200];
        } catch (Throwable $e) {
            $this->registrarError($tipo, $evento, $clave, $e);
            throw $e;
        }
    }

    /**
     * Curso aceptado: el listado de SYSTEME_WEBHOOK_CURSOS si está configurado; si no, cualquier
     * curso que esté sincronizado en Programas (programa.id_systeme_curso).
     */
    public function cursoAceptado(?string $cursoId): bool
    {
        if ($cursoId === null || $cursoId === '') {
            return false;
        }

        $permitidos = array_map('strval', (array) config('services.systeme.webhook_cursos', []));
        if ($permitidos !== []) {
            return in_array($cursoId, $permitidos, true);
        }

        return Programa::query()->where('id_systeme_curso', $cursoId)->exists();
    }

    // ── Matrícula ────────────────────────────────────────────────────────────

    private function aplicarMatricula(array $evento): array
    {
        $validador = Validator::make($evento, [
            'data.contact.id'                => ['required', 'integer', 'min:1'],
            'data.contact.email'             => ['required', 'email', 'max:255'],
            'data.contact.fields.first_name' => ['required', 'string', 'max:255'],
            'data.contact.fields.surname'    => ['required', 'string', 'max:255'],
        ]);
        if ($validador->fails()) {
            throw new InvalidArgumentException('El evento de matrícula no trae el contacto completo (id, correo, nombre y apellido).');
        }

        $contacto = $evento['data']['contact'];
        $contactoId = (string) $contacto['id'];
        $email = mb_strtolower(trim($contacto['email']));
        $nombres = trim($contacto['fields']['first_name']);
        $apellidos = trim($contacto['fields']['surname']);

        if ($nombres === '' || $apellidos === '') {
            throw new InvalidArgumentException('El nombre y el apellido son obligatorios.');
        }

        $persona = Persona::query()->where('id_systeme_contacto', $contactoId)->lockForUpdate()->first();

        if (! $persona) {
            $coincidencias = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->lockForUpdate()->limit(2)->get();

            if ($coincidencias->count() > 1) {
                throw new ConflictoPersonaException('Hay varias personas con ese correo; revisar vinculación.');
            }

            $persona = $coincidencias->first();

            if ($persona && $persona->id_systeme_contacto !== null && (string) $persona->id_systeme_contacto !== $contactoId) {
                throw new ConflictoPersonaException('El correo ya está vinculado a otro contacto de Systeme.io.');
            }
        }

        if (! $persona) {
            $persona = Persona::createOrFirst(
                ['id_systeme_contacto' => $contactoId],
                [
                    'nombres'     => $nombres,
                    'apellidos'   => $apellidos,
                    'email'       => $email,
                    'origen_lead' => 'systeme.io',
                    'estado'      => 'alumno_activo',
                ]
            );
        } else {
            $persona->id_systeme_contacto = $contactoId;
            $persona->nombres = $nombres;
            $persona->apellidos = $apellidos;
            $persona->email = $email;
            if ($persona->estado === 'lead') {
                $persona->estado = 'alumno_activo';
            }
            $persona->save();
        }

        // Módulos que llegaron antes de que existiera o se vinculara la persona
        $this->avance->vincularPendientesDePersona($persona);

        return ['resultado' => 'procesado', 'http' => 200, 'persona_id' => $persona->id];
    }

    // ── Módulo completado ────────────────────────────────────────────────────

    private function aplicarModulo(array $evento, int $eventoId): array
    {
        $contactoId = $this->texto(data_get($evento, 'data.contact.id'));
        $moduloSystemeId = $this->texto(data_get($evento, 'data.module.id'));

        if ($contactoId === null || $moduloSystemeId === null || ! ctype_digit($contactoId) || ! ctype_digit($moduloSystemeId)) {
            throw new InvalidArgumentException('El evento de módulo completado no trae el ID del contacto y del módulo.');
        }

        $modulo = Modulo::query()->with('programa:id,id_systeme_curso')->where('id_systeme_modulo', $moduloSystemeId)->first();

        // Si el evento algún día informa el curso, se usa; si no, se deduce del módulo local.
        $cursoId = $this->texto(data_get($evento, 'data.course.id')) ?? $modulo?->programa?->id_systeme_curso;

        $restringido = (array) config('services.systeme.webhook_cursos', []) !== [];
        if ($cursoId !== null && ! $this->cursoAceptado($cursoId)) {
            return ['resultado' => 'ignorado', 'http' => 200];
        }
        if ($cursoId === null && $restringido) {
            // Módulo desconocido y hay una lista de cursos: no se puede saber si corresponde.
            return ['resultado' => 'pendiente', 'http' => 202];
        }

        $persona = $this->personaDeContacto($contactoId, $this->texto(data_get($evento, 'data.contact.email')));
        $completadoEn = $this->fecha(data_get($evento, 'created_at')) ?? now();

        DB::table('modulo_completado')->insertOrIgnore([
            'id_systeme_contacto'   => $contactoId,
            'id_systeme_curso'      => $cursoId,
            'id_systeme_modulo'     => $moduloSystemeId,
            'modulo_id'             => $modulo?->id,
            'persona_id'            => $persona?->id,
            'inscripcion_id'        => null,
            'completado_en'         => $completadoEn,
            'recibido_en'           => now(),
            'evento_integracion_id' => $eventoId,
        ]);

        $fila = DB::table('modulo_completado')
            ->where('id_systeme_contacto', $contactoId)->where('id_systeme_modulo', $moduloSystemeId)
            ->lockForUpdate()->first();

        // Completa la vinculación que faltara (p. ej. el módulo se sincronizó después) y conserva la fecha más antigua.
        $cambios = array_filter([
            'modulo_id'        => $fila->modulo_id === null ? $modulo?->id : null,
            'persona_id'       => $fila->persona_id === null ? $persona?->id : null,
            'id_systeme_curso' => $fila->id_systeme_curso === null ? $cursoId : null,
        ], fn ($v) => $v !== null);
        if (Carbon::parse($fila->completado_en)->gt($completadoEn)) {
            $cambios['completado_en'] = $completadoEn;
        }
        if ($cambios !== []) {
            DB::table('modulo_completado')->where('id', $fila->id)->update($cambios);
        }

        $inscripcion = null;
        if ($persona !== null && $modulo !== null) {
            $inscripcion = $this->avance->recalcularParaPersonaYPrograma($persona->id, (int) $modulo->programa_id);
            $this->programarEvaluacion($modulo, $persona);
        }

        return array_filter([
            'resultado'            => 'procesado',
            'http'                 => 200,
            'persona_id'           => $persona?->id,
            'modulo_completado_id' => (int) $fila->id,
            'avance_pct'           => $inscripcion?->avance_pct !== null ? (string) $inscripcion->avance_pct : null,
        ], fn ($v) => $v !== null);
    }

    /**
     * Si el módulo tiene un cuestionario publicado, envía el enlace personal de la evaluación cuando
     * la transacción del webhook se confirma (un fallo del correo no revierte el módulo completado).
     */
    private function programarEvaluacion(Modulo $modulo, Persona $persona): void
    {
        $cuestionario = Cuestionario::query()->where('modulo_id', $modulo->id)->where('estado', Cuestionario::ESTADO_PUBLICADO)->first();
        if ($cuestionario === null) {
            return;
        }

        DB::afterCommit(function () use ($cuestionario, $persona) {
            try {
                $this->intentos->enviarAutomatico($cuestionario, $persona);
            } catch (Throwable $e) {
                Log::warning('No se pudo enviar la evaluación del módulo completado', [
                    'cuestionario_id' => $cuestionario->id, 'persona_id' => $persona->id, 'error' => class_basename($e),
                ]);
            }
        });
    }

    /** Persona por ID de contacto de Systeme; si no, por un correo que corresponda a una sola persona sin otro contacto. */
    private function personaDeContacto(string $contactoId, ?string $email): ?Persona
    {
        $persona = Persona::query()->where('id_systeme_contacto', $contactoId)->first();
        if ($persona || $email === null) {
            return $persona;
        }

        $coincidencias = Persona::query()->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->limit(2)->get();
        if ($coincidencias->count() !== 1) {
            return null;
        }

        $persona = $coincidencias->first();

        return $persona->id_systeme_contacto === null || (string) $persona->id_systeme_contacto === $contactoId ? $persona : null;
    }

    // ── Registro en evento_integracion ───────────────────────────────────────

    private function registrar(string $tipo, array $evento, string $clave): object
    {
        DB::table('evento_integracion')->insertOrIgnore([
            'proveedor'          => self::PROVEEDOR,
            'clave_idempotencia' => $clave,
            'tipo'               => $tipo !== '' ? $tipo : '(sin tipo)',
            'payload'            => json_encode($this->diagnostico($tipo, $evento), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'recibido_en'        => now(),
            'intentos'           => 0,
            'estado'             => 'pendiente',
        ]);

        return DB::table('evento_integracion')
            ->where('proveedor', self::PROVEEDOR)->where('clave_idempotencia', $clave)
            ->lockForUpdate()->first();
    }

    private function registrarError(string $tipo, array $evento, string $clave, Throwable $e): void
    {
        $mensaje = mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 500);

        try {
            $existente = DB::table('evento_integracion')->where('proveedor', self::PROVEEDOR)->where('clave_idempotencia', $clave)->first();
            if ($existente === null) {
                DB::table('evento_integracion')->insert([
                    'proveedor'          => self::PROVEEDOR,
                    'clave_idempotencia' => $clave,
                    'tipo'               => $tipo !== '' ? $tipo : '(sin tipo)',
                    'payload'            => json_encode($this->diagnostico($tipo, $evento), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'recibido_en'        => now(),
                    'intentos'           => 1,
                    'estado'             => 'error',
                    'error'              => $mensaje,
                ]);
            } elseif ($existente->estado !== 'procesado') {
                DB::table('evento_integracion')->where('id', $existente->id)->update([
                    'intentos' => $existente->intentos + 1,
                    'estado'   => 'error',
                    'error'    => $mensaje,
                ]);
            }
        } catch (Throwable) {
            // El diagnóstico nunca debe ocultar el error original.
        }

        Log::warning('Error al procesar webhook de Systeme.io', ['tipo' => $tipo, 'error' => class_basename($e)]);
    }

    /** Clave estable por entrega lógica: un reenvío del mismo evento produce la misma clave. */
    private function clave(string $tipo, array $evento): string
    {
        $partes = [
            $tipo,
            $this->texto(data_get($evento, 'data.contact.id')) ?? '',
            $this->texto(data_get($evento, 'data.course.id')) ?? '',
            $this->texto(data_get($evento, 'data.module.id')) ?? '',
            $this->texto(data_get($evento, 'data.lecture.id')) ?? '',
            is_scalar($evento['created_at'] ?? null) ? (string) $evento['created_at'] : '',
        ];

        // Sin ID ni fecha (tipo desconocido): se usa el contenido completo del evento.
        if (implode('', array_slice($partes, 1)) === '') {
            $partes[] = hash('sha256', json_encode($evento));
        }

        return hash('sha256', implode('|', $partes));
    }

    /**
     * Datos mínimos para diagnóstico: tipo, fecha, ID de contacto/curso/módulo y la estructura de
     * claves del evento (sin valores), para poder ajustar el procesador ante formatos nuevos.
     */
    private function diagnostico(string $tipo, array $evento): array
    {
        return array_filter([
            'type'       => $tipo,
            'created_at' => is_scalar($evento['created_at'] ?? null) ? (string) $evento['created_at'] : null,
            'contact_id' => $this->texto(data_get($evento, 'data.contact.id')),
            'course_id'  => $this->texto(data_get($evento, 'data.course.id')),
            'module_id'  => $this->texto(data_get($evento, 'data.module.id')),
            'lecture_id' => $this->texto(data_get($evento, 'data.lecture.id')),
            'estructura' => $this->estructura($evento),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Claves anidadas del evento, sin valores (p. ej. ["data.module.id", "data.contact.email", ...]). */
    private function estructura(array $datos, string $prefijo = '', int $nivel = 0): array
    {
        $claves = [];
        foreach ($datos as $clave => $valor) {
            $ruta = $prefijo === '' ? (string) $clave : $prefijo . '.' . $clave;
            if (is_array($valor) && $valor !== [] && $nivel < 4 && ! array_is_list($valor)) {
                array_push($claves, ...$this->estructura($valor, $ruta, $nivel + 1));
            } else {
                $claves[] = $ruta;
            }
            if (count($claves) >= 80) {
                break;
            }
        }

        return array_slice($claves, 0, 80);
    }

    private function texto(mixed $valor): ?string
    {
        if (is_int($valor) || (is_string($valor) && trim($valor) !== '')) {
            return mb_substr(trim((string) $valor), 0, 64);
        }

        return null;
    }

    private function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || $valor === '') {
            return null;
        }

        try {
            return Carbon::parse($valor)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
