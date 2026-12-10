<?php

return [
    // Emails que pasan a ser administradores al iniciar sesión (separados por comas).
    'admins' => array_values(array_filter(array_map(
        fn ($e) => mb_strtolower(trim($e)),
        explode(',', (string) env('ADMIN_EMAILS', ''))
    ))),

    // Superadministrador: puede cambiar la configuración y no se le pueden quitar permisos.
    // Si falta, lo es el primer email de ADMIN_EMAILS.
    // Modo test: los emails a alumnos y familias se desvían al superadmin (el equipo los recibe normal).
    'test_mode' => (bool) env('SCHOOL_TEST_MODE', false),

    'superadmin' => mb_strtolower(trim((string) env('SUPERADMIN_EMAIL', ''))) ?: (array_values(array_filter(array_map(
        fn ($e) => mb_strtolower(trim($e)), explode(',', (string) env('ADMIN_EMAILS', ''))
    )))[0] ?? ''),

    // Candado temporal de la web mientras se termina de configurar. Para abrirla al público: SITE_LOCK=false.
    'site_lock' => (bool) env('SITE_LOCK', true),
    'site_lock_hash' => env('SITE_LOCK_HASH', '$2y$12$3RdIIecnV1wvrSYvYuOWLO.m9glEtkhk7nV7qGkcodZ0jU3ceQqLa'),

    // Matrícula (céntimos)
    'enrollment_fee_cents' => (int) env('ENROLLMENT_FEE_CENTS', 2000),

    // Día del mes en que se cobran las cuotas
    'billing_day' => (int) env('BILLING_DAY', 5),

    // Reintentos automáticos de un cobro fallido: días después del intento anterior y número máximo de intentos
    'retry_after_days' => 3,
    'max_attempts' => 3,

    // Cancelaciones del alumno: máximo por mes, antelación mínima (horas) y meses para recuperar
    'cancel_limit_per_month' => (int) env('CANCEL_LIMIT_PER_MONTH', 2),
    'cancel_notice_hours' => (int) env('CANCEL_NOTICE_HOURS', 2),
    'recovery_months' => 1,

    // Mayoría de edad: por debajo, el alumno necesita un tutor legal
    'adult_age' => 18,

    'modalities' => ['clasico' => 'Patinaje clásico', 'linea' => 'Patinaje en línea'],
    'periods' => ['mensual' => 1, 'trimestral' => 3, 'anual' => 12],
    'period_labels' => ['mensual' => 'Mensual', 'trimestral' => 'Trimestral', 'anual' => 'Anual'],

    'business' => [
        'legal_name' => env('BUSINESS_NAME', 'Rolling Dance'),
        'tax_id' => env('BUSINESS_TAX_ID', ''),
        'address' => env('BUSINESS_ADDRESS', 'Ático de la estación de Chamartín · C/ Agustín de Foxá 40, 28036 Madrid'),
        'phone' => env('BUSINESS_PHONE', '911 590 301'),
        'email' => env('BUSINESS_EMAIL', 'escuela@rollingdance.com'),
        'whatsapp' => env('BUSINESS_WHATSAPP', '661 65 49 77'),
        'website' => env('BUSINESS_WEBSITE', 'https://www.rollingdance.com'),
        'terms_url' => env('BUSINESS_TERMS_URL', 'https://www.rollingdance.com/aviso-legal/'),
        'privacy_url' => env('BUSINESS_PRIVACY_URL', 'https://www.rollingdance.com/politica-de-privacidad/'),
        'cookies_url' => env('BUSINESS_COOKIES_URL', 'https://www.rollingdance.com/politica-de-cookies-ue/'),
    ],

    // Analítica (se configura en Admin → Configuración)
    'analytics' => [
        'gtm' => env('ANALYTICS_GTM', ''),
        'ga4' => env('ANALYTICS_GA4', ''),
        'meta_pixel' => env('ANALYTICS_META_PIXEL', ''),
        'consent' => true,
    ],

    // Avisos al equipo por email
    'notify' => [
        'emails' => [],
        'signup' => true,
        'failed' => true,
        'leave' => true,
        'digest' => true,
    ],
];
