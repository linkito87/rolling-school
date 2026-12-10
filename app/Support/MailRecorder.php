<?php

namespace App\Support;

use App\Models\MailLog;
use App\Models\User;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Apunta cada email enviado (a quién y con qué asunto) para verlo en Avisos y en el historial del alumno. */
class MailRecorder
{
    public static function handle(MessageSent $event): void
    {
        try {
            $mail = $event->message;
            $original = $mail->getHeaders()->get('X-Test-Original-To')?->getBodyAsString();
            $kind = $mail->getHeaders()->get('X-RS-Kind')?->getBodyAsString();
            $subject = (string) $mail->getSubject();
            $list = $original
                ? array_map('trim', explode(',', $original))
                : array_map(fn ($a) => $a->getAddress(), $mail->getTo());
            if ($original) {
                $subject = preg_replace('/^\[TEST → [^\]]*\] /u', '', $subject);
            }
            if ($kind === 'otp') {
                $subject = 'Código de acceso'; // el asunto lleva el código: no se guarda
            }
            foreach (array_unique(array_filter($list)) as $email) {
                $email = mb_strtolower($email);
                MailLog::create([
                    'user_id' => User::where('email', $email)->value('id'), 'email' => $email,
                    'subject' => mb_substr(preg_replace('/ · Rolling School$/u', '', $subject), 0, 255),
                    'kind' => $kind ?: null, 'test' => (bool) $original,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('Email no apuntado: '.$e->getMessage());
        }
    }
}
