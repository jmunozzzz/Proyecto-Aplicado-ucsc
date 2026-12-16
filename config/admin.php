<?php

/*
|--------------------------------------------------------------------------
| Navegación del área administrativa
|--------------------------------------------------------------------------
| - 'route'  : nombre de la ruta real. Si es null o la ruta no existe, el
|              módulo se muestra deshabilitado con la etiqueta "Próximamente".
| - 'active' : patrón(es) de routeIs() que marcan el módulo como activo
|              (incluye páginas de detalle/edición, p. ej. 'personas.*').
| - 'icon'   : nombre de icono del componente <x-icon> (Heroicons outline).
|
| - 'can'    : (opcional) gate requerido para mostrar el ítem. Solo afecta lo
|              visible: el control real se aplica en las rutas (routes/web.php).
*/

return [

    'navigation' => [
        [
            'title' => 'Principal',
            'items' => [
                ['label' => 'Inicio', 'icon' => 'home', 'route' => 'dashboard', 'active' => 'dashboard',
                 'description' => 'Resumen y accesos rápidos del panel.'],
            ],
        ],
        [
            'title' => 'Gestión académica',
            'items' => [
                ['label' => 'Personas / Alumnos', 'icon' => 'users', 'route' => 'personas.index', 'active' => 'personas.*',
                 'description' => 'Directorio de contactos, leads y participantes.',
                 'can' => 'view-personas'],
                ['label' => 'Reuniones', 'icon' => 'calendar', 'route' => 'reuniones.index', 'active' => 'reuniones.*',
                 'description' => 'Solicitudes de la landing, reservas en Calendly y seguimiento comercial.',
                 'can' => 'manage-reuniones'],
                ['label' => 'Empresas', 'icon' => 'building-office', 'route' => 'empresas.index', 'active' => 'empresas.*',
                 'description' => 'Clientes y prospectos: datos de la empresa, rubro, tamaño y personas vinculadas.',
                 'can' => 'manage-empresas'],
                ['label' => 'Programas / Cursos', 'icon' => 'academic-cap',    'route' => 'programas.index', 'active' => 'programas.*',
                 'description' => 'Catálogo de cursos sincronizados desde Systeme.io y ficha académica local.',
                 'can' => 'view-programas'],
                ['label' => 'Cohortes',           'icon' => 'user-group',      'route' => 'cohortes.index', 'active' => 'cohortes.*',
                 'description' => 'Ediciones de cada programa: fechas, cupos, participantes, avance y datos SENCE.',
                 'can' => 'manage-cohortes'],
                ['label' => 'Inscripciones',      'icon' => 'clipboard-list',  'route' => 'inscripciones.index', 'active' => 'inscripciones.*',
                 'description' => 'Bandeja de inscripciones sincronizadas desde Systeme.io y estado de vinculación local.',
                 'can' => 'manage-inscripciones'],
                ['label' => 'Gestión de accesos', 'icon' => 'key',             'route' => 'accesos.index', 'active' => 'accesos.*',
                 'description' => 'Quién tiene acceso a cada curso, por qué vía (directo o licencia de empresa) y qué requiere atención.',
                 'can' => 'manage-accesos'],
                ['label' => 'Evaluaciones EC', 'icon' => 'chart-bar', 'route' => 'evaluaciones-ec.panel', 'active' => 'evaluaciones-ec.*',
                 'description' => 'Panel ejecutivo de los quizzes y del Test de Liderazgo (solo agregados) y su sincronización con la planilla de Google.',
                 'can' => 'view-personas'],
            ],
        ],
        [
            'title' => 'Finanzas',
            'items' => [
                ['label' => 'Ventas e ingresos', 'icon' => 'chart-bar',   'route' => 'ventas.index', 'active' => 'ventas.*',
                 'description' => 'Pagos aprobados e importe cobrado por moneda.',
                 'can' => 'view-ventas'],
                ['label' => 'Pagos',             'icon' => 'credit-card', 'route' => 'pagos.index', 'active' => 'pagos.*',
                 'description' => 'Todos los pagos, cobros de contratos con empresas y saldos por cobrar.',
                 'can' => 'manage-pagos'],
            ],
        ],
        [
            'title' => 'Administración',
            'items' => [
                ['label' => 'Equipo y permisos', 'icon' => 'shield-check', 'route' => 'equipo.index', 'active' => 'equipo.*',
                 'description' => 'Cuentas del equipo interno: invitar, cambiar el rol, desactivar y qué puede hacer cada rol.',
                 'can' => 'manage-equipo'],
                ['label' => 'Reglas automáticas', 'icon' => 'arrow-path', 'route' => 'reglas.index', 'active' => 'reglas.*',
                 'description' => 'Acciones automáticas cuando Systeme.io agrega o quita una etiqueta a un contacto.',
                 'can' => 'manage-reglas'],
                ['label' => 'Privacidad y datos', 'icon' => 'lock', 'route' => 'privacidad.solicitudes.index', 'active' => 'privacidad.*',
                 'description' => 'Solicitudes de derechos (Ley 21.719): acceso, rectificación, supresión, oposición, portabilidad y bloqueo.',
                 'can' => 'manage-privacidad'],
                ['label' => 'Historial de actividad', 'icon' => 'clock', 'route' => 'actividad.index', 'active' => 'actividad.*',
                 'description' => 'Quién hizo qué y cuándo: ingresos al panel, cambios, exportaciones y acciones automáticas.',
                 'can' => 'view-actividad'],
                ['label' => 'Configuración',          'icon' => 'cog',          'route' => 'configuracion.index', 'active' => 'configuracion.*',
                 'description' => 'Estado de las integraciones, tareas programadas, colas y correo.',
                 'can' => 'view-configuracion'],
            ],
        ],
    ],

];
