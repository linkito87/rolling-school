# Rolling School · cómo trabajar en este proyecto

Portal de la escuela de patinaje de Rolling Dance (Laravel 13, PHP 8.3, sin build de assets). Producción: school.rollingdance.com (Plesk, despliegue desde `main`). Todo el texto visible va en español de España, con tuteo.

## Criterio de producto (lo que el dueño espera sin tener que pedirlo)

- **Coherencia antes que literalidad.** Cuando se pide un cambio, aplícalo en todos los sitios donde tenga sentido: admin, app de familias (`/app`), app de monitores (`/monitor`), web pública, emails, exportaciones a Excel, importador y tests. Si cambia un nombre, cámbialo en todas partes.
- **Cada app hace lo suyo.** El admin gestiona; la lista se pasa en la app de monitores y el admin solo la corrige (pantalla del día); la familia ve sus clases, ausencias, recuperaciones y recibos en `/app`.
- **Formularios claros:** secciones numeradas con título y una línea de ayuda, campos en rejilla de 2 (o 3) columnas sin huecos sueltos, lo opcional plegado (`<details>`), y un resumen con importes cuando hay dinero de por medio.
- **Nada de diálogos del navegador.** Para confirmar usa `data-confirm`, `data-confirm-title`, `data-confirm-ok` y `data-confirm-tone` en el formulario (diálogo propio de `app.js`).
- **Todo lo que se borra es borrado suave** (`SoftDeletes`), pide confirmación y queda en Actividad (`Audit::log`). Solo lo que ya está en la Papelera se puede eliminar para siempre, desde ahí.
- **Explica las consecuencias** en el propio botón o junto a él: si se envía un email, si se cobra, si queda pendiente.
- Antes de dar algo por terminado: tests (`php artisan test`), Pint (`vendor/bin/pint`) y **capturas con Playwright** de cada pantalla tocada (admin a 1280 px y a 390 px, apps a 390 px). Mira las capturas y corrige lo que se vea suelto, desalineado o incoherente.

## Patrones del admin (una sola forma de hacer cada cosa)

Antes de crear una pantalla, copia la que ya existe del mismo tipo. No inventes variantes.

- **Listado** (`admin/students/index`): cabecera `.adm__head` (título + acciones, la principal a la derecha y en negro), filtros rápidos `.quick`, barra `.filters`, tabla `.table` dentro de `.card`, paginación `partials.pager`. Columnas ordenables con `.th-sort` y `aria-sort`.
- **Listado tipo CRUD** (`admin/users/team`): `.card.crud` con `.crud__head` (título + recuento en `.tag` + una línea de ayuda + botón «+ Añadir…»), tabla y acciones por fila en `.crud__act` (botones `.btn--sm`, el destructivo con `.btn--danger.btn--ghost`).
- **Añadir y editar: en un diálogo**, no en otra página: `<dialog class="sheet sheet--sm">` con `.sheet__head` (antetítulo + título + ×) y `.sheet__actions`. Se abre con `data-dialog="id"`. Solo las altas largas (nueva alta, nuevo aviso) van en página propia, con secciones numeradas `.alta__sec` y resumen a la derecha.
- **Página de detalle** (`admin/students/show`, `admin/groups/form`): `.back`, cabecera con `.eyebrow` + `.h1`, tira de datos `.sf__facts` y pestañas `.sf__tabs` (`tabs.js`, `?tab=`). Dentro, tarjetas con `.sf__kv`, `.sf__grid`, `.sf__list` y lo opcional en `<details class="sf__more">`.
- **Varios a la vez** (`bulk.js`): casillas `data-bulk-item`, barra `.bulkbar` que aparece al marcar y diálogos dentro del mismo formulario. Para elegir de una lista larga, `.picklist` con buscador `data-filter`.
- **Guardar con o sin aviso:** dos botones, «Guardar» y «Guardar y avisar por email» (`name="notify"` 0/1). El mensaje de confirmación dice siempre si se ha enviado un email o no.
- **Emails a varias familias: nunca directos.** Se crea un borrador (`App\Services\Broadcaster`), se enseña la lista de cuentas y el texto en `/admin/avisos/{id}`, y lo envía una persona con su botón. Sale por lotes (`broadcast.js` y `school:send-broadcasts`). Todo email queda en `mail_logs` (`App\Support\MailRecorder`).
- **Historial del alumno:** lo que le pasa a un alumno se apunta con `Audit::student($student, 'accion', 'detalle')` y la acción se añade a `AuditLog::ACTIONS`.
- **Papelera** (`Admin\TrashController`, `/admin/papelera`): todo lo que se elimina se puede recuperar ahí. Si añades un modelo con `SoftDeletes`, añádelo también a la Papelera y dilo en el texto de confirmación («va a la Papelera»). Cada fila tiene «Recuperar» y «Eliminar para siempre»: la confirmación dice qué se pierde y queda en Actividad (`*.purge`). Se niega, explicando por qué en la propia fila, cuando rompería algo: un alumno con cobros pendientes, un descuento que conserva alguien en alta, un pago que llegó a cobrarse. Los pagos cobrados y sus recibos no se borran nunca; al eliminar un alumno se quedan en su cuenta.
- **Informes** (`/admin/informes`): cada informe es una pestaña de `admin/partials/report-tabs`, con filtros `.filters`, tabla con totales en `tfoot` y exportación a Excel (y PDF si son recibos).
- **Gráficas:** se dibujan en el servidor como SVG (`admin/partials/chart-joins` es el modelo), con leyenda, detalle al pasar el ratón (`charts.js`, `data-tip`) y «Ver en tabla» debajo. Para proporciones por fila, `.meters`. Sin librerías de gráficas.
- **Correcciones de datos en bloque** (`/admin/alumnos/revisar`): se enseña antes cómo quedará, la persona marca y confirma, y queda en el historial. Nada se corrige solo.
- **Descuentos, pausa y baja:** los descuentos se definen en Tarifas (en € o en %, recurrentes o de una sola vez) y nunca se aplican solos. Cada uno dice quién puede usarlo: **con código**, lo escribe la familia al inscribirse o en Pagos de su app (y el equipo también puede ponerlo), con usos máximos opcionales (vacío, cualquiera; 1, un solo alumno aunque sea recurrente); **sin código**, solo lo asigna el equipo (en la Nueva alta, en la ficha o en bloque) y no hay límite. Cada alumno gasta un uso, una sola vez (`discount_uses`); todo pasa por `Discount::assignTo()`, que también frena al equipo cuando no quedan usos. La familia no repite código ni lo junta con otro descuento. Quien se queda en «Pendiente de pago» y se elimina o se da de baja deja libre su uso (`Discount::releaseFor`). El de una sola vez se gasta en el siguiente cobro (en un alta, en el primer pago). Lo que descuenta un descuento ya usado no se edita (`Discount::isUsed()`): se crea otro; el código y los usos máximos sí se cambian siempre. Al eliminarlo se pregunta si quienes lo tienen lo conservan o se les quita. La cuota se pausa por meses enteros y conserva la plaza; toda baja lleva motivo (`Student::LEAVE_REASONS`).
- **La cuota no se escribe a mano.** Sale de Tarifas (modalidad, clases a la semana y forma de pago) y, encima, el descuento: en «Editar suscripción» se ve calculada mientras se elige (`sub.js`) y el servidor la recalcula siempre (`Subscription::listCents()`). Quien ya está dentro conserva su tarifa aunque cambie la lista, salvo que se marque «Pasar a la tarifa de ahora» (`reprice`); cambiar de modalidad en Datos la pone sola en la vigente.
- **Un cobro sin pagar se puede cambiar; uno cobrado, no.** Mientras un alta sigue pendiente, su cobro sigue a la suscripción (`Billing::openSignup` y `recalc`) y en la pantalla del cobro (`/admin/pagos/{id}`) se quita o se añade la matrícula y se añaden conceptos con su importe. La cuota no se quita (se cambia en la ficha) ni la última línea (se anula el cobro). El enlace de pago es el mismo y cobra el importe nuevo; no se envía ningún email y queda en Actividad y en el historial (`payment.edit`).
- **Cobros extra** (`Billing::createExtra`, pago de tipo «Extra»): «Nuevo cobro» en la ficha del alumno y en Pagos (`admin/payments/_new`), para una cuota atrasada, material o lo que sea. Concepto, importe y cómo se cobra: con enlace por email, ahora en la tarjeta guardada o pendiente sin avisar (para cobrarlo en mano con «Registrar pago en mano»). El botón dice lo que va a pasar (`charge.js`). No toca la cuota ni el estado del alumno, y la familia lo ve en su app.
- **Alumnos, por defecto «En alta»:** el listado, su Excel y las acciones en bloque dejan fuera las bajas salvo que se pida (`estado=todos`, «De baja» o un motivo de baja). Si una búsqueda tiene coincidencias entre las bajas, se avisa con un enlace para verlas.
- **Móvil:** el admin se usa también en el teléfono. Los ajustes para pantallas estrechas van al final de `admin.css` (para que ganen a las reglas generales) y las tablas se deslizan dentro de `.tablewrap`.
- **Clases y Calendario son dos pantallas.** En Clases (`admin/groups/index`) se define qué se imparte: una fila por modalidad, nivel y hora, con los días marcados (cada día es un `ClassGroup` con su lista de alumnos; alta y «Días y hora» en diálogo). En Calendario (`admin/calendar`) se ve cada día, se ponen festivos y se cancela una clase concreta. Desde el Calendario no se crean clases.
- **Las clases no se generan.** Un `ClassGroup` se repite solo todas las semanas, también la temporada siguiente; un día concreto (`ClassSession`) solo tiene registro cuando pasa algo (se pasa lista, alguien avisa, se reserva una recuperación o una prueba, se cancela, es festivo). Ninguna pantalla crea registros de días por abrirla: para pintar un día sin registro usa `ClassSession::findFor()` o una sesión sin guardar, y `sessionOn()` solo al actuar. Las vacaciones se ponen como festivos en Calendario.
- **Eliminar una clase** (`Calendar::removeGroup`): desde su fila en Clases o desde su ficha, solo si no tiene alumnos con clase fija (si los tiene, se dice qué días y se pasa antes a los alumnos). Va a la Papelera y las recuperaciones y pruebas reservadas en sus días futuros se liberan con email. Desde la Papelera, «Eliminar para siempre» (`Calendar::purgeGroup`) borra la clase con sus días, asistencia y ausencias; se niega mientras alguna familia pueda recuperar aún una clase de ese horario.
- **Cambiar el horario de una clase:** «Días y hora» y la ficha tienen «Guardar» y «Guardar y avisar por email». El aviso es un borrador de Avisos para las cuentas con alumnos activos en esa clase («Antes» y «Ahora»), que envía una persona. Queda en Actividad como `group.time`.
- **Asistencia de un día** (`Admin\AttendanceController`, `/admin/sesiones/{clase}/{fecha}`): se llega desde el Calendario (pulsando la clase), desde «Fechas y asistencia» de la clase y desde la ficha del alumno. Se marca a quien vino, se quita una marca puesta por error o se añade a alguien de otra clase; no se avisa a la familia y queda en el historial (`attendance.add` / `attendance.remove`, con `Agenda::mark` y `logCorrection`). Quitar la marca de quien vino a recuperar sin reserva le devuelve la recuperación (`attendances.absence_id`). No se marca en días futuros ni cancelados.
- **Iconos:** un solo juego (`App\Support\Icons`), en línea con `@icon('nombre')` delante del texto del botón. Cada verbo lleva siempre el mismo: `plus` añadir/crear, `check` guardar, `mail` todo lo que envía un email, `pencil` editar, `trash` eliminar, `x` quitar, `download` Excel/PDF, `upload` importar, `eye` ver/abrir, `undo` recuperar/reactivar/devolver, `ban` dar de baja/desactivar, `euro` cobrar, `arrow-right` asignar/pasar, `megaphone` avisos. «Cancelar» (cerrar un diálogo) no lleva icono. Si hace falta uno nuevo, se añade a `Icons::PATHS`; nada de fuentes de iconos ni emojis.
- **Estados** siempre con `.tag tag--{estado}`; importes con `money()`; fechas con `fmt_date()`.

## App de familias (`/app`)

La usan madres y padres desde el móvil, a ratos y con prisa: tiene que ser clara y amable. La app de monitores comparte su tema y sus piezas (ver más abajo).

- **Tema claro de las dos apps** (`light.css`, bajo `body.pwa--light`; lo que es solo de una app va bajo `body.pwa--app` o `body.pwa--monitor`): fondo claro, tarjetas blancas, tipografía Figtree, frases normales (nada de MAYÚSCULAS). Antonio queda solo para cifras: fecha, hora e importes.
- **El ámbar, en un sitio:** la entrada de la próxima clase (`.tix`) en Inicio, el botón principal y la pestaña activa. El resto, tranquilo.
- **Hasta dónde se ven las clases** (`Student::classHorizon()`): lo que está pagado y un mes más, sin pasar del fin de temporada (30 de septiembre) ni del día de la baja, y nunca menos de tres semanas. En Clases se enseñan las 8 primeras y el resto plegado; solo se puede avisar de una ausencia dentro de ese margen. Recuperar se reserva por clase y fecha (`slot`), no por registro.
- **Cada alumno, su color:** `wheel_class($loop->index)` en el contenedor y `.wheel` como avatar; el mismo orden en Inicio, Clases, Pagos y Mi cuenta.
- **Inicio responde a «¿cuándo patinamos?»:** saludo, próxima clase de toda la cuenta, atajos «No puedo ir» y «Recuperar», y una tarjeta `.child` por alumno con sus siguientes clases y su cuota.
- **Textos en la persona correcta:** `is_self` decide entre «podrás» y «podrá», «tu» y «su». Las piezas nuevas no deben usar clases que ya existan en `school.css` (por eso `.child` y no `.kid`).
- **Bienvenida** (`/app/bienvenida`, `App\Support\Welcome`): quien tiene alumnos pasa por ella antes de usar la app, sin barra de pestañas. Pasos, solo los que hagan falta: la app (una vez), las condiciones (obligatorio si hay versión sin aceptar) y la tarjeta (se puede dejar para luego). Guardar la tarjeta nunca cobra nada, salvo cobros rechazados pendientes, y se dice en pantalla.
- **Lo que la familia hace sola, en Pagos:** cambiar la forma de pago para la siguiente renovación (`subscriptions.next_period`; la primera cuota llega hasta el final del trimestre o del curso) usar un código de descuento (plegado al final de las cuotas; vale desde la próxima cuota y no cobra nada) y darse de baja al terminar lo ya pagado (`Billing::scheduleLeave`), con motivo, confirmación propia, email a la familia y aviso al equipo (`TeamNotifier::leave`, se apaga en Configuración → Avisos). La baja se puede anular hasta su fecha.
- Iconos con `@icon`, igual que en el admin. Capturas a 390 px de Inicio, Clases, Pagos, Mi cuenta, Recuperar, Bienvenida, Forma de pago y Baja antes de dar nada por bueno.

## App de monitores (`/monitor`)

La usa el monitor en la pista, con el móvil en una mano. Mismo tema claro y mismas piezas que la app de familias; no inventes otras.

- **Inicio responde a «¿qué clase doy ahora?»:** saludo, la semana (`.wk`: siete días, el elegido en negro, un punto si hay clases), «Mis clases / Todas» (`.kidtabs`) y, solo hoy, la siguiente clase en la entrada ámbar (`.tix`), que lleva a pasar lista. El resto del día, en filas `.slot` con su estado: alumnos esperados, «N de M» si la lista está empezada, «Sin pasar lista» si la clase ya pasó, o cancelada.
- **Pasar lista es una sola tarea:** sin barra de pestañas (`bare`), con el recuento fijo arriba (`.tally`), cada alumno como un botón entero (`.pupil`, verde al marcarlo) y «Añadir un alumno de otra clase» fijo abajo (`.dock`). Las notas de salud se ven enteras en la fila.
- **Se guarda solo y sin cobertura:** cada toque se envía (`/monitor/api/check`, por clase y fecha); sin conexión se guarda en el móvil y se envía al volver. Los fallos se dicen en la propia pantalla, nunca con `alert()`.
- **Abrir la lista no crea el registro del día:** nace con la primera marca.
- **El equipo elige de quién ve las clases:** «Todas» o un monitor (`?monitor=id`, píldoras `.kidtabs`); ve lo que ve él, con sus sustituciones, y puede pasar lista por él. La elección se conserva en los enlaces (`keep()`) y cada marca queda a nombre de quien la pone.
- **Corregir un día pasado:** el monitor vuelve al día en la semana y toca para marcar o quitar; en días pasados cada cambio queda en el historial del alumno.
- **Mi cuenta** está en la barra de pestañas (Clases y Mi cuenta), con «Instalar la app».
- Capturas a 390 px de Inicio (hoy, otro día, «Todas», día sin clases), Pasar lista (con alguien marcado, sin conexión, buscador) y Mi cuenta antes de dar nada por bueno.

## Vocabulario

| Usa | No uses |
|---|---|
| Cuenta / Email de acceso (con el que se entra en la app) | Titular |
| Persona de contacto (nombre, apellidos, teléfono) | Tutor, representante legal |
| Mi cuenta | Tu acceso y passkeys |
| Clases (qué se imparte: modalidad, nivel, días y hora) | Grupos, Horarios |
| Calendario (qué pasa cada día: festivos y cancelar una clase concreta) | Clases y calendario (son dos pantallas) |
| Tarifas y condiciones | Ajustes |
| Avisos (emails a familias) | Comunicaciones, newsletter |
| Clase fija | Grupo |
| Condiciones de la escuela (PDF) | Aviso legal (eso es otra cosa: el pie de la web) |
| Lista de espera | Cola, reservas |
| Sustituto (de un día concreto) | Suplente, cambio de monitor |
| Cuota en pausa | Congelada, suspendida |
| Forma de pago (mensual, trimestral o anual) | Modalidad de pago, plan |
| En alta (todos menos las bajas) | Activos (eso es un estado concreto) |
| Descuento recurrente / de una sola vez | Cupón, promoción |
| Papelera | Eliminados, archivo |

## Reglas técnicas

- CSP estricta: **nada de `<script>` en línea**. El JS va en `public/assets/*.js` y se carga con `rd_asset()`; los datos pasan por atributos `data-*`.
- Estilos del admin en `public/assets/admin.css` (prefijo `.adm`), de la web y la base de las apps en `school.css` (`.pwa`) y el tema claro de las dos apps en `light.css` (todo bajo `body.pwa--light`; lo propio de la app de monitores, al final, bajo `body.pwa--monitor`).
- Página de pago (`public/pay`, la abre la familia desde el email): `.checkout` con dos partes, qué se paga (título, una línea de explicación y el resumen `.bill`, con un concepto por línea y el total) y cómo (condiciones, tarjeta o aviso). En el móvil, una debajo de otra. Un título nunca va pegado a la caja que tiene debajo.
- Logo: `logo-school.svg` (blanco, para fondos oscuros) en la web, las apps, el admin y la pantalla de acceso privado, sin etiqueta «Escuela» al lado (la app de monitores conserva «Monitor»). En emails y recibos en PDF, `logo-school-mail.png` (el mismo, con margen) sobre la cabecera negra, sin el literal «Rolling School».
- Emails: `App\Mail\Notice`. Con `SCHOOL_TEST_MODE=true` se desvían al superadmin (`App\Support\TestMode`).
- Web cerrada y entrada: mientras `SITE_LOCK` esté activo, la contraseña de acceso se pide **una vez por navegador** (`App\Http\Middleware\SiteLock`, cookie `rs_gate` sin fecha, aparte de la sesión): entrar, salir o que la sesión caduque no la vuelven a pedir; cambiarla sí. Tras escribirla, o tras entrar con código o con enlace, se responde con una página de paso (`go_to()`, vista `go`) y no con una redirección, para que el móvil guarde las cookies antes de seguir. Los formularios de entrar se envían una sola vez (`data-once="Texto mientras carga"`, `app.js`): dos envíos seguidos del código dejan al navegador sin la sesión nueva. Sus avisos («El código no es correcto») salen dentro de la tarjeta, encima del campo (`flashInCard`), no arriba de la página. Donde se pide un código (entrar y «Confirma que eres tú», antes de una passkey nueva o de una operación delicada) hay siempre «envíalo de nuevo»: llega uno nuevo y el anterior deja de valer, y se dice.
- Confirmar la identidad (`RequireConfirmed`, `/cuenta/confirmar`): tras el código o la passkey se vuelve **a donde se estaba** (la página que se abría o desde la que se envió el formulario), nunca a «Mi cuenta» salvo que se viniera de ahí. Lo escrito en el formulario vuelve relleno (`old()`), menos contraseñas y claves, y el aviso dice que hay que pulsar de nuevo el botón.
- Límites de intentos: `throttle:N,1` cuenta **por ruta** (`App\Http\Middleware\Throttle`; el de Laravel suma todas las rutas en un contador por IP). Al pasarse, se vuelve al formulario con «Demasiados intentos seguidos. Espera N segundos y vuelve a probar.» y lo escrito se conserva; las llamadas de las apps reciben el mismo texto en `error`.
- Condiciones: `App\Support\Terms`. La casilla no se puede marcar sin abrir antes `/condiciones` (`partials/terms`).
- Importación: `App\Services\StudentImporter` (plantilla y admin) y `php artisan school:import-berrly`. Nunca envía emails.
- Nunca subas al repositorio datos personales (Excel de alumnos, exportaciones) ni secretos.
- Los commits van a `main` y a la rama de trabajo; después, despliegue en Plesk y comprobación de las migraciones.
