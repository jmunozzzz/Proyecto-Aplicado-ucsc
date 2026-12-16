<?php

/*
|--------------------------------------------------------------------------
| Matriz de permisos (pestaña «Permisos» de Equipo y permisos)
|--------------------------------------------------------------------------
| Qué puede hacer cada rol en cada módulo, para mostrarlo en el panel. El control real está en los
| gates (AppServiceProvider) y las rutas; la prueba EquipoTest comprueba que esta tabla coincida
| con los gates: si cambias un gate, actualiza aquí también.
|
|   ['modulo' => texto, 'gate' => gate que da acceso, 'roles' => [rol => texto o null (sin acceso)]]
*/

return [

    'roles' => [
        'administrador_nm' => 'Administrador',
        'facilitador'      => 'Facilitador',
        'rrhh'             => 'RRHH (Portal)',
    ],

    'matriz' => [
        ['modulo' => 'Personas / Alumnos', 'gate' => 'view-personas',
         'roles' => ['administrador_nm' => 'Consulta', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Reuniones', 'gate' => 'manage-reuniones',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Empresas', 'gate' => 'manage-empresas',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Programas / Cursos (consulta)', 'gate' => 'view-programas',
         'roles' => ['administrador_nm' => 'Consulta', 'facilitador' => 'Consulta', 'rrhh' => null]],
        ['modulo' => 'Programas / Cursos (editar y sincronizar)', 'gate' => 'manage-programas',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Cohortes', 'gate' => 'manage-cohortes',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Inscripciones', 'gate' => 'manage-inscripciones',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Gestión de accesos', 'gate' => 'manage-accesos',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Evaluaciones EC', 'gate' => 'view-personas',
         'roles' => ['administrador_nm' => 'Consulta', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Ventas e ingresos', 'gate' => 'view-ventas',
         'roles' => ['administrador_nm' => 'Consulta', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Reglas automáticas', 'gate' => 'manage-reglas',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Privacidad y datos', 'gate' => 'manage-privacidad',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Historial de actividad', 'gate' => 'view-actividad',
         'roles' => ['administrador_nm' => 'Consulta', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Equipo y permisos', 'gate' => 'manage-equipo',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Pagos y cobros de contratos', 'gate' => 'manage-pagos',
         'roles' => ['administrador_nm' => 'Gestiona', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Configuración (estado del sistema)', 'gate' => 'view-configuracion',
         'roles' => ['administrador_nm' => 'Consulta', 'facilitador' => null, 'rrhh' => null]],
        ['modulo' => 'Portal de RRHH (solo su empresa)', 'gate' => null,
         'roles' => ['administrador_nm' => null, 'facilitador' => null, 'rrhh' => 'Consulta']],
    ],

];
