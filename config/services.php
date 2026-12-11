<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

        'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'systeme' => [
        'webhook_token' => env('SYSTEME_WEBHOOK_TOKEN'),
        'api_key' => env('SYSTEME_API_KEY'),
        // Cursos aceptados por /webhooks/systeme (vacío = cualquier programa con id_systeme_curso)
        'webhook_cursos' => array_values(array_filter(array_map('trim', explode(',', (string) env('SYSTEME_WEBHOOK_CURSOS', ''))))),
        // Restringir /webhooks/systeme a las IPs de origen documentadas por Systeme.io (no usar detrás de ngrok)
        'webhook_validar_ip' => (bool) env('SYSTEME_WEBHOOK_VALIDAR_IP', false),
        'webhook_ips' => ['185.236.142.1', '185.236.142.2', '185.236.142.3'],

        // Webhooks de desarrolladores (POST /webhooks/systeme/eventos): secreto con que Systeme.io firma
        'eventos_secret' => env('SYSTEME_WEBHOOK_SECRET'),
        // Versión de esquema por evento al registrar el webhook. La API exige la 2 en las ventas
        // (respuesta 422 del 2026-11-25); la documentación no publica una tabla de versiones, así que si
        // Systeme.io pide otra, systeme:registrar-webhook la ajusta y reintenta.
        'webhook_versiones' => [
            'CONTACT_TAG_ADDED'   => 1,
            'CONTACT_TAG_REMOVED' => 1,
            'SALE_NEW'            => 2,
            'SALE_CANCELED'       => 2,
        ],
        // Ventas: pricePlan.amount viene en la unidad mínima de la moneda (convención de Stripe; validar con
        // la primera venta real). En las monedas sin decimales se toma tal cual; en el resto se divide por el divisor.
        'ventas_monedas_sin_decimales' => ['CLP', 'JPY', 'KRW', 'PYG', 'VND', 'XAF', 'XOF'],
        'ventas_divisor' => (int) env('SYSTEME_VENTAS_DIVISOR', 100),
    ],

    // Evaluaciones de Evolución Consciente (Google Forms + Apps Script + Gemini). App NM solo LEE
    // el resumen que publica la función doGet del Apps Script (docs/apps-script/app-nm-doget.gs);
    // la aprobación sigue siendo de Jorge en la planilla. El token es el mismo que APP_NM_TOKEN en
    // las Propiedades del script (php artisan ec:generar-token).
    'evaluaciones_ec' => [
        'url'     => env('EC_APPS_SCRIPT_URL'),
        'token'   => env('EC_APPS_SCRIPT_TOKEN'),
        'timeout' => (int) env('EC_APPS_SCRIPT_TIMEOUT', 60),
    ],

    // Agendamiento de reuniones con Jorge Vargas (Calendly conectado a su Google Calendar).
    'calendly' => [
        // Enlace público del tipo de evento de 45 minutos (p. ej. https://calendly.com/usuario/reunion-estrategica)
        'event_url' => env('CALENDLY_EVENT_URL'),
        // Token de acceso personal (Developer tools). Se usa para verificar la cuenta, registrar el webhook y cancelar.
        'token' => env('CALENDLY_PERSONAL_ACCESS_TOKEN'),
        // Clave con la que Calendly firma los webhooks (la que se envía como signing_key al crear la suscripción)
        'webhook_signing_key' => env('CALENDLY_WEBHOOK_SIGNING_KEY'),
        // Tolerancia de la marca de tiempo de la firma, en segundos (ejemplos oficiales: 3 minutos)
        'webhook_tolerance' => (int) env('CALENDLY_WEBHOOK_TOLERANCE', 180),
        // Zona horaria en que se muestran las reuniones en el panel y la landing
        'timezone' => env('CALENDLY_TIMEZONE', 'America/Santiago'),
        'duration_minutes' => (int) env('CALENDLY_DURATION_MINUTES', 45),
        'api_base' => 'https://api.calendly.com',
    ],

];