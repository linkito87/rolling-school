# Rolling School · cómo trabajar en este proyecto

Portal de la escuela de patinaje de Rolling Dance (Laravel 13, PHP 8.3, sin build de assets). Producción: school.rollingdance.com (Plesk, despliegue desde `main`). Todo el texto visible va en español de España, con tuteo.

## Criterio de producto (lo que el dueño espera sin tener que pedirlo)

- **Coherencia antes que literalidad.** Cuando se pide un cambio, aplícalo en todos los sitios donde tenga sentido: admin, app de familias (`/app`), app de monitores (`/monitor`), web pública, emails, exportaciones a Excel, importador y tests. Si cambia un nombre, cámbialo en todas partes.
- **Cada app hace lo suyo.** El admin gestiona; pasar lista solo en la app de monitores; la familia ve sus clases, ausencias, recuperaciones y recibos en `/app`.
- **Formularios claros:** secciones numeradas con título y una línea de ayuda, campos en rejilla de 2 (o 3) columnas sin huecos sueltos, lo opcional plegado (`<details>`), y un resumen con importes cuando hay dinero de por medio.
- **Nada de diálogos del navegador.** Para confirmar usa `data-confirm`, `data-confirm-title`, `data-confirm-ok` y `data-confirm-tone` en el formulario (diálogo propio de `app.js`).
- **Todo lo que se borra es borrado suave** (`SoftDeletes`), pide confirmación y queda en Actividad (`Audit::log`).
- **Explica las consecuencias** en el propio botón o junto a él: si se envía un email, si se cobra, si queda pendiente.
- Antes de dar algo por terminado: tests (`php artisan test`), Pint (`vendor/bin/pint`) y **capturas con Playwright** de cada pantalla tocada (admin a 1280 px, apps a 390 px). Mira las capturas y corrige lo que se vea suelto, desalineado o incoherente.

## Vocabulario

| Usa | No uses |
|---|---|
| Cuenta / Email de acceso (con el que se entra en la app) | Titular |
| Persona de contacto (nombre, apellidos, teléfono) | Tutor, representante legal |
| Mi cuenta | Tu acceso y passkeys |
| Clases y calendario | Calendario (suelto), Grupos |
| Tarifas y condiciones | Ajustes |
| Condiciones de la escuela (PDF) | Aviso legal (eso es otra cosa: el pie de la web) |

## Reglas técnicas

- CSP estricta: **nada de `<script>` en línea**. El JS va en `public/assets/*.js` y se carga con `rd_asset()`; los datos pasan por atributos `data-*`.
- Estilos del admin en `public/assets/admin.css` (prefijo `.adm`), de la web y las apps en `school.css` (`.pwa` es el tema oscuro de las apps).
- Emails: `App\Mail\Notice`. Con `SCHOOL_TEST_MODE=true` se desvían al superadmin (`App\Support\TestMode`).
- Condiciones: `App\Support\Terms`. La casilla no se puede marcar sin abrir antes `/condiciones` (`partials/terms`).
- Importación: `App\Services\StudentImporter` (plantilla y admin) y `php artisan school:import-berrly`. Nunca envía emails.
- Nunca subas al repositorio datos personales (Excel de alumnos, exportaciones) ni secretos.
- Los commits van a `main` y a la rama de trabajo; después, despliegue en Plesk y comprobación de las migraciones.
