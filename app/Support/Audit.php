<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Student;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Registro de acciones sensibles: quién, qué, sobre qué y desde dónde. */
class Audit
{
    public static function log(string $action, ?string $subject = null, ?string $details = null, ?int $userId = null, ?int $studentId = null): void
    {
        try {
            AuditLog::create([
                'user_id' => $userId ?? Auth::id(), 'action' => $action,
                'subject' => $subject ? mb_substr($subject, 0, 120) : null,
                'details' => $details ? mb_substr($details, 0, 2000) : null,
                'ip' => request()?->ip(), 'student_id' => $studentId,
            ]);
        } catch (Throwable $e) {
            Log::warning('Auditoría no guardada: '.$e->getMessage());
        }
    }

    /** Algo que le pasa a un alumno: queda también en su historial. */
    public static function student(Student $student, string $action, ?string $details = null): void
    {
        static::log($action, $student->fullName(), $details, null, $student->id);
    }
}
