<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\TermsController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\SiteLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/* Candado temporal de la web (ver App\Http\Middleware\SiteLock) */
Route::post('/acceso', function (Request $request) {
    if (! password_verify((string) $request->input('password'), (string) config('school.site_lock_hash'))) {
        return back()->with('error', 'La contraseña no es correcta.');
    }
    $request->session()->put('site_unlocked', true);

    // Una página (no una redirección) para que el navegador guarde la cookie antes de seguir.
    return go_to(safe_next($request->input('next'), '/'), 'Abriendo…')->withCookie(SiteLock::cookie());
})->middleware('throttle:10,1');

/* Web pública e inscripción */
Route::get('/', [PublicController::class, 'home']);
Route::get('/inscripcion', [PublicController::class, 'signupForm']);
Route::post('/inscripcion', [PublicController::class, 'signup'])->middleware('throttle:10,1');
Route::get('/api/descuento', [PublicController::class, 'discountCode'])->middleware('throttle:20,1');
Route::get('/pago/{token}', [PublicController::class, 'pay'])->where('token', '[a-f0-9]{32}');
Route::post('/pago/{token}/condiciones', [TermsController::class, 'acceptForPayment'])->where('token', '[a-f0-9]{32}')->middleware('throttle:20,1');
Route::get('/condiciones', [TermsController::class, 'show']);
Route::post('/api/pago/{token}/intent', [PublicController::class, 'intent'])->where('token', '[a-f0-9]{32}')->middleware('throttle:20,1');
Route::get('/api/pago/{token}', [PublicController::class, 'payStatus'])->where('token', '[a-f0-9]{32}');

/* Acceso sin contraseña */
Route::get('/entrar', [AuthController::class, 'loginForm'])->name('login');
Route::post('/entrar', [AuthController::class, 'sendCode'])->middleware('throttle:10,1');
Route::get('/entrar/codigo', [AuthController::class, 'codeForm']);
Route::post('/entrar/codigo', [AuthController::class, 'verifyCode'])->middleware('throttle:15,1');
Route::post('/entrar/reenviar', [AuthController::class, 'resendCode'])->middleware('throttle:5,1');
Route::post('/salir', [AuthController::class, 'logout']);
Route::post('/volver-admin', [AuthController::class, 'stopImpersonating'])->middleware('auth');
Route::get('/entrar/enlace/{token}', [AuthController::class, 'linkForm'])->where('token', '[a-f0-9]{48}');
Route::post('/entrar/enlace/{token}', [AuthController::class, 'linkLogin'])->where('token', '[a-f0-9]{48}')->middleware('throttle:10,1');
Route::post('/passkey/error', [SecurityController::class, 'clientError'])->middleware('throttle:20,1');
Route::post('/entrar/passkey/opciones', [SecurityController::class, 'loginOptions'])->middleware('throttle:20,1');
Route::post('/entrar/passkey', [SecurityController::class, 'loginVerify'])->middleware('throttle:10,1');

/* Acceso de cada usuario (todos los roles) */
Route::middleware('auth')->prefix('cuenta')->group(function () {
    Route::get('/seguridad', [SecurityController::class, 'index']);
    Route::get('/confirmar', [SecurityController::class, 'confirmForm']);
    Route::post('/confirmar/enviar', [SecurityController::class, 'confirmSendCode'])->middleware('throttle:5,1');
    Route::post('/confirmar/codigo', [SecurityController::class, 'confirmCode'])->middleware('throttle:10,1');
    Route::post('/confirmar/passkey/opciones', [SecurityController::class, 'confirmOptions'])->middleware('throttle:20,1');
    Route::post('/confirmar/passkey', [SecurityController::class, 'confirmPasskey'])->middleware('throttle:10,1');
    Route::middleware('confirmed')->group(function () {
        Route::post('/passkeys/opciones', [SecurityController::class, 'createOptions'])->middleware('throttle:20,1');
        Route::post('/passkeys', [SecurityController::class, 'store'])->middleware('throttle:10,1');
        Route::post('/passkeys/{passkey}/borrar', [SecurityController::class, 'destroy'])->whereNumber('passkey');
    });
});

/* App del alumno / titular (PWA) */
Route::middleware('auth')->prefix('app')->group(function () {
    Route::get('/condiciones', [TermsController::class, 'appForm']);
    Route::post('/condiciones', [TermsController::class, 'appAccept']);
    Route::get('/bienvenida', [WelcomeController::class, 'show']);
    Route::post('/bienvenida/{step}', [WelcomeController::class, 'advance'])->whereAlpha('step');
});
Route::middleware(['auth', 'terms'])->prefix('app')->group(function () {
    Route::get('/', [MemberController::class, 'home']);
    Route::get('/clases', [MemberController::class, 'classes']);
    Route::post('/clases/{student}/cancelar', [MemberController::class, 'cancel'])->whereNumber('student');
    Route::post('/ausencias/{absence}/deshacer', [MemberController::class, 'undo'])->whereNumber('absence');
    Route::get('/recuperar/{absence}', [MemberController::class, 'recoverForm'])->whereNumber('absence');
    Route::post('/recuperar/{absence}', [MemberController::class, 'recover'])->whereNumber('absence');
    Route::post('/recuperar/{absence}/anular', [MemberController::class, 'unrecover'])->whereNumber('absence');
    Route::get('/pagos', [MemberController::class, 'payments']);
    Route::get('/pago/{student}', [MemberController::class, 'planForm'])->whereNumber('student');
    Route::post('/pago/{student}', [MemberController::class, 'plan'])->whereNumber('student');
    Route::get('/baja/{student}', [MemberController::class, 'leaveForm'])->whereNumber('student');
    Route::post('/baja/{student}', [MemberController::class, 'leave'])->whereNumber('student')->middleware('throttle:10,1');
    Route::post('/baja/{student}/anular', [MemberController::class, 'stay'])->whereNumber('student')->middleware('throttle:10,1');
    Route::post('/descuento', [MemberController::class, 'redeem'])->middleware('throttle:10,1');
    Route::get('/recibo/{payment}', [MemberController::class, 'receipt'])->whereNumber('payment');
    Route::get('/perfil', [MemberController::class, 'profile']);
    // Cambios en la cuenta: piden código (o passkey) si no se ha confirmado en los últimos minutos.
    Route::post('/perfil', [MemberController::class, 'saveProfile'])->middleware('confirmed');
    Route::post('/api/tarjeta', [MemberController::class, 'cardIntent'])->middleware(['throttle:10,1', 'confirmed']);
    Route::post('/api/tarjeta/confirmar', [MemberController::class, 'cardConfirm'])->middleware(['throttle:10,1', 'confirmed']);
});

/* App del monitor (PWA) */
Route::middleware(['auth', 'role:monitor'])->prefix('monitor')->group(function () {
    Route::get('/', [MonitorController::class, 'index']);
    Route::get('/clase/{group}/{date}', [MonitorController::class, 'session'])->whereNumber('group')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/api/check', [MonitorController::class, 'check']);
    Route::get('/api/buscar', [MonitorController::class, 'search']);
});

/* Administración */
Route::middleware(['auth', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index']);
    Route::get('/buscar', [Admin\SearchController::class, 'index']);
    Route::post('/cobros/ejecutar', [Admin\DashboardController::class, 'runBilling'])->middleware('throttle:5,1');

    Route::get('/alumnos', [Admin\StudentController::class, 'index']);
    Route::get('/alumnos/nuevo', [Admin\StudentController::class, 'create']);
    Route::get('/alumnos/importar', [Admin\ImportController::class, 'form']);
    Route::get('/alumnos/importar/plantilla.xlsx', [Admin\ImportController::class, 'template']);
    Route::post('/alumnos/importar', [Admin\ImportController::class, 'preview'])->middleware('throttle:20,1');
    Route::post('/alumnos/importar/confirmar', [Admin\ImportController::class, 'store']);
    Route::post('/alumnos', [Admin\StudentController::class, 'store']);
    Route::get('/alumnos/revisar', [Admin\DataReviewController::class, 'index']);
    Route::post('/alumnos/revisar/nombres', [Admin\DataReviewController::class, 'names']);
    Route::post('/alumnos/revisar/nacimiento', [Admin\DataReviewController::class, 'births']);
    Route::post('/alumnos/bloque', [Admin\StudentController::class, 'bulk']);
    Route::get('/alumnos/{student}', [Admin\StudentController::class, 'show'])->whereNumber('student');
    Route::post('/alumnos/{student}', [Admin\StudentController::class, 'update'])->whereNumber('student');
    Route::post('/alumnos/{student}/prueba', [Admin\StudentController::class, 'trial'])->whereNumber('student');
    Route::post('/alumnos/{student}/grupos', [Admin\StudentController::class, 'groups'])->whereNumber('student');
    Route::post('/alumnos/{student}/suscripcion', [Admin\StudentController::class, 'subscription'])->whereNumber('student');
    Route::post('/alumnos/{student}/cuenta', [Admin\StudentController::class, 'moveAccount'])->whereNumber('student');
    Route::post('/alumnos/{student}/pausa', [Admin\StudentController::class, 'pause'])->whereNumber('student');
    Route::post('/alumnos/{student}/reanudar', [Admin\StudentController::class, 'resume'])->whereNumber('student');
    Route::post('/alumnos/{student}/baja', [Admin\StudentController::class, 'cancel'])->whereNumber('student');
    Route::post('/alumnos/{student}/eliminar', [Admin\StudentController::class, 'destroy'])->whereNumber('student');
    Route::post('/titulares/{user}/enlace', [Admin\UserController::class, 'sendLink'])->whereNumber('user')->middleware('throttle:10,1');
    Route::post('/titulares/{user}/ver', [Admin\UserController::class, 'impersonate'])->whereNumber('user');
    Route::post('/titulares/{user}/passkeys/{passkey}/quitar', [Admin\UserController::class, 'revokePasskey'])->whereNumber('user')->whereNumber('passkey');
    Route::post('/alumnos/{student}/reactivar', [Admin\StudentController::class, 'reactivate'])->whereNumber('student');

    Route::get('/titulares/{user}', [Admin\UserController::class, 'show'])->whereNumber('user');
    Route::post('/titulares/{user}', [Admin\UserController::class, 'update'])->whereNumber('user');
    Route::get('/equipo', [Admin\UserController::class, 'team']);
    Route::post('/equipo', [Admin\UserController::class, 'addMember']);
    Route::post('/equipo/{user}', [Admin\UserController::class, 'updateMember'])->whereNumber('user');
    Route::post('/equipo/{user}/quitar', [Admin\UserController::class, 'removeMember'])->whereNumber('user');
    Route::post('/equipo/{user}/rol', [Admin\UserController::class, 'role'])->whereNumber('user');

    Route::get('/clases', [Admin\GroupController::class, 'index']);
    Route::get('/clases/nueva', [Admin\GroupController::class, 'create']);
    Route::post('/clases', [Admin\GroupController::class, 'store']);
    Route::post('/clases/horario', [Admin\GroupController::class, 'slot']);
    Route::post('/clases/eliminar', [Admin\GroupController::class, 'destroyRow']);
    Route::get('/clases/{group}', [Admin\GroupController::class, 'edit'])->whereNumber('group');
    Route::post('/clases/{group}', [Admin\GroupController::class, 'update'])->whereNumber('group');
    Route::post('/clases/{group}/eliminar', [Admin\GroupController::class, 'destroy'])->whereNumber('group');
    Route::get('/sesiones/{group}/{date}', [Admin\AttendanceController::class, 'show'])->whereNumber('group')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/sesiones/{group}/{date}/asistencia', [Admin\AttendanceController::class, 'mark'])->whereNumber('group')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/alumnos/{student}/asistencia', [Admin\AttendanceController::class, 'markFor'])->whereNumber('student');
    Route::post('/sesiones/{group}/{date}/cancelar', [Admin\GroupController::class, 'cancelSession'])->whereNumber('group')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/sesiones/{group}/{date}/reactivar', [Admin\GroupController::class, 'restoreSession'])->whereNumber('group')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/clases/{group}/alumnos', [Admin\GroupController::class, 'addStudents'])->whereNumber('group');
    Route::post('/clases/{group}/alumnos/{student}/quitar', [Admin\GroupController::class, 'removeStudent'])->whereNumber('group')->whereNumber('student');
    Route::post('/sesiones/{group}/{date}/sustituto', [Admin\GroupController::class, 'substitute'])->whereNumber('group')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::post('/clases/{group}/espera', [Admin\GroupController::class, 'waitAdd'])->whereNumber('group');
    Route::post('/clases/{group}/espera/{entry}/avisar', [Admin\GroupController::class, 'waitNotify'])->whereNumber('group')->whereNumber('entry');
    Route::post('/clases/{group}/espera/{entry}/plaza', [Admin\GroupController::class, 'waitPlace'])->whereNumber('group')->whereNumber('entry');
    Route::post('/clases/{group}/espera/{entry}/quitar', [Admin\GroupController::class, 'waitRemove'])->whereNumber('group')->whereNumber('entry');
    Route::post('/clases/{group}/disponibilidad', [Admin\GroupController::class, 'availability'])->whereNumber('group');
    Route::get('/calendario', [Admin\CalendarController::class, 'index']);
    Route::post('/calendario/festivos', [Admin\CalendarController::class, 'storeHoliday']);
    Route::post('/calendario/festivos/{holiday}/borrar', [Admin\CalendarController::class, 'destroyHoliday'])->whereNumber('holiday');
    Route::post('/calendario/cancelar', [Admin\CalendarController::class, 'cancel']);

    Route::get('/pagos', [Admin\PaymentController::class, 'index']);
    Route::post('/pagos', [Admin\PaymentController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/pagos/{payment}', [Admin\PaymentController::class, 'show'])->whereNumber('payment');
    Route::post('/pagos/{payment}/lineas', [Admin\PaymentController::class, 'addItem'])->whereNumber('payment');
    Route::post('/pagos/{payment}/lineas/{item}/quitar', [Admin\PaymentController::class, 'removeItem'])->whereNumber('payment')->whereNumber('item');
    Route::post('/pagos/{payment}/cobrar', [Admin\PaymentController::class, 'charge'])->whereNumber('payment')->middleware('throttle:10,1');
    Route::post('/pagos/{payment}/pagado', [Admin\PaymentController::class, 'markPaid'])->whereNumber('payment');
    Route::post('/pagos/{payment}/anular', [Admin\PaymentController::class, 'void'])->whereNumber('payment');
    Route::post('/pagos/{payment}/reenviar', [Admin\PaymentController::class, 'resend'])->whereNumber('payment');
    Route::post('/pagos/{payment}/pendiente', [Admin\PaymentController::class, 'hold'])->whereNumber('payment');
    Route::middleware('confirmed')->group(function () {
        Route::get('/pagos/{payment}/devolver', [Admin\PaymentController::class, 'refundForm'])->whereNumber('payment');
        Route::post('/pagos/{payment}/devolver', [Admin\PaymentController::class, 'refund'])->whereNumber('payment')->middleware('throttle:10,1');
    });
    Route::get('/pagos/{payment}/recibo', [Admin\PaymentController::class, 'receipt'])->whereNumber('payment');

    Route::get('/informes', [Admin\ReportController::class, 'index']);
    Route::get('/informes/asistencia', [Admin\ReportController::class, 'attendance']);
    Route::get('/informes/recibos.pdf', [Admin\ReportController::class, 'receipts']);
    Route::get('/papelera', [Admin\TrashController::class, 'index']);
    Route::post('/papelera/{type}/{id}/restaurar', [Admin\TrashController::class, 'restore'])->whereAlpha('type')->whereNumber('id');
    Route::post('/papelera/{type}/{id}/para-siempre', [Admin\TrashController::class, 'purge'])->whereAlpha('type')->whereNumber('id');
    Route::get('/ajustes', [Admin\SettingsController::class, 'index']);
    Route::post('/ajustes/tarifas', [Admin\SettingsController::class, 'prices']);
    Route::post('/ajustes/niveles', [Admin\SettingsController::class, 'levels']);
    Route::post('/ajustes/condiciones', [Admin\SettingsController::class, 'terms']);
    Route::post('/ajustes/descuentos', [Admin\SettingsController::class, 'saveDiscount']);
    Route::post('/ajustes/descuentos/{discount}', [Admin\SettingsController::class, 'saveDiscount'])->whereNumber('discount');
    Route::post('/ajustes/descuentos/{discount}/eliminar', [Admin\SettingsController::class, 'destroyDiscount'])->whereNumber('discount');
    Route::post('/ajustes/niveles/{level}/eliminar', [Admin\SettingsController::class, 'destroyLevel'])->whereNumber('level');

    Route::get('/cuotas', [Admin\FeeController::class, 'index']);
    Route::post('/cuotas/aviso-tarjeta', [Admin\FeeController::class, 'cardNotice']);

    Route::get('/avisos', [Admin\BroadcastController::class, 'index']);
    Route::get('/avisos/nuevo', [Admin\BroadcastController::class, 'create']);
    Route::post('/avisos', [Admin\BroadcastController::class, 'store']);
    Route::get('/avisos/{broadcast}', [Admin\BroadcastController::class, 'show'])->whereNumber('broadcast');
    Route::post('/avisos/{broadcast}/prueba', [Admin\BroadcastController::class, 'test'])->whereNumber('broadcast')->middleware('throttle:10,1');
    Route::post('/avisos/{broadcast}/enviar', [Admin\BroadcastController::class, 'send'])->whereNumber('broadcast');
    Route::post('/avisos/{broadcast}/lote', [Admin\BroadcastController::class, 'batch'])->whereNumber('broadcast');
    Route::post('/avisos/{broadcast}/reintentar', [Admin\BroadcastController::class, 'retry'])->whereNumber('broadcast');
    Route::post('/avisos/{broadcast}/quitar/{recipient}', [Admin\BroadcastController::class, 'dropRecipient'])->whereNumber('broadcast')->whereNumber('recipient');
    Route::post('/avisos/{broadcast}/descartar', [Admin\BroadcastController::class, 'destroy'])->whereNumber('broadcast');
    Route::get('/exportar/asistencia', [Admin\ExportController::class, 'attendance']);
    Route::get('/exportar/ausencias', [Admin\ExportController::class, 'absences']);

    Route::middleware('role:superadmin')->group(function () {
        Route::get('/configuracion', [Admin\ConfigController::class, 'index']);
        Route::post('/configuracion/correo/prueba', [Admin\ConfigController::class, 'testMail'])->middleware('throttle:5,1');
        Route::post('/configuracion/{group}', [Admin\ConfigController::class, 'save'])->where('group', '[a-z]+')->middleware('confirmed');
        Route::get('/actividad', [Admin\ConfigController::class, 'activity']);
    });
});
