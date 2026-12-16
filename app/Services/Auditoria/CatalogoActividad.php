<?php

namespace App\Services\Auditoria;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * Traduce los registros técnicos de `auditoria_acceso` (acción + recurso) a texto para el Historial de
 * actividad: qué se hizo, en qué módulo y adónde lleva el enlace del registro afectado.
 *
 * Un recurso nuevo que no esté aquí se muestra igual, con el verbo de su acción y su nombre técnico.
 */
class CatalogoActividad
{
    /** Módulo → [etiqueta, raíces de recurso]. Una raíz cubre «raiz» y «raiz.lo_que_sea». */
    public const MODULOS = [
        'sesiones'      => ['Sesiones', ['sesion']],
        'empresas'      => ['Empresas', ['empresa', 'cupo_contrato', 'licencia', 'carga_nomina', 'reporte_programado']],
        'portal'        => ['Portal de RRHH', ['portal']],
        'programas'     => ['Programas y cuestionarios', ['programa', 'cuestionario']],
        'cohortes'      => ['Cohortes', ['cohorte']],
        'inscripciones' => ['Inscripciones', ['inscripcion_systeme']],
        'accesos'       => ['Gestión de accesos', ['acceso', 'operacion_systeme']],
        'reuniones'     => ['Reuniones', ['reunion']],
        'evaluaciones'  => ['Evaluaciones EC', ['evaluaciones_ec']],
        'ventas'        => ['Ventas', ['venta']],
        'reglas'        => ['Reglas automáticas', ['regla_automatica']],
        'equipo'        => ['Equipo y permisos', ['equipo']],
        'privacidad'    => ['Privacidad y datos', ['solicitud_datos', 'persona']],
        'actividad'     => ['Historial de actividad', ['actividad']],
        'configuracion' => ['Configuración', ['configuracion']],
        'pagos'         => ['Pagos', ['pago']],
    ];

    /** Tipos para el filtro: las cinco acciones de la auditoría y las sesiones (ingresos y salidas). */
    public const TIPOS = [
        'sesion'       => 'Sesiones',
        'consulta'     => 'Consultas',
        'creacion'     => 'Creaciones',
        'modificacion' => 'Modificaciones',
        'eliminacion'  => 'Eliminaciones',
        'exportacion'  => 'Exportaciones',
    ];

    private const VERBOS = [
        'consulta'     => 'Consultó',
        'creacion'     => 'Creó',
        'modificacion' => 'Modificó',
        'eliminacion'  => 'Eliminó',
        'exportacion'  => 'Exportó',
    ];

    /** Texto completo: por «accion recurso» o, si da igual la acción, por recurso. */
    private const TEXTOS = [
        'sesion.ingreso'                      => 'Ingresó al panel',
        'sesion.salida'                       => 'Cerró sesión',
        'sesion.ingreso_fallido'              => 'Intento de ingreso fallido',
        'configuracion.correo_prueba'         => 'Envió un correo de prueba',
        'pago.registro'                       => 'Registró un pago de un contrato',
        'pago.anulacion'                      => 'Anuló un pago',
        'sesion.restablecimiento_solicitado'  => 'Se pidió restablecer una contraseña',
        'sesion.restablecimiento'             => 'Restableció su contraseña',
        'equipo.invitacion'                   => 'Invitó a una persona al equipo',
        'equipo.reenvio'                      => 'Reenvió una invitación al equipo',
        'equipo.rol'                          => 'Cambió el rol de una cuenta del equipo',
        'equipo.desactivacion'                => 'Desactivó una cuenta del equipo',
        'equipo.reactivacion'                 => 'Reactivó una cuenta del equipo',
        'equipo.restablecimiento'             => 'Envió un enlace para restablecer la contraseña',
        'equipo.activacion'                   => 'Activó su cuenta del equipo',
        'portal.ingreso'                      => 'Ingresó al Portal de RRHH',
        'portal.activacion'                   => 'Activó su cuenta del Portal de RRHH',
        'portal.retiro'                       => 'Quitó el acceso al Portal de RRHH',
        'persona.rectificacion'               => 'Rectificó datos de una persona',
        'persona.bloqueo'                     => 'Bloqueó el tratamiento de datos de una persona',
        'persona.desbloqueo'                  => 'Desbloqueó el tratamiento de datos de una persona',
        'persona.anonimizacion'               => 'Anonimizó a una persona',
        'carga_nomina.proceso'                => 'Procesó una carga de nómina',
        'carga_nomina.descarte'               => 'Descartó una carga de nómina',
        'carga_nomina.confirmacion'           => 'Confirmó una carga de nómina',
        'reporte_programado.envio'            => 'Envió un reporte programado',
        'programa.sincronizacion'             => 'Sincronizó los programas con Systeme.io',
        'cuestionario.publicacion'            => 'Publicó un cuestionario',
        'cuestionario.despublicacion'         => 'Despublicó un cuestionario',
        'cuestionario.pregunta.orden'         => 'Cambió el orden de una pregunta',
        'cuestionario.enlace'                 => 'Envió enlaces de un cuestionario',
        'cuestionario.enlace.completaron'     => 'Envió el enlace a quienes completaron el módulo',
        'cuestionario.intento.habilitacion'   => 'Habilitó un nuevo intento de cuestionario',
        'cuestionario.intento.reenvio'        => 'Reenvió el enlace de un intento',
        'inscripcion_systeme.sincronizacion'  => 'Sincronizó las inscripciones con Systeme.io',
        'inscripcion_systeme.importacion'     => 'Importó alumnos pendientes desde Systeme.io',
        'operacion_systeme.reintento'         => 'Reintentó una operación de Systeme.io',
        'operacion_systeme.cancelacion'       => 'Canceló una operación de Systeme.io',
        'creacion acceso.directo'             => 'Dio un acceso directo a un curso',
        'modificacion acceso.directo'         => 'Quitó un acceso directo a un curso',
        'regla_automatica.prueba'             => 'Probó una regla automática',
        'regla_automatica.ejecucion'          => 'Se ejecutó una regla automática',
        'regla_automatica.estado'             => 'Activó o pausó una regla automática',
        'evaluaciones_ec.sincronizacion'      => 'Sincronizó las evaluaciones EC con la planilla',
        'evaluaciones_ec.empresa_planilla'    => 'Asoció empresas de la planilla EC',
        'venta.systeme.anulacion'             => 'Anuló una venta de Systeme.io',
        'creacion venta.systeme'              => 'Registró una venta de Systeme.io',
        'reunion.seguimiento'                 => 'Actualizó el seguimiento de una reunión',
        'creacion reunion.persona'            => 'Creó una persona desde una reunión',
        'modificacion reunion.persona'        => 'Vinculó una persona a una reunión',
        'reunion.reserva'                     => 'Vinculó una reserva de Calendly a una reunión',
        'reunion.cancelacion'                 => 'Canceló una reunión',
    ];

    /** Objeto para «verbo + objeto» cuando no hay texto completo. */
    private const OBJETOS = [
        'empresa'                       => 'una empresa',
        'empresa.listado'               => 'el listado de empresas',
        'empresa.systeme'               => 'la vinculación de una empresa con Systeme.io',
        'empresa.contacto'              => 'un contacto de empresa',
        'empresa.indicador'             => 'un indicador de empresa',
        'empresa.oportunidad'           => 'una oportunidad comercial',
        'empresa.vinculo_laboral'       => 'un vínculo laboral con una empresa',
        'cupo_contrato'                 => 'un cupo de contrato',
        'licencia'                      => 'una licencia',
        'carga_nomina'                  => 'una carga de nómina',
        'carga_nomina.errores'          => 'los errores de una carga de nómina',
        'reporte_programado'            => 'un reporte programado',
        'programa'                      => 'la ficha de un programa',
        'cuestionario'                  => 'un cuestionario',
        'cuestionario.pregunta'         => 'una pregunta de cuestionario',
        'cohorte'                       => 'una cohorte',
        'cohorte.estado'                => 'el estado de una cohorte',
        'acceso.historial'              => 'el historial de accesos',
        'regla_automatica'              => 'una regla automática',
        'solicitud_datos'               => 'una solicitud de datos personales',
        'solicitud_datos.responsable'   => 'el responsable de una solicitud de datos',
        'solicitud_datos.identidad'     => 'la verificación de identidad de una solicitud',
        'solicitud_datos.prorroga'      => 'la prórroga de una solicitud de datos',
        'solicitud_datos.respuesta'     => 'la respuesta de una solicitud de datos',
        'persona.paquete_datos'         => 'el paquete de datos de una persona',
        'portal.resumen'                => 'el resumen del Portal de RRHH',
        'portal.colaboradores'          => 'los colaboradores en el Portal de RRHH',
        'portal.evaluaciones_ec'        => 'las evaluaciones EC en el Portal de RRHH',
        'portal.invitacion'             => 'una invitación al Portal de RRHH',
        'actividad.historial'           => 'el historial de actividad',
        'pago.listado'                  => 'el listado de pagos',
    ];

    public function texto(string $accion, string $recurso): string
    {
        return self::TEXTOS[$accion . ' ' . $recurso]
            ?? self::TEXTOS[$recurso]
            ?? (self::VERBOS[$accion] ?? Str::ucfirst($accion)) . ' ' . (self::OBJETOS[$recurso] ?? str_replace(['.', '_'], [' · ', ' '], $recurso));
    }

    public function tipo(string $accion, string $recurso): string
    {
        return $this->raizEn($recurso, ['sesion']) ? 'sesion' : $accion;
    }

    public function modulo(string $recurso): ?string
    {
        foreach (self::MODULOS as [$etiqueta, $raices]) {
            if ($this->raizEn($recurso, $raices)) {
                return $etiqueta;
            }
        }

        return null;
    }

    /** Enlace al registro afectado, cuando se puede abrir en el panel. */
    public function enlace(string $recurso, ?string $registroId, ?int $empresaId): ?string
    {
        $id = $registroId !== null && ctype_digit($registroId) ? (int) $registroId : null;

        $destino = match (true) {
            $recurso === 'empresa' && $id !== null                 => ['empresas.show', $id],
            $this->raizEn($recurso, ['equipo']) && $id !== null    => ['equipo.show', $id],
            $this->raizEn($recurso, ['pago']) && $id !== null      => ['pagos.show', $id],
            $this->raizEn($recurso, ['persona']) && $id !== null   => ['personas.show', $id],
            $this->raizEn($recurso, ['cohorte']) && $id !== null   => ['cohortes.show', $id],
            $recurso === 'programa' && $id !== null                => ['programas.show', $id],
            $this->raizEn($recurso, ['regla_automatica']) && $recurso !== 'regla_automatica.ejecucion' && $id !== null => ['reglas.edit', $id],
            $this->raizEn($recurso, ['solicitud_datos']) && $id !== null => ['privacidad.solicitudes.show', $id],
            $this->raizEn($recurso, ['reunion']) && $registroId !== null && Str::isUuid($registroId) => ['reuniones.show', $registroId],
            $empresaId !== null && $this->raizEn($recurso, self::MODULOS['empresas'][1]) => ['empresas.show', $empresaId],
            default => null,
        };

        if ($destino === null || ! Route::has($destino[0])) {
            return null;
        }

        try {
            return route($destino[0], $destino[1]);
        } catch (Throwable) {
            return null;
        }
    }

    /** Raíces de recurso de un módulo (para filtrar en SQL). @return list<string> */
    public function raices(string $modulo): array
    {
        return self::MODULOS[$modulo][1] ?? [];
    }

    /** @param  list<string>  $raices */
    private function raizEn(string $recurso, array $raices): bool
    {
        foreach ($raices as $raiz) {
            if ($recurso === $raiz || str_starts_with($recurso, $raiz . '.')) {
                return true;
            }
        }

        return false;
    }
}
