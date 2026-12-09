<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Registro de acciones sensibles: quién, qué, sobre qué y desde dónde. */
class Audit
{
    public static function log(string $action, ?string $subject = null, ?string $details = null, ?int $userId = null): void
    {
        try {
            AuditLog::create([
                'user_id' => $userId ?? Auth::id(), 'action' => $action,
                'subject' => $subject ? mb_substr($subject, 0, 120) : null,
                'details' => $details ? mb_substr($details, 0, 2000) : null,
                'ip' => request()?->ip(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Auditoría no guardada: '.$e->getMessage());
        }
    }
}
