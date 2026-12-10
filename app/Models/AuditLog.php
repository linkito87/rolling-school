<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'subject', 'details', 'ip', 'student_id'];

    public const ACTIONS = [
        'login.otp' => 'Entra con código', 'login.passkey' => 'Entra con passkey', 'login.failed' => 'Código erróneo',
        'passkey.add' => 'Añade passkey', 'passkey.remove' => 'Quita passkey', 'confirm' => 'Confirma identidad',
        'settings.save' => 'Cambia configuración', 'terms.upload' => 'Sube condiciones', 'impersonate' => 'Ve la app como', 'login.link' => 'Entra con enlace', 'access.link' => 'Envía enlace de acceso', 'passkey.revoke' => 'Quita passkey (admin)', 'team.add' => 'Añade al equipo', 'team.role' => 'Cambia rol', 'team.edit' => 'Edita al equipo',
        'payment.refund' => 'Devuelve un pago', 'payment.cash' => 'Cobra a mano', 'payment.void' => 'Anula un pago',
        'payment.charge' => 'Cobra con tarjeta', 'payment.hold' => 'Deja pendiente',
        'payment.new' => 'Crea un cobro', 'payment.edit' => 'Cambia un cobro pendiente',
        'session.cancel' => 'Cancela una clase', 'session.restore' => 'Reactiva una clase',
        'group.disable' => 'Desactiva una clase', 'group.enable' => 'Activa una clase',
        'holiday.add' => 'Añade festivo', 'holiday.remove' => 'Quita festivo',
        'level.remove' => 'Elimina un nivel', 'group.create' => 'Crea una clase', 'group.remove' => 'Elimina una clase', 'group.purge' => 'Elimina una clase para siempre', 'group.time' => 'Cambia el horario de una clase', 'student.remove' => 'Elimina un alumno',
        'team.remove' => 'Quita del equipo', 'import' => 'Importa alumnos',
        'student.groups' => 'Cambia de clase', 'student.level' => 'Cambia de nivel', 'student.bulk' => 'Acción en bloque',
        'student.trial' => 'Clase de prueba', 'student.sub' => 'Cambia la suscripción', 'student.reactivate' => 'Reactiva al alumno',
        'student.cancel' => 'Baja', 'student.leave' => 'Programa la baja', 'student.pause' => 'Pausa la cuota', 'student.resume' => 'Reanuda la cuota',
        'student.rename' => 'Corrige el nombre', 'account.rename' => 'Corrige el nombre de una cuenta', 'student.birthdate' => 'Fecha de nacimiento',
        'holiday.restore' => 'Recupera un festivo', 'level.restore' => 'Recupera un nivel', 'group.restore' => 'Recupera una clase', 'student.restore' => 'Recupera un alumno',
        'discount.restore' => 'Recupera un descuento', 'broadcast.restore' => 'Recupera un borrador de aviso', 'payment.reopen' => 'Reabre un pago anulado',
        'student.move' => 'Cambia de cuenta', 'waitlist.add' => 'Lista de espera', 'waitlist.place' => 'Plaza de la lista de espera', 'waitlist.remove' => 'Sale de la lista de espera',
        'waitlist.notify' => 'Aviso de plaza libre', 'session.substitute' => 'Sustitución',
        'student.discount' => 'Descuento', 'student.plan' => 'Forma de pago', 'student.stay' => 'Anula la baja', 'student.card' => 'Tarjeta', 'terms.accept' => 'Acepta las condiciones', 'discount.remove' => 'Elimina un descuento', 'discount.save' => 'Guarda un descuento',
        'student.purge' => 'Elimina un alumno para siempre', 'level.purge' => 'Elimina un nivel para siempre', 'holiday.purge' => 'Elimina un festivo para siempre',
        'discount.purge' => 'Elimina un descuento para siempre', 'broadcast.purge' => 'Elimina un borrador de aviso para siempre', 'payment.purge' => 'Elimina un pago anulado para siempre',
        'attendance.add' => 'Marca asistencia', 'attendance.remove' => 'Quita asistencia',
        'broadcast.send' => 'Envía un aviso', 'broadcast.remove' => 'Descarta un aviso',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
