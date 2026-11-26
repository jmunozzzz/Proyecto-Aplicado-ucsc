<?php

/*
|--------------------------------------------------------------------------
| Landing pública — datos compartidos entre secciones
|--------------------------------------------------------------------------
| Clientes: solo empresas que autorizaron el uso de su logo. Archivos en public/images/clientes/,
| PNG transparente monocromo navy (derivado del logo entregado: misma forma, solo cambia el color)
| para que la franja y la grilla se vean uniformes. 'alto' equilibra el peso visual de cada forma.
*/

return [
    'clientes' => [
        ['nombre' => 'Grupo Tate',        'archivo' => 'grupo-tate.png',       'alto' => 'h-11'],
        ['nombre' => 'Grupo Meneghello',  'archivo' => 'grupo-meneghello.png', 'alto' => 'h-7'],
        ['nombre' => 'Luis María & Cía.', 'archivo' => 'luis-maria-cia.png',   'alto' => 'h-14'],
        ['nombre' => 'Rapallo',           'archivo' => 'rapallo.png',          'alto' => 'h-8'],
        ['nombre' => 'SONNE, Centro Médico y Terapéutico Infanto Juvenil', 'archivo' => 'sonne.png', 'alto' => 'h-11'],
    ],

    /*
    | Curso online a la venta en Systeme.io (sección «curso» de la landing).
    | url_compra: página de venta o de pago (order form) del curso en Systeme.io. Debe ser https.
    |             Sin URL válida, el botón de compra no se muestra y la sección deriva al formulario de contacto.
    | precio:     texto libre opcional tal como se quiere mostrar (p. ej. "$290.000 CLP"); vacío = no se muestra.
    */
    'curso' => [
        'nombre'     => 'Evolución Consciente',
        'url_compra' => env('SYSTEME_URL_COMPRA'),
        'precio'     => env('SYSTEME_PRECIO_TEXTO'),
    ],
];
