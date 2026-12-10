<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Configuración editable desde Admin → Configuración.
 * Cada ajuste se guarda en la tabla `settings` y, al arrancar, sobrescribe la clave de config
 * correspondiente. Lo que no se ha guardado nunca sigue saliendo del .env.
 * Las contraseñas y claves se guardan cifradas con APP_KEY.
 */
class Settings
{
    private const CACHE = 'school.settings.v1';

    /**
     * clave => [grupo, etiqueta, config, tipo, ayuda]
     * tipos: text, email, url, int, money (euros ↔ céntimos), bool, secret, select:a|b, list (emails separados por comas), textarea
     */
    public const FIELDS = [
        // Negocio
        'business.legal_name' => ['negocio', 'Razón social', 'school.business.legal_name', 'text', 'Aparece en los recibos.'],
        'business.tax_id' => ['negocio', 'CIF', 'school.business.tax_id', 'text', ''],
        'business.address' => ['negocio', 'Dirección', 'school.business.address', 'text', ''],
        'business.phone' => ['negocio', 'Teléfono', 'school.business.phone', 'text', ''],
        'business.whatsapp' => ['negocio', 'WhatsApp', 'school.business.whatsapp', 'text', ''],
        'business.email' => ['negocio', 'Email de la escuela', 'school.business.email', 'email', 'Se muestra en la web y es la dirección de respuesta de los emails.'],
        'business.website' => ['negocio', 'Web principal', 'school.business.website', 'url', ''],
        'business.terms_url' => ['negocio', 'Aviso legal (URL)', 'school.business.terms_url', 'url', 'Pie de la web. Si aún no has subido el PDF de condiciones (Tarifas y condiciones), también se usa como condiciones.'],
        'business.privacy_url' => ['negocio', 'Política de privacidad (URL)', 'school.business.privacy_url', 'url', ''],
        'business.cookies_url' => ['negocio', 'Política de cookies (URL)', 'school.business.cookies_url', 'url', ''],

        // Escuela y cobros
        'school.enrollment_fee' => ['escuela', 'Matrícula', 'school.enrollment_fee_cents', 'money', 'Para alumnos nuevos.'],
        'school.billing_day' => ['escuela', 'Día de cobro', 'school.billing_day', 'int', 'Día del mes en que se cobran las cuotas (1–28).'],
        'school.retry_after_days' => ['escuela', 'Reintentar un cobro fallido a los', 'school.retry_after_days', 'int', 'Días.'],
        'school.max_attempts' => ['escuela', 'Intentos de cobro', 'school.max_attempts', 'int', 'Número máximo de intentos automáticos.'],
        'school.cancel_limit' => ['escuela', 'Ausencias avisadas al mes', 'school.cancel_limit_per_month', 'int', 'Las que el alumno puede recuperar.'],
        'school.cancel_notice_hours' => ['escuela', 'Antelación mínima para avisar', 'school.cancel_notice_hours', 'int', 'Horas antes de la clase.'],
        'school.recovery_months' => ['escuela', 'Plazo para recuperar', 'school.recovery_months', 'int', 'Meses desde la ausencia.'],

        // Correo
        'mail.mailer' => ['correo', 'Envío', 'mail.default', 'select:smtp|log', '«log» no envía nada: guarda los emails en el registro (para pruebas).'],
        'mail.host' => ['correo', 'Servidor SMTP', 'mail.mailers.smtp.host', 'text', 'p. ej. server.meeu.es'],
        'mail.port' => ['correo', 'Puerto', 'mail.mailers.smtp.port', 'int', '465 (SSL) o 587 (STARTTLS).'],
        'mail.scheme' => ['correo', 'Cifrado', 'mail.mailers.smtp.scheme', 'select:|smtps|smtp', 'smtps para el puerto 465; vacío o smtp para 587.'],
        'mail.username' => ['correo', 'Usuario', 'mail.mailers.smtp.username', 'text', ''],
        'mail.password' => ['correo', 'Contraseña', 'mail.mailers.smtp.password', 'secret', ''],
        'mail.from_address' => ['correo', 'Remitente (email)', 'mail.from.address', 'email', ''],
        'mail.from_name' => ['correo', 'Remitente (nombre)', 'mail.from.name', 'text', ''],

        // Pagos
        'stripe.key' => ['pagos', 'Clave publicable', 'services.stripe.key', 'text', 'Empieza por pk_live_ (o pk_test_ para pruebas).'],
        'stripe.secret' => ['pagos', 'Clave secreta', 'services.stripe.secret', 'secret', 'sk_live_ o rk_live_ con permisos de Customers, PaymentIntents, SetupIntents y PaymentMethods.'],
        'stripe.webhook_secret' => ['pagos', 'Secreto del webhook', 'services.stripe.webhook_secret', 'secret', 'whsec_… del endpoint /stripe/webhook.'],

        // Analítica
        'analytics.gtm' => ['analitica', 'Google Tag Manager', 'school.analytics.gtm', 'text', 'ID del contenedor, p. ej. GTM-ABC1234.'],
        'analytics.ga4' => ['analitica', 'Google Analytics 4', 'school.analytics.ga4', 'text', 'ID de medición, p. ej. G-ABCDE12345. Si ya lo cargas desde GTM, déjalo vacío.'],
        'analytics.meta_pixel' => ['analitica', 'Meta Pixel', 'school.analytics.meta_pixel', 'text', 'ID numérico del píxel de Facebook/Instagram.'],
        'analytics.consent' => ['analitica', 'Pedir consentimiento de cookies', 'school.analytics.consent', 'bool', 'Obligatorio en España para medir. Nada se carga hasta que el visitante acepta.'],

        // Avisos al equipo
        'notify.emails' => ['avisos', 'Enviar avisos a', 'school.notify.emails', 'list', 'Emails separados por comas. Si está vacío, a los administradores.'],
        'notify.signup' => ['avisos', 'Nueva inscripción pagada', 'school.notify.signup', 'bool', ''],
        'notify.failed' => ['avisos', 'Cobro rechazado', 'school.notify.failed', 'bool', ''],
        'notify.leave' => ['avisos', 'Baja pedida desde la app', 'school.notify.leave', 'bool', 'Cuando una familia tramita una baja (o la anula) desde su app.'],
        'notify.digest' => ['avisos', 'Resumen diario', 'school.notify.digest', 'bool', 'Cada mañana: pendientes de prueba, sin clase fija, cobros pendientes y tarjetas que caducan.'],

        // Acceso
        'access.admins' => ['acceso', 'Administradores', 'school.admins', 'list', 'Emails con acceso al admin, separados por comas.'],
        'access.site_lock' => ['acceso', 'Web cerrada con contraseña', 'school.site_lock', 'bool', 'Desactívalo para abrir la web al público.'],
        'access.site_lock_password' => ['acceso', 'Contraseña de la web cerrada', 'school.site_lock_hash', 'password_hash', 'Escribe una nueva para cambiarla.'],
    ];

    public const GROUPS = [
        'negocio' => 'Negocio', 'escuela' => 'Escuela y cobros', 'correo' => 'Correo (SMTP)', 'pagos' => 'Pagos (Stripe)',
        'analitica' => 'Analítica y cookies', 'avisos' => 'Avisos al equipo', 'acceso' => 'Acceso',
    ];

    /** Aplica los ajustes guardados a la configuración. Se llama al arrancar. */
    public static function apply(): void
    {
        foreach (static::stored() as $key => $raw) {
            $def = static::FIELDS[$key] ?? null;
            if (! $def || $raw === null) {
                continue;
            }
            config([$def[2] => static::toConfig($def[3], $raw)]);
        }
    }

    /** Valores guardados (crudos, secretos sin descifrar). */
    public static function stored(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return Setting::pluck('value', 'key')->all();
            });
        } catch (Throwable) {
            return [];
        }
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** Valor para mostrar en el formulario (los secretos nunca se muestran). */
    public static function formValue(string $key): mixed
    {
        [, , $path, $type] = static::FIELDS[$key];
        $v = config($path);

        return match (true) {
            $type === 'secret', $type === 'password_hash' => '',
            $type === 'money' => $v === null ? '' : number_format(((int) $v) / 100, 2, ',', ''),
            $type === 'bool' => (bool) $v,
            $type === 'list' => implode(', ', (array) $v),
            default => (string) ($v ?? ''),
        };
    }

    public static function hasSecret(string $key): bool
    {
        return (string) config(static::FIELDS[$key][2]) !== '';
    }

    /** Guarda lo enviado desde el formulario de un grupo. */
    public static function save(string $group, array $input): void
    {
        foreach (static::FIELDS as $key => [$g, , , $type]) {
            if ($g !== $group) {
                continue;
            }
            $field = str_replace('.', '__', $key);
            if (! array_key_exists($field, $input) && ! array_key_exists($field.'__clear', $input)) {
                continue; // no venía en el formulario
            }
            $val = $input[$field] ?? null;
            if (in_array($type, ['text', 'email', 'url', 'int', 'money', 'list'], true) && trim((string) $val) === '') {
                Setting::whereKey($key)->delete(); // vacío = valor por defecto del servidor

                continue;
            }
            if (in_array($type, ['secret', 'password_hash'], true)) {
                if (! empty($input[$field.'__clear'])) {
                    Setting::updateOrCreate(['key' => $key], ['value' => '']);

                    continue;
                }
                if ($val === null || $val === '') {
                    continue; // vacío = se mantiene
                }
                $store = $type === 'secret' ? Crypt::encryptString(trim((string) $val)) : password_hash((string) $val, PASSWORD_BCRYPT);
            } elseif ($type === 'bool') {
                $store = ! empty($val) ? '1' : '0';
            } elseif ($type === 'money') {
                $store = (string) (int) round((float) str_replace(',', '.', (string) $val) * 100);
            } elseif ($type === 'int') {
                $store = (string) (int) $val;
            } elseif ($type === 'list') {
                $store = implode(',', array_values(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', (string) $val)))));
            } else {
                $store = trim((string) $val);
            }
            Setting::updateOrCreate(['key' => $key], ['value' => $store]);
        }
        static::forget();
        static::apply();
    }

    private static function toConfig(string $type, string $raw): mixed
    {
        return match (true) {
            $type === 'secret' => $raw === '' ? '' : static::decrypt($raw),
            $type === 'bool' => $raw === '1',
            $type === 'int', $type === 'money' => (int) $raw,
            $type === 'list' => array_values(array_filter(explode(',', $raw))),
            $type === 'select:|smtps|smtp' => $raw === '' ? null : $raw,
            default => $raw,
        };
    }

    private static function decrypt(string $raw): string
    {
        try {
            return Crypt::decryptString($raw);
        } catch (Throwable) {
            return '';
        }
    }
}
