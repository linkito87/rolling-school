# Rolling School · Escuela de patinaje

Portal de la escuela de patinaje de Rolling Dance (patinaje **clásico** y **en línea**), hecho con **Laravel 13** (PHP 8.3+, MySQL/MariaDB). Tiene la misma identidad visual y la misma base técnica que `bonos.rollingdance.com`. No necesita Node ni compilar assets: el CSS y el JS están en `public/assets`.

## Qué incluye

| Parte | Ruta | Para quién |
|---|---|---|
| Web pública, tarifas e inscripción | `/`, `/inscripcion` | Público |
| Pago (alta y cuotas pendientes) | `/pago/{token}` | Cuenta |
| **App del alumno** (PWA instalable) | `/app` | Familias y alumnos |
| **App del monitor** (PWA instalable) | `/monitor` | Monitores y administradores |
| Administración | `/admin` | Administradores |

**Flujo de un alumno**
1. Se inscribe (o lo da de alta un admin): cuenta + uno o varios alumnos. Antes de pagar, la cuenta abre y acepta las condiciones de la escuela (PDF). Cada alumno elige modalidad, 1 o 2 clases a la semana y pago mensual, trimestral o anual.
2. Paga **matrícula (20 €) + la parte proporcional del mes en curso**, y su tarjeta queda guardada en Stripe.
3. Estado *Clase de prueba*: el admin le asigna una clase de prueba (aparece en la lista del monitor como «Prueba»).
4. Tras la prueba, el admin le asigna **nivel y grupo(s)** fijos → estado *Activo*.
5. El **día 5** de cada mes se cobran las cuotas automáticamente (un único cobro por titular, aunque tenga varios hijos). El trimestre o el año empiezan el día 1 del mes siguiente al alta.

**Prorrateo por semanas**: un mes tiene tantas semanas como semanas naturales (de lunes a domingo) toca. Quien entra paga las semanas que quedan, contando la suya. Ej.: diciembre de 2026 toca 5 semanas; quien se apunta el día 9 (2.ª semana) paga 4/5 de la cuota mensual. En trimestral/anual se usa la cuota mensual equivalente (importe ÷ 3 o ÷ 12). Ver `app/Services/Proration.php`.

**Cuentas y menores**: todo se identifica por el email de acceso. La cuenta es quien entra en la app y paga: el propio alumno si es adulto o su madre o padre si es menor. Una cuenta puede tener varios alumnos (hermanos) y los ve a todos en su app. Cada alumno puede tener una persona de contacto (nombre, apellidos y teléfono).

**Avisos y recuperaciones**: el alumno puede avisar desde la app de que no irá a una clase (máximo 2 al mes y hasta 2 h antes). Cada aviso le da derecho a recuperarla en **cualquier otra clase con plazas** (de su nivel o de otro) durante el mes siguiente al aviso. El monitor también puede añadir en la lista a un alumno de otra clase: si tiene una recuperación pendiente, se descuenta y la fila sale como «Recupera»; si no, como «Extra».

**Cobros fallidos**: la suscripción pasa a *Impagada*, el titular recibe un email con un enlace para pagar con otra tarjeta y el cobro se reintenta cada 3 días (3 intentos como máximo). Al cambiar la tarjeta en la app, los cobros pendientes se reintentan al momento. Desde el admin también se puede reintentar el cobro, marcarlo como pagado (efectivo, Bizum…), anularlo o devolverlo.

## Estructura

| Ruta | Contenido |
|---|---|
| `app/Services/Billing.php` | Altas, cobro del día 5, Stripe, reintentos, recibos PDF y emails |
| `app/Services/Proration.php` | Prorrateo por semanas |
| `app/Services/Agenda.php` | Avisos de ausencia, recuperaciones y pase de lista |
| `app/Models` | `Student`, `User` (titular/monitor/admin), `Subscription`, `Payment`, `ClassGroup` (clase semanal), `ClassSession` (clase en una fecha), `Attendance`, `Absence`, `Level`, `Price` |
| `app/Http/Controllers` | `PublicController` (web, inscripción, pago, webhook), `MemberController` (app del alumno), `MonitorController`, `Admin/*` |
| `config/school.php` | Matrícula, día de cobro, límites de avisos, modalidades y periodos |
| `routes/console.php` | Comando `billing:run` y su programación diaria |
| `tests/Feature/SchoolTest.php` | Tests de prorrateo, inscripción, cobros, avisos, recuperaciones, monitor y permisos |

## Despliegue automático con Plesk

Cada `git push` a la rama de despliegue (normalmente `main`) se publica solo: GitHub avisa a Plesk por webhook, Plesk descarga el código y ejecuta `deploy.sh` (dependencias, migraciones y cachés).

### Configuración inicial (una sola vez)

1. **Subdominio** `school.rollingdance.com` con raíz de documentos en `…/public`, PHP **8.3 o superior** y SSL activo. Crea una base de datos MySQL/MariaDB.
2. **Git en Plesk** (Sitios web y dominios → Git → Añadir repositorio):
   - Repositorio remoto: `git@github.com:linkito87/rolling-school.git`.
   - Plesk muestra una **clave pública SSH**: añádela en GitHub → repo → Settings → Deploy keys (solo lectura).
   - Rama `main`, modo de despliegue **automático**, directorio de despliegue: la carpeta del subdominio (la que contiene `public/`).
   - Acciones de despliegue adicionales: `bash deploy.sh`
3. **Webhook**: copia la «URL de webhook» que muestra Plesk y añádela en GitHub → repo → Settings → Webhooks (tipo `application/json`, evento *push*).
4. **`.env`**: el primer despliegue crea `.env` desde `.env.example` con su `APP_KEY`. Edítalo en el Administrador de archivos y rellena `APP_URL`, `DB_*`, `MAIL_*`, `STRIPE_*`, `ADMIN_EMAILS` y los datos de `BUSINESS_*` para los recibos. Después pulsa «Desplegar ahora» en Git para que se ejecuten las migraciones.
5. **Tarea programada** (Herramientas y configuración → Tareas programadas, o en el dominio → Tareas programadas), para los cobros del día 5 y los reintentos:
   - Tipo «Ejecutar un comando», cada día a las 9:00:
     `/opt/plesk/php/8.3/bin/php /var/www/vhosts/DOMINIO/SUBDOMINIO/artisan billing:run`
   - (O bien cada minuto `… artisan schedule:run`, que lo lanza a las 9:00.)

> Si `deploy.sh` no encuentra PHP o Composer, define `PHP_BIN` / `COMPOSER_BIN` en la acción: `PHP_BIN=/opt/plesk/php/8.3/bin/php bash deploy.sh`.

### Stripe
- Claves de API en `STRIPE_KEY` y `STRIPE_SECRET` (empieza con las de prueba).
- Webhook hacia `https://school.rollingdance.com/stripe/webhook` con los eventos `payment_intent.succeeded`, `setup_intent.succeeded` y `charge.refunded`; su secreto va en `STRIPE_WEBHOOK_SECRET`.
- Las tarjetas se guardan para cobros «off-session» (con autenticación 3-D Secure en el primer pago). Apple Pay y Google Pay funcionan si los activas y registras el dominio en «Dominios de métodos de pago».

### Correo
Crea un buzón (p. ej. `escuela@rollingdance.com`) y usa su SMTP en `MAIL_*`. Activa SPF y DKIM para que los códigos de acceso y los recibos no vayan a spam.

### Primer acceso
1. Entra en `/entrar` con un email de `ADMIN_EMAILS`.
2. En **Tarifas y niveles** revisa los importes (los iniciales son orientativos) y los niveles.
3. En **Equipo** añade a los monitores; en **Clases** crea las clases semanales (día, hora, modalidad, nivel, plazas y monitor).
4. Abre la web al público con `SITE_LOCK=false` (mientras esté en `true`, pide la misma contraseña de acceso que bonos).

Monitores y alumnos pueden instalar su app desde el navegador del móvil (en iPhone: Compartir → Añadir a pantalla de inicio).

## Desarrollo local

```bash
composer install
cp .env.example .env   # DB_CONNECTION=sqlite, MAIL_MAILER=log, SITE_LOCK=false, LOG_LEVEL=debug
php artisan key:generate && php artisan migrate
php artisan db:seed --class=DemoSeeder   # datos de ejemplo
php artisan serve
php artisan test
```
Con `MAIL_MAILER=log`, los códigos de acceso aparecen en `storage/logs`.
