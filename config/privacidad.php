<?php

/*
|--------------------------------------------------------------------------
| Protección de datos personales — Ley 21.719
|--------------------------------------------------------------------------
|
| ⚠ BORRADOR PENDIENTE DE VALIDACIÓN LEGAL.
| Los plazos, los textos y las versiones de este archivo los debe revisar y aprobar el
| área legal antes de salir a producción. La aplicación muestra el estado «borrador» en
| pantalla mientras `estado` no sea «aprobado».
|
| Cómo publicar una versión nueva de un texto:
|   1. Copiar el bloque de la versión vigente, cambiar `version` (p. ej. «2027-01») y el texto.
|   2. Cambiar `estado` a «aprobado» y completar `aprobado_por` y `aprobado_en`.
|   3. Ejecutar `php artisan config:clear`.
| Cada consentimiento registrado guarda la versión y el texto exacto que la persona aceptó
| (tabla `consentimiento`), así que cambiar este archivo no altera lo ya aceptado.
|
*/

return [

    // Responsable del tratamiento y canal para ejercer derechos (se muestra en los textos)
    'responsable' => [
        'nombre'         => env('PRIVACIDAD_RESPONSABLE_NOMBRE', 'NeuroManagement Chile'),
        'rut'            => env('PRIVACIDAD_RESPONSABLE_RUT', '[RUT por completar]'),
        'domicilio'      => env('PRIVACIDAD_RESPONSABLE_DOMICILIO', '[Domicilio por completar]'),
        'correo_derechos' => env('PRIVACIDAD_CORREO_DERECHOS', 'jorgevargas@neuromanagementchile.cl'),
    ],

    /*
    | Plazos para responder solicitudes de derechos (acceso, rectificación, supresión, oposición,
    | portabilidad y bloqueo). Borrador: 30 días corridos desde la recepción, prorrogables por
    | una sola vez por igual período, con justificación. Confirmar con el área legal.
    */
    'plazos' => [
        'respuesta_dias'      => (int) env('PRIVACIDAD_PLAZO_DIAS', 30),
        'prorroga_dias'       => (int) env('PRIVACIDAD_PRORROGA_DIAS', 30),
        'tipo_dias'           => 'corridos',
        // Se marca «por vencer» cuando faltan estos días o menos
        'aviso_por_vencer_dias' => 5,
    ],

    // Tipos de solicitud (valores del CHECK de solicitud_datos.tipo)
    'tipos_solicitud' => [
        'acceso'        => ['label' => 'Acceso',        'descripcion' => 'Saber qué datos se tratan, para qué, de dónde vienen y a quién se comunican.'],
        'rectificacion' => ['label' => 'Rectificación', 'descripcion' => 'Corregir datos inexactos o incompletos.'],
        'eliminacion'   => ['label' => 'Supresión',     'descripcion' => 'Eliminar los datos personales (se anonimizan para conservar las métricas agregadas).'],
        'oposicion'     => ['label' => 'Oposición',     'descripcion' => 'Oponerse a un tratamiento específico (por ejemplo, comunicaciones comerciales).'],
        'portabilidad'  => ['label' => 'Portabilidad',  'descripcion' => 'Recibir sus datos en un formato estructurado y de uso común (JSON).'],
        'bloqueo'       => ['label' => 'Bloqueo',       'descripcion' => 'Suspender temporalmente el tratamiento mientras se resuelve otra solicitud.'],
        'otra'          => ['label' => 'Otra',          'descripcion' => 'Consultas o reclamos que no calzan en las categorías anteriores.'],
    ],

    // Canales de recepción (valores del CHECK de solicitud_datos.canal)
    'canales' => [
        'correo'          => 'Correo electrónico',
        'formulario_web'  => 'Formulario web',
        'presencial'      => 'Presencial',
        'telefono'        => 'Teléfono',
        'carta'           => 'Carta',
        'empresa_cliente' => 'A través de la empresa cliente',
        'otro'            => 'Otro',
    ],

    // Métodos aceptados para verificar la identidad del titular antes de actuar
    'metodos_verificacion' => [
        'Correo registrado: respuesta desde la misma dirección',
        'Cédula de identidad exhibida o copia verificada',
        'Validación por la empresa cliente (encargo B2B)',
        'Clave Única / firma electrónica',
    ],

    // Anonimización (supresión): valores que reemplazan los datos identificatorios
    'anonimizacion' => [
        'texto'          => 'Anonimizado',
        'dominio_correo' => 'anonimizado.invalid', // dominio reservado: nunca recibe correo
        // Palabra que se debe escribir para confirmar
        'palabra_confirmacion' => 'ANONIMIZAR',
    ],

    /*
    |--------------------------------------------------------------------------
    | Textos legales (BORRADORES)
    |--------------------------------------------------------------------------
    | Marcadores disponibles: {responsable}, {rut_responsable}, {correo_derechos}, {empresa},
    | {plazo_dias}. La aplicación los reemplaza al mostrar y al registrar el texto aceptado.
    */
    'textos' => [

        // Alumnos que se inscriben por su cuenta: base legal «consentimiento»
        'consentimiento_individual' => [
            'version'      => 'borrador-2026-11',
            'estado'       => 'borrador', // borrador | aprobado
            'aprobado_por' => null,
            'aprobado_en'  => null,
            'base_legal'   => 'consentimiento',
            'finalidad'    => 'formacion_y_comunicaciones',
            'titulo'       => 'Consentimiento para el tratamiento de datos personales',
            'texto'        => <<<'TXT'
[BORRADOR — PENDIENTE DE VALIDACIÓN LEGAL]

Autorizo a {responsable} (RUT {rut_responsable}) a tratar mis datos personales (nombre, correo,
teléfono, datos laborales y mi avance, asistencia y calificaciones en los programas) con las
siguientes finalidades:
1. Gestionar mi inscripción, acceso a la plataforma de cursos (Systeme.io) y certificación.
2. Registrar mi avance, asistencia y resultados de evaluación.
3. Enviarme información sobre los programas en que participo.

Mis datos se almacenan en la plataforma administrativa de {responsable} y en Systeme.io
(proveedor de la plataforma de cursos), y no se comunican a otros terceros sin mi autorización,
salvo obligación legal.

Puedo ejercer en cualquier momento mis derechos de acceso, rectificación, supresión, oposición,
portabilidad y bloqueo escribiendo a {correo_derechos}. Se responderá dentro de {plazo_dias} días
corridos. Puedo revocar este consentimiento sin efecto retroactivo.
TXT,
        ],

        // Colaboradores cargados por su empleador (nóminas B2B): base legal «encargo_empresa».
        // La empresa cliente es la responsable; NeuroManagement trata los datos por su encargo.
        'encargo_empresa' => [
            'version'      => 'borrador-2026-11',
            'estado'       => 'borrador',
            'aprobado_por' => null,
            'aprobado_en'  => null,
            'base_legal'   => 'encargo_empresa',
            'finalidad'    => 'capacitacion_encargada_por_empresa',
            'titulo'       => 'Declaración de encargo de tratamiento de datos (carga de nómina)',
            'texto'        => <<<'TXT'
[BORRADOR — PENDIENTE DE VALIDACIÓN LEGAL]

{empresa}, en su calidad de responsable del tratamiento de los datos personales de sus
colaboradores, declara que:
1. Encarga a {responsable} (RUT {rut_responsable}) el tratamiento de los datos de la nómina
   adjunta con la única finalidad de inscribir a los colaboradores en los programas de
   capacitación contratados, gestionar su acceso a la plataforma de cursos, y reportar a la
   empresa su avance, asistencia, calificaciones y certificación.
2. Cuenta con una base de licitud para comunicar estos datos (relación laboral y/o
   consentimiento de los colaboradores) y les ha informado de este tratamiento.
3. Los datos entregados son exactos y se limitan a los necesarios (nombre, RUT, correo,
   cargo, área y datos de contacto laboral).
4. {responsable} no usará los datos para fines propios, aplicará medidas de seguridad, no los
   comunicará a terceros distintos de sus proveedores tecnológicos (Systeme.io) y los
   suprimirá o devolverá al término del servicio, salvo obligación legal de conservarlos.
5. Las solicitudes de derechos de los colaboradores que reciba {responsable} se informarán a
   la empresa y se responderán dentro de {plazo_dias} días corridos.
TXT,
        ],
    ],
];
