<?php

namespace App\Services\Nominas;

use App\Models\CupoContrato;
use App\Models\Licencia;
use App\Models\Persona;
use App\Support\Rut;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Validación de la vista previa de una nómina (no escribe nada).
 *
 * Por fila: formato (RUT con dígito verificador, correo, obligatorios, nivel jerárquico, fecha),
 * repetidos dentro del archivo, persona existente (por RUT y luego por correo; conflicto si
 * apuntan a personas distintas), persona anonimizada o bloqueada, y licencia previa en el cupo.
 */
class ValidadorNomina
{
    public const NIVELES = ['operativo', 'supervisor', 'jefatura', 'subgerencia', 'gerencia'];

    /**
     * @param  list<array{numero: int, datos: array<string, string>, crudos: array<string, string>}>  $filas
     * @return list<array<string, mixed>> atributos de carga_nomina_fila (sin carga_nomina_id)
     */
    public function validar(array $filas, ?CupoContrato $cupo, ?Carbon $fechaPorDefecto = null): array
    {
        $fechaPorDefecto ??= now()->local(); // día de hoy en Chile
        $normalizadas = array_map(fn ($f) => $this->normalizar($f), $filas);

        // Personas existentes, en dos consultas
        $ruts = array_values(array_filter(array_column($normalizadas, 'rut')));
        $correos = array_values(array_filter(array_column($normalizadas, 'email')));
        $porRut = $ruts === [] ? collect() : Persona::query()->where('tipo_documento', 'rut')->whereIn('numero_documento', $ruts)->get()->keyBy('numero_documento');
        $porCorreo = $correos === [] ? collect() : Persona::query()->whereIn('email', $correos)->get()->groupBy('email');

        $licencias = collect();
        if ($cupo !== null) {
            $ids = $porRut->pluck('id')->merge($porCorreo->flatten()->pluck('id'))->unique()->all();
            $licencias = Licencia::query()->where('cupo_contrato_id', $cupo->id)->whereIn('persona_id', $ids)->get()->keyBy('persona_id');
        }

        $vistosRut = [];
        $vistosCorreo = [];
        $resultado = [];

        foreach ($normalizadas as $f) {
            $errores = $f['errores'];
            $avisos = [];

            // Repetidos dentro del archivo
            if ($f['rut'] !== null) {
                if (isset($vistosRut[$f['rut']])) {
                    $errores[] = ['campo' => 'rut', 'mensaje' => "repetido en la fila {$vistosRut[$f['rut']]}"];
                }
                $vistosRut[$f['rut']] ??= $f['numero'];
            }
            if ($f['email'] !== null) {
                if (isset($vistosCorreo[$f['email']])) {
                    $errores[] = ['campo' => 'email', 'mensaje' => "repetido en la fila {$vistosCorreo[$f['email']]}"];
                }
                $vistosCorreo[$f['email']] ??= $f['numero'];
            }

            // Persona existente
            $persona = null;
            $deRut = $f['rut'] !== null ? $porRut->get($f['rut']) : null;
            $deCorreo = $f['email'] !== null ? $porCorreo->get($f['email']) : null;
            if ($deCorreo !== null && $deCorreo->count() > 1 && $deRut === null) {
                $errores[] = ['campo' => 'email', 'mensaje' => 'el correo pertenece a varias personas registradas: revisar en Personas'];
            } else {
                $deCorreo = $deCorreo?->first();
                if ($deRut !== null && $deCorreo !== null && $deRut->id !== $deCorreo->id) {
                    $errores[] = ['campo' => '', 'mensaje' => 'el RUT y el correo corresponden a dos personas distintas ya registradas'];
                } elseif ($deRut === null && $deCorreo !== null && $f['rut'] !== null
                    && $deCorreo->tipo_documento === 'rut' && filled($deCorreo->numero_documento) && $deCorreo->numero_documento !== $f['rut']) {
                    $errores[] = ['campo' => 'rut', 'mensaje' => 'el correo ya está registrado con otro RUT'];
                } else {
                    $persona = $deRut ?? $deCorreo;
                }
            }

            if ($persona !== null) {
                if ($persona->anonimizada_en !== null) {
                    $errores[] = ['campo' => '', 'mensaje' => 'la persona fue anonimizada por una solicitud de supresión (Ley 21.719)'];
                } elseif ($persona->bloqueada_en !== null) {
                    $errores[] = ['campo' => '', 'mensaje' => 'la persona tiene el tratamiento de datos bloqueado (Ley 21.719)'];
                } else {
                    $avisos[] = 'Ya registrada: se actualizarán sus datos y su vínculo laboral.';
                }

                $licencia = $licencias->get($persona->id);
                if ($licencia !== null) {
                    $avisos[] = match ($licencia->estado) {
                        Licencia::ESTADO_ACTIVA     => 'Ya tiene licencia activa en este cupo: no se emitirá otra.',
                        Licencia::ESTADO_SUSPENDIDA => 'Tiene una licencia suspendida en este cupo: no se emitirá otra (reactívala en la ficha).',
                        default                     => 'Su licencia en este cupo fue revocada: no se emitirá otra.',
                    };
                }
            }

            $valida = $errores === [];
            $resultado[] = [
                'numero_fila'          => $f['numero'],
                'datos_crudos'         => $f['crudos'],
                'rut'                  => $f['rut'],
                'nombres'              => $f['nombres'],
                'apellidos'            => $f['apellidos'],
                'email'                => $f['email'],
                'telefono'             => $f['telefono'],
                'cargo'                => $f['cargo'],
                'area'                 => $f['area'],
                'nivel_jerarquico'     => $f['nivel_jerarquico'],
                'centro_costo'         => $f['centro_costo'],
                'fecha_inicio'         => $f['fecha_inicio'] ?? ($valida ? $fechaPorDefecto->toDateString() : null),
                'estado_validacion'    => $valida ? 'valida' : 'con_error',
                'errores'              => $valida ? null : $errores,
                'avisos'               => $avisos === [] ? null : $avisos,
                'persona_existente_id' => $persona?->id,
                'accion_persona'       => $valida ? ($persona ? 'actualizar' : 'crear') : null,
                'estado_proceso'       => $valida ? 'pendiente' : 'omitida',
                'necesita_licencia'    => $valida && $cupo !== null && ($persona === null || ! $licencias->has($persona->id)),
            ];
        }

        return $resultado;
    }

    /** @return array<string, mixed> datos normalizados + errores de formato */
    private function normalizar(array $fila): array
    {
        $d = $fila['datos'];
        $errores = [];
        $texto = fn (string $v, int $max = 255) => $v === '' ? null : mb_substr(preg_replace('/\s+/u', ' ', $v), 0, $max);

        foreach (LectorCsvNomina::OBLIGATORIAS as $campo) {
            if (trim($d[$campo]) === '') {
                $errores[] = ['campo' => $campo, 'mensaje' => 'es obligatorio'];
            }
        }

        $rut = null;
        if ($d['rut'] !== '') {
            $rut = Rut::normalizar($d['rut']);
            if (! preg_match('/^[0-9]{7,8}-[0-9K]$/', (string) $rut)) {
                $errores[] = ['campo' => 'rut', 'mensaje' => 'formato no válido (ej. 12.345.678-5)'];
                $rut = null;
            } elseif (! Rut::esValido($rut)) {
                $errores[] = ['campo' => 'rut', 'mensaje' => 'dígito verificador incorrecto'];
                $rut = null;
            }
        }

        $email = null;
        if ($d['email'] !== '') {
            $email = mb_strtolower(trim($d['email']));
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
                $errores[] = ['campo' => 'email', 'mensaje' => 'no es un correo válido'];
                $email = null;
            }
        }

        $telefono = null;
        if ($d['telefono'] !== '') {
            if (! preg_match('/^[0-9+()\s.-]{6,50}$/', $d['telefono'])) {
                $errores[] = ['campo' => 'telefono', 'mensaje' => 'no es un teléfono válido'];
            } else {
                $telefono = preg_replace('/\s+/', ' ', $d['telefono']);
            }
        }

        $nivel = null;
        if ($d['nivel_jerarquico'] !== '') {
            $nivel = strtr(mb_strtolower(trim($d['nivel_jerarquico'])), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
            $nivel = ['sub_gerencia' => 'subgerencia', 'sub gerencia' => 'subgerencia', 'jefe' => 'jefatura', 'gerente' => 'gerencia', 'supervision' => 'supervisor'][$nivel] ?? $nivel;
            if (! in_array($nivel, self::NIVELES, true)) {
                $errores[] = ['campo' => 'nivel_jerarquico', 'mensaje' => 'usa: ' . implode(', ', self::NIVELES)];
                $nivel = null;
            }
        }

        $fecha = null;
        if ($d['fecha_inicio'] !== '') {
            $fecha = $this->fecha($d['fecha_inicio']);
            if ($fecha === null) {
                $errores[] = ['campo' => 'fecha_inicio', 'mensaje' => 'usa AAAA-MM-DD o DD-MM-AAAA'];
            } elseif ($fecha > now()->local()->addYear()->toDateString()) {
                $errores[] = ['campo' => 'fecha_inicio', 'mensaje' => 'está demasiado en el futuro'];
                $fecha = null;
            }
        }

        return [
            'numero'           => $fila['numero'],
            'crudos'           => $fila['crudos'],
            'errores'          => $errores,
            'rut'              => $rut,
            'nombres'          => $texto($d['nombres']),
            'apellidos'        => $texto($d['apellidos']),
            'email'            => $email,
            'telefono'         => $telefono,
            'cargo'            => $texto($d['cargo']),
            'area'             => $texto($d['area']),
            'nivel_jerarquico' => $nivel,
            'centro_costo'     => $texto($d['centro_costo']),
            'fecha_inicio'     => $fecha,
        ];
    }

    /** AAAA-MM-DD o DD-MM-AAAA (también con «/»); fecha real del calendario. */
    private function fecha(string $valor): ?string
    {
        $valor = str_replace('/', '-', trim($valor));
        foreach (['Y-m-d', 'd-m-Y', 'j-n-Y'] as $formato) {
            try {
                $f = Carbon::createFromFormat('!' . $formato, $valor);
                if ($f !== false && $f->format($formato) === $valor) {
                    return $f->toDateString();
                }
            } catch (Throwable) {
                // probar el siguiente formato
            }
        }

        return null;
    }
}
