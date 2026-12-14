<?php

/*
|--------------------------------------------------------------------------
| Historial de actividad: acciones del panel que se registran por ruta
|--------------------------------------------------------------------------
| El middleware RegistrarActividad deja en `auditoria_acceso` cada petición POST/PATCH/PUT/DELETE
| exitosa de estas rutas (las que fallan por validación o permisos no se registran).
|
|   'nombre.de.ruta' => [accion, recurso, parámetro del registro (opcional)]
|
| - accion: consulta | creacion | modificacion | eliminacion | exportacion
| - registro: parámetro de la ruta con el registro afectado. Sin él, el primer registro creado
|   durante la petición (p. ej. la empresa nueva) o ninguno.
| - Si la ruta tiene {empresa}, la fila queda asociada a esa empresa.
|
| Las rutas cuyo servicio ya audita por su cuenta (accesos, cohortes, licencias, nóminas, reglas,
| privacidad, portal) NO van aquí, para no registrar dos veces lo mismo.
*/

return [

    'rutas' => [
        // Empresas
        'empresas.store'                 => ['creacion', 'empresa'],
        'empresas.update'                => ['modificacion', 'empresa', 'empresa'],
        'empresas.destroy'               => ['eliminacion', 'empresa', 'empresa'],
        'empresas.contactos.store'       => ['creacion', 'empresa.contacto'],
        'empresas.contactos.update'      => ['modificacion', 'empresa.contacto', 'contacto'],
        'empresas.indicadores.store'     => ['creacion', 'empresa.indicador'],
        'empresas.indicadores.update'    => ['modificacion', 'empresa.indicador', 'indicador'],
        'empresas.indicadores.destroy'   => ['eliminacion', 'empresa.indicador', 'indicador'],
        'empresas.oportunidades.store'   => ['creacion', 'empresa.oportunidad'],
        'empresas.oportunidades.update'  => ['modificacion', 'empresa.oportunidad', 'oportunidad'],
        'empresas.personas.store'        => ['creacion', 'empresa.vinculo_laboral'],
        'empresas.personas.update'       => ['modificacion', 'empresa.vinculo_laboral', 'vinculo'],
        'empresas.reportes.store'        => ['creacion', 'reporte_programado'],
        'empresas.reportes.update'       => ['modificacion', 'reporte_programado', 'reporte'],
        'empresas.reportes.destroy'      => ['eliminacion', 'reporte_programado', 'reporte'],

        // Programas y cuestionarios
        'programas.sync'                              => ['modificacion', 'programa.sincronizacion'],
        'programas.update'                            => ['modificacion', 'programa', 'programa'],
        'programas.cuestionario.store'                => ['creacion', 'cuestionario', 'modulo'],
        'programas.cuestionario.update'               => ['modificacion', 'cuestionario', 'modulo'],
        'programas.cuestionario.publicar'             => ['modificacion', 'cuestionario.publicacion', 'modulo'],
        'programas.cuestionario.despublicar'          => ['modificacion', 'cuestionario.despublicacion', 'modulo'],
        'programas.cuestionario.preguntas.store'      => ['creacion', 'cuestionario.pregunta'],
        'programas.cuestionario.preguntas.update'     => ['modificacion', 'cuestionario.pregunta', 'pregunta'],
        'programas.cuestionario.preguntas.mover'      => ['modificacion', 'cuestionario.pregunta.orden', 'pregunta'],
        'programas.cuestionario.preguntas.destroy'    => ['eliminacion', 'cuestionario.pregunta', 'pregunta'],
        'programas.cuestionario.enlaces.enviar'       => ['creacion', 'cuestionario.enlace', 'modulo'],
        'programas.cuestionario.enlaces.completaron'  => ['creacion', 'cuestionario.enlace.completaron', 'modulo'],
        'programas.cuestionario.intentos.habilitar'   => ['modificacion', 'cuestionario.intento.habilitacion', 'intento'],
        'programas.cuestionario.intentos.reenviar'    => ['modificacion', 'cuestionario.intento.reenvio', 'intento'],

        // Sincronizaciones manuales
        'inscripciones.sync'             => ['modificacion', 'inscripcion_systeme.sincronizacion'],
        'inscripciones.import-alumnos'   => ['creacion', 'inscripcion_systeme.importacion'],
        'evaluaciones-ec.sincronizar'    => ['modificacion', 'evaluaciones_ec.sincronizacion'],

        // Reuniones
        'reuniones.seguimiento'          => ['modificacion', 'reunion.seguimiento', 'solicitud'],
        'reuniones.persona.crear'        => ['creacion', 'reunion.persona', 'solicitud'],
        'reuniones.persona.vincular'     => ['modificacion', 'reunion.persona', 'solicitud'],
        'reuniones.reserva.vincular'     => ['modificacion', 'reunion.reserva', 'solicitud'],
        'reuniones.cancelar'             => ['modificacion', 'reunion.cancelacion', 'reunion'],
    ],

    /** Columnas que nunca se listan entre los campos cambiados (marcas de tiempo y secretos). */
    'campos_ignorados' => [
        'created_at', 'updated_at', 'creado_en', 'creada_en', 'actualizado_en', 'actualizada_en',
        'password', 'remember_token', 'token', 'token_hash',
    ],

];
